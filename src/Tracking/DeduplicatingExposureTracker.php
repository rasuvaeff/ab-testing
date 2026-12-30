<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tracking;

use Rasuvaeff\AbTesting\Event\ConversionEvent;
use Rasuvaeff\AbTesting\Event\ExposureEvent;
use Rasuvaeff\AbTesting\Event\RefundEvent;
use Rasuvaeff\AbTesting\Exception\TrackingFailedException;

/**
 * Records an exposure once for the lifetime of the object — one request, one
 * console run — and answers a repeat with the event already recorded, so a
 * receipt always names an exposure that exists.
 *
 * {@see \Rasuvaeff\AbTesting\AbTesting::scoped()} adds it for you.
 *
 * @api
 */
final class DeduplicatingExposureTracker implements EventTracker
{
    /** @var array<string, ExposureEvent> */
    private array $recorded = [];

    public function __construct(
        private readonly EventTracker $tracker,
    ) {}

    #[\Override]
    public function trackExposure(ExposureEvent $event): ?ExposureEvent
    {
        // names and enum values have no NUL, so the subject id, last, cannot
        // make two different exposures look the same
        $key = implode("\0", [
            $event->experiment,
            $event->allocationId,
            $event->variant,
            $event->reason->value,
            $event->subjectId,
        ]);

        if (isset($this->recorded[$key])) {
            return $this->recorded[$key];
        }

        try {
            $recorded = $this->tracker->trackExposure($event);
        } catch (TrackingFailedException $failure) {
            if ($failure->recorded instanceof ExposureEvent) {
                $this->recorded[$key] = $failure->recorded;
            }

            throw $failure;
        }

        if ($recorded instanceof ExposureEvent) {
            $this->recorded[$key] = $recorded;
        }

        return $recorded;
    }

    #[\Override]
    public function trackConversion(ConversionEvent $event): void
    {
        $this->tracker->trackConversion($event);
    }

    #[\Override]
    public function trackRefund(RefundEvent $event): void
    {
        $this->tracker->trackRefund($event);
    }
}
