<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Event;

use DateTimeImmutable;

/**
 * Rows of contract v1, one per event. Every way of delivery — a queue, a log —
 * writes these rows and nothing else. The shapes are part of the public API:
 * a change is a new version of the contract.
 *
 * @psalm-type ExposureRow = array{
 *     v: 1,
 *     event_id: non-empty-string,
 *     occurred_at: string,
 *     experiment: non-empty-string,
 *     variant: non-empty-string,
 *     subject_id: non-empty-string,
 *     decision_reason: string,
 *     assignment_source: string,
 *     allocation_id: non-empty-string,
 *     variant_weight: int<0, max>,
 *     total_weight: positive-int,
 *     environment: string,
 *     dimensions: non-empty-string,
 * }
 * @psalm-type ConversionRow = array{
 *     v: 1,
 *     event_id: non-empty-string,
 *     occurred_at: string,
 *     experiment: non-empty-string,
 *     variant: non-empty-string,
 *     subject_id: non-empty-string,
 *     goal: non-empty-string,
 *     decision_reason: string,
 *     assignment_source: string,
 *     allocation_id: non-empty-string,
 *     exposure_event_id: string,
 *     conversion_key: string,
 *     value_minor: int|null,
 *     currency: string,
 *     environment: string,
 *     dimensions: non-empty-string,
 * }
 * @psalm-type RefundRow = array{
 *     v: 1,
 *     event_id: non-empty-string,
 *     occurred_at: string,
 *     conversion_key: non-empty-string,
 *     value_minor: int,
 *     currency: non-empty-string,
 * }
 *
 * @api
 */
final readonly class EventSerializer
{
    private const string TIME_FORMAT = 'Y-m-d H:i:s.v';

    /**
     * @return ExposureRow
     */
    public function exposure(ExposureEvent $event): array
    {
        return [
            'v' => 1,
            'event_id' => $event->eventId,
            'occurred_at' => $this->time($event->occurredAt),
            'experiment' => $event->experiment,
            'variant' => $event->variant,
            'subject_id' => $event->subjectId,
            'decision_reason' => $event->reason->value,
            'assignment_source' => $event->source->value,
            'allocation_id' => $event->allocationId,
            'variant_weight' => $event->variantWeight,
            'total_weight' => $event->totalWeight,
            'environment' => $event->environment,
            'dimensions' => $this->dimensions($event->dimensions),
        ];
    }

    /**
     * @return ConversionRow
     */
    public function conversion(ConversionEvent $event): array
    {
        return [
            'v' => 1,
            'event_id' => $event->eventId,
            'occurred_at' => $this->time($event->occurredAt),
            'experiment' => $event->experiment,
            'variant' => $event->variant,
            'subject_id' => $event->subjectId,
            'goal' => $event->goal,
            'decision_reason' => $event->reason->value,
            'assignment_source' => $event->source->value,
            'allocation_id' => $event->allocationId,
            'exposure_event_id' => $event->exposureEventId ?? '',
            'conversion_key' => $event->key ?? '',
            'value_minor' => $event->value->minor ?? null,
            'currency' => $event->value->currency ?? '',
            'environment' => $event->environment,
            'dimensions' => $this->dimensions($event->dimensions),
        ];
    }

    /**
     * @return RefundRow
     */
    public function refund(RefundEvent $event): array
    {
        return [
            'v' => 1,
            'event_id' => $event->eventId,
            'occurred_at' => $this->time($event->occurredAt),
            'conversion_key' => $event->conversionKey,
            'value_minor' => $event->value->minor,
            'currency' => $event->value->currency,
        ];
    }

    private function time(DateTimeImmutable $time): string
    {
        return $time->format(self::TIME_FORMAT);
    }

    /**
     * Attributes often come from request headers, so broken UTF-8 is replaced
     * rather than refused: a report must not take the page down.
     *
     * @param array<string, string|int|float|bool> $dimensions
     *
     * @return non-empty-string
     */
    private function dimensions(array $dimensions): string
    {
        ksort($dimensions, SORT_STRING);

        return json_encode(
            (object) $dimensions,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE,
        );
    }
}
