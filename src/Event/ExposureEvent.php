<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Event;

use DateTimeImmutable;
use InvalidArgumentException;
use Rasuvaeff\AbTesting\Assignment;
use Rasuvaeff\AbTesting\AssignmentSource;
use Rasuvaeff\AbTesting\DecisionReason;
use Rasuvaeff\AbTesting\Internal\Moment;
use Rasuvaeff\AbTesting\Internal\Text;

/**
 * The subject saw the variant.
 *
 * @api
 */
final readonly class ExposureEvent
{
    /** @var non-empty-string */
    public string $eventId;

    /** UTC, cut to milliseconds */
    public DateTimeImmutable $occurredAt;

    /** @var non-empty-string */
    public string $experiment;

    /** @var non-empty-string */
    public string $variant;

    /** @var non-empty-string */
    public string $subjectId;

    public DecisionReason $reason;

    public AssignmentSource $source;

    /** @var non-empty-string */
    public string $allocationId;

    /** @var int<0, max> */
    public int $variantWeight;

    /** @var positive-int */
    public int $totalWeight;

    public string $environment;

    /**
     * @param array<string, string|int|float|bool> $dimensions context attributes cleared for analytics
     */
    public function __construct(
        string $eventId,
        DateTimeImmutable $occurredAt,
        Assignment $assignment,
        public array $dimensions = [],
    ) {
        $this->eventId = Text::require($eventId, 'Event id');
        $this->occurredAt = Moment::normalise($occurredAt);
        $this->experiment = $assignment->experiment;
        $this->variant = $assignment->variant;
        $this->subjectId = Text::require(
            $assignment->subjectId ?? throw new InvalidArgumentException('An assignment without a subject is not an exposure'),
            'Subject id',
        );
        $this->reason = $assignment->reason;
        $this->source = $assignment->source;
        $this->allocationId = $assignment->allocationId;
        $this->variantWeight = $assignment->variantWeight;
        $this->totalWeight = $assignment->totalWeight;
        $this->environment = $assignment->context?->getEnvironment() ?? '';
    }

    /**
     * Proof of this exposure for a conversion in a later request.
     */
    public function receipt(): AssignmentReceipt
    {
        return new AssignmentReceipt(
            exposureEventId: $this->eventId,
            exposedAt: $this->occurredAt,
            experiment: $this->experiment,
            variant: $this->variant,
            subjectId: $this->subjectId,
            reason: $this->reason,
            source: $this->source,
            allocationId: $this->allocationId,
        );
    }
}
