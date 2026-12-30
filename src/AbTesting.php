<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting;

use DateTimeImmutable;
use Psr\Clock\ClockInterface;
use Rasuvaeff\AbTesting\Event\AssignmentReceipt;
use Rasuvaeff\AbTesting\Event\ConversionEvent;
use Rasuvaeff\AbTesting\Event\ConversionValue;
use Rasuvaeff\AbTesting\Event\EventIdGenerator;
use Rasuvaeff\AbTesting\Event\EventType;
use Rasuvaeff\AbTesting\Event\ExposureEvent;
use Rasuvaeff\AbTesting\Event\RefundEvent;
use Rasuvaeff\AbTesting\Event\Uuid7EventIdGenerator;
use Rasuvaeff\AbTesting\Internal\CanonicalJson;
use Rasuvaeff\AbTesting\Internal\Text;
use Rasuvaeff\AbTesting\Tracking\DeduplicatingExposureTracker;
use Rasuvaeff\AbTesting\Tracking\EventTracker;
use Rasuvaeff\AbTesting\Tracking\NullTracker;

/**
 * Entry point: assign a variant, record that it was shown, record what came of
 * it, record the money given back.
 *
 * `assign()` records nothing. Showing the variant is a separate, explicit
 * step: a variant resolved for a prefetch or a branch nobody saw is not an
 * exposure.
 *
 * @api
 */
