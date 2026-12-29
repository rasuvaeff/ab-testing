<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tracking;

use Rasuvaeff\AbTesting\Event\ConversionEvent;
use Rasuvaeff\AbTesting\Event\ExposureEvent;
use Rasuvaeff\AbTesting\Event\RefundEvent;

/**
 * Takes finished events for delivery. One interface for the three kinds, so an
 * application cannot deliver exposures and forget the refunds.
 *
 * @api
 */
interface EventTracker
{
    /**
     * @return ?ExposureEvent the event that is recorded: this one, or an
     *     earlier one it repeats. Null when nothing was recorded; there is then
     *     no exposure a conversion could refer to
     */
    public function trackExposure(ExposureEvent $event): ?ExposureEvent;

    public function trackConversion(ConversionEvent $event): void;

    public function trackRefund(RefundEvent $event): void;
}
