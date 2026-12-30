<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tracking;

use Psr\Log\LoggerInterface;
use Rasuvaeff\AbTesting\Event\ConversionEvent;
use Rasuvaeff\AbTesting\Event\ExposureEvent;
use Rasuvaeff\AbTesting\Event\RefundEvent;
use Rasuvaeff\AbTesting\Exception\TrackingFailedException;
use Throwable;

/**
 * Lets the page live when an exposure cannot be recorded: the failure goes to
 * the log and the exposure has no receipt. Conversions and refunds still
 * throw: they belong to the order, and losing one silently skews the report.
 *
 * Around a {@see CompositeTracker} an exposure that one tracker recorded and
 * another failed on is a recorded exposure: the failure goes to the log and
 * the recorded event is returned, so it has a receipt, and a repeat within
 * {@see \Rasuvaeff\AbTesting\AbTesting::scoped()} does not record it again.
 *
 * It does not help inside an open PostgreSQL transaction: after a failed
 * statement the transaction accepts nothing more, whether or not the exception
 * was caught.
 *
 * @api
 */
final readonly class FailSafeExposureTracker implements EventTracker
{
    public function __construct(
        private EventTracker $tracker,
        private LoggerInterface $logger,
    ) {}

    #[\Override]
    public function trackExposure(ExposureEvent $event): ?ExposureEvent
    {
        try {
            return $this->tracker->trackExposure($event);
        } catch (TrackingFailedException $failure) {
            return $this->failed($event, $failure, $failure->recorded);
        } catch (Throwable $failure) {
            return $this->failed($event, $failure, recorded: null);
        }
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

    private function failed(ExposureEvent $event, Throwable $failure, ?ExposureEvent $recorded): ?ExposureEvent
    {
        try {
            $this->logger->error(
                $recorded instanceof ExposureEvent
                    ? 'A/B exposure was recorded, but not by every tracker'
                    : 'A/B exposure was not recorded',
                [
                    'experiment' => $event->experiment,
                    'event_id' => $event->eventId,
                    'exception' => $failure,
                ],
            );
        } catch (Throwable) {
            // the log is often what has failed: there is nobody left to tell, and the page goes on
        }

        return $recorded;
    }
}