final readonly class AbTesting
{
    private ExperimentRegistry $registry;

    private AssignmentResolver $resolver;

    private EventTracker $tracker;

    private DimensionAllowList $dimensions;

    private ClockInterface $clock;

    private EventIdGenerator $eventIds;

    /**
     * @param ?EventTracker $tracker null records nothing
     * @param ?AssignmentStore $store null keeps nobody in place when the weights change
     * @param ?DimensionAllowList $dimensions null stores no context attributes with the events
     */
    public function __construct(
        ExperimentProvider $experiments,
        ?EventTracker $tracker = null,
        private ?AssignmentStore $store = null,
        ?DimensionAllowList $dimensions = null,
        ?ClockInterface $clock = null,
        ?EventIdGenerator $eventIds = null,
    ) {
        $this->registry = $experiments instanceof ExperimentRegistry ? $experiments : new ExperimentRegistry($experiments);
        $this->resolver = new AssignmentResolver($this->registry, $store);
        $this->tracker = $tracker ?? new NullTracker();
        $this->dimensions = $dimensions ?? new DimensionAllowList();
        $this->clock = $clock ?? new SystemClock();
        $this->eventIds = $eventIds ?? new Uuid7EventIdGenerator($this->clock);
    }

    /**
     * A copy for one request or one run: a repeated exposure is recorded once,
     * and the store may be the one of this request. The experiments stay shared.
     *
     * @param ?AssignmentStore $store null keeps the store of this object
     */
    public function scoped(?AssignmentStore $store = null): self
    {
        return new self(
            experiments: $this->registry,
            tracker: new DeduplicatingExposureTracker($this->tracker),
            store: $store ?? $this->store,
            dimensions: $this->dimensions,
            clock: $this->clock,
            eventIds: $this->eventIds,
        );
    }

    public function experiments(): ExperimentRegistry
    {
        return $this->registry;
    }

    public function store(): ?AssignmentStore
    {
        return $this->store;
    }

    /**
     * The variant for the subject. Records nothing.
     *
     * @param ?string $subjectId stable for a person or a browser. Null when there is nobody to
     *     remember, such as a visitor who did not allow cookies: the fallback variant, and
     *     nothing is recorded for it
     * @param ?string $forcedVariant for QA: skips targeting and the store, stays out of
     *     the reports, and has no effect on an experiment that is switched off
     *
     * @throws Exception\UnknownExperimentException {@see tryAssign()} returns null instead
     * @throws Exception\UnknownVariantException when the forced variant does not exist
     * @throws \InvalidArgumentException when the subject id is empty, above 190 bytes, not
     *     UTF-8 or has U+0000 in it, also when the experiment is switched off
     */
    public function assign(
        string $experiment,
        ?string $subjectId,
        ?AssignmentContext $context = null,
        ?string $forcedVariant = null,
    ): Assignment {
        return $this->resolver->assign($experiment, $subjectId, $context, $forcedVariant);
    }

    /**
     * The same, but null when there is no such experiment: a page may outlive it.
     */
    public function tryAssign(
        string $experiment,
        ?string $subjectId,
        ?AssignmentContext $context = null,
        ?string $forcedVariant = null,
    ): ?Assignment {
        return $this->registry->has($experiment)
            ? $this->resolver->assign($experiment, $subjectId, $context, $forcedVariant)
            : null;
    }

    /**
     * Records that the subject saw the variant.
     *
     * @return ?ExposureEvent the recorded event, for {@see convert()} or its
     *     `receipt()`; null when nothing was recorded
     */
    public function expose(Assignment $assignment): ?ExposureEvent
    {
        if ($assignment->subjectId === null) {
            return null;
        }

        return $this->tracker->trackExposure(new ExposureEvent(
            eventId: $this->eventIds->generate(),
            occurredAt: $this->clock->now(),
            assignment: $assignment,
            dimensions: $this->dimensions->filter($assignment->context),
        ));
    }

    /**
     * Records that the subject reached a goal.
     *
     * @param Assignment|ExposureEvent|AssignmentReceipt $source what the subject was shown:
     *     the assignment or the exposure of this request, or the receipt of an earlier one
     * @param ?string $key the application's id of what happened, such as the order
     *     number, unique across everything that shares the tables. With it a repeat
     *     is the same event; pass the same `$occurredAt` then
     * @param ?ConversionValue $value amount of the order; requires `$key`
     * @param ?AssignmentContext $context of the request the goal was reached in; by default
     *     the one the source knows
     * @param ?DateTimeImmutable $occurredAt null is now
     *
     * @return ?ConversionEvent null for an assignment without a subject: nothing was recorded
     */
    public function convert(
        Assignment|ExposureEvent|AssignmentReceipt $source,
        string $goal,
        ?string $key = null,
        ?ConversionValue $value = null,
        ?AssignmentContext $context = null,
        ?DateTimeImmutable $occurredAt = null,
    ): ?ConversionEvent {
        // checked before the id is derived from them
        $goal = Text::require($goal, 'Goal', Text::MAX_NAME_BYTES);
        $key = $key === null ? null : Text::require($key, 'Conversion key');

        $subjectId = $source->subjectId;

        if ($subjectId === null) {
            return null;
        }

        if ($source instanceof Assignment) {
            $context ??= $source->context;
        }

        $environment = $context?->getEnvironment() ?? '';
        $dimensions = $this->dimensions->filter($context);

        if ($source instanceof ExposureEvent && !$context instanceof AssignmentContext) {
            $environment = $source->environment;
            $dimensions = $source->dimensions;
        }

        $event = new ConversionEvent(
            eventId: $key === null
                ? $this->eventIds->generate()
                : self::derivedId(EventType::Conversion, [$source->experiment, $goal, $key]),
            occurredAt: $occurredAt ?? $this->clock->now(),
            experiment: $source->experiment,
            variant: $source->variant,
            subjectId: $subjectId,
            goal: $goal,
            reason: $source->reason,
            source: $source->source,
            allocationId: $source->allocationId,
            exposureEventId: match (true) {
                $source instanceof ExposureEvent => $source->eventId,
                $source instanceof AssignmentReceipt => $source->exposureEventId,
                default => null,
            },
            key: $key,
            value: $value,
            environment: $environment,
            dimensions: $dimensions,
        );

        $this->tracker->trackConversion($event);

        return $event;
    }

    /**
     * Records money given back for a conversion that had an amount. No subject,
     * no receipt, no need to know whether the order took part in an experiment:
     * report every refund.
     *
     * @param string $conversionKey the `$key` of the conversion
     * @param string $refundKey tells apart several refunds of one order; a repeat with
     *     the same key is the same event, pass the same `$occurredAt` then
     */
    public function refund(
        string $conversionKey,
        string $refundKey,
        ConversionValue $value,
        ?DateTimeImmutable $occurredAt = null,
    ): RefundEvent {
        $conversionKey = Text::require($conversionKey, 'Conversion key');
        $refundKey = Text::require($refundKey, 'Refund key');

        $event = new RefundEvent(
            eventId: self::derivedId(EventType::Refund, [$conversionKey, $refundKey]),
            occurredAt: $occurredAt ?? $this->clock->now(),
            conversionKey: $conversionKey,
            value: $value,
        );

        $this->tracker->trackRefund($event);

        return $event;
    }

    /**
     * @param non-empty-list<string> $parts
     *
     * @return non-empty-string
     */
    private static function derivedId(EventType $type, array $parts): string
    {
        return substr(hash('sha256', CanonicalJson::encode([$type->value, ...$parts])), 0, 32);
    }
}
