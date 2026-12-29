<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tracking;

use Rasuvaeff\AbTesting\Event\ConversionEvent;
use Rasuvaeff\AbTesting\Event\ExposureEvent;
use Rasuvaeff\AbTesting\Event\RefundEvent;

/**
 * Records nothing, and says so: an exposure has no receipt.
 *
 * @api
 */
final readonly class NullTracker implements EventTracker
{
    #[\Override]
    public function trackExposure(ExposureEvent $event): ?ExposureEvent
    {
        return null;
    }

    #[\Override]
    public function trackConversion(ConversionEvent $event): void {}

    #[\Override]
    public function trackRefund(RefundEvent $event): void {}
}
