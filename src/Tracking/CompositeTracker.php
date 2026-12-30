<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tracking;

use Closure;
use Rasuvaeff\AbTesting\Event\ConversionEvent;
use Rasuvaeff\AbTesting\Event\ExposureEvent;
use Rasuvaeff\AbTesting\Event\RefundEvent;
use Rasuvaeff\AbTesting\Exception\TrackingFailedException;
use Throwable;

/**
 * Sends every event to all trackers. A tracker that fails does not stop the
 * ones after it: all are called, then one exception carries every failure and,
 * for an exposure, the event the others did record.
 *
 * @api
 */
final readonly class CompositeTracker implements EventTracker
{
    /** @var array<array-key, EventTracker> */
    private array $trackers;

    public function __construct(EventTracker ...$trackers)
    {
        $this->trackers = $trackers;
    }

    /**
     * Returns what the first tracker that recorded the exposure says about it:
     * put the one your reports read first.
     *
     * @throws TrackingFailedException when a tracker failed; its `$recorded` is
     *     what this method would have returned
     */
    #[\Override]
    public function trackExposure(ExposureEvent $event): ?ExposureEvent
    {
        $recorded = null;
        $failures = [];

        foreach ($this->trackers as $tracker) {
            try {
                $result = $tracker->trackExposure($event);
                $recorded ??= $result;
            } catch (TrackingFailedException $failure) {
                // a composite inside this one: what it did record is recorded
                $failures[] = $failure;
                $recorded ??= $failure->recorded;
            } catch (Throwable $failure) {
                $failures[] = $failure;
            }
        }

        if ($failures !== []) {
            throw new TrackingFailedException($failures, $recorded);
        }

        return $recorded;
    }

    #[\Override]
    public function trackConversion(ConversionEvent $event): void
    {
        $this->each(static function (EventTracker $tracker) use ($event): void {
            $tracker->trackConversion($event);
        });
    }

    #[\Override]
    public function trackRefund(RefundEvent $event): void
    {
        $this->each(static function (EventTracker $tracker) use ($event): void {
            $tracker->trackRefund($event);
        });
    }

    /**
     * @param Closure(EventTracker): void $call
     */
    private function each(Closure $call): void
    {
        $failures = [];

        foreach ($this->trackers as $tracker) {
            try {
                $call($tracker);
            } catch (Throwable $failure) {
                $failures[] = $failure;
            }
        }

        if ($failures !== []) {
            throw new TrackingFailedException($failures);
        }
    }
}
