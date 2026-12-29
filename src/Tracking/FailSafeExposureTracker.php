<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tracking;

use Psr\Log\LoggerInterface;
use Rasuvaeff\AbTesting\Event\ConversionEvent;
use Rasuvaeff\AbTesting\Event\ExposureEvent;
use Rasuvaeff\AbTesting\Event\RefundEvent;
use Throwable;

/**
 * Lets the page live when an exposure cannot be recorded: the failure goes to
 * the log and the exposure has no receipt. Conversions and refunds still
 * throw: they belong to the order, and losing one silently skews the report.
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
        } catch (Throwable $failure) {
            $this->logger->error('A/B exposure was not recorded', [
                'experiment' => $event->experiment,
                'event_id' => $event->eventId,
                'exception' => $failure,
            ]);

            return null;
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
}
