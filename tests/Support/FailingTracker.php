<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tests\Support;

use Rasuvaeff\AbTesting\Event\ConversionEvent;
use Rasuvaeff\AbTesting\Event\ExposureEvent;
use Rasuvaeff\AbTesting\Event\RefundEvent;
use Rasuvaeff\AbTesting\Tracking\EventTracker;
use RuntimeException;

final readonly class FailingTracker implements EventTracker
{
    public function __construct(private string $message = 'storage is down') {}

    #[\Override]
    public function trackExposure(ExposureEvent $event): ?ExposureEvent
    {
        throw new RuntimeException($this->message);
    }

    #[\Override]
    public function trackConversion(ConversionEvent $event): void
    {
        throw new RuntimeException($this->message);
    }

    #[\Override]
    public function trackRefund(RefundEvent $event): void
    {
        throw new RuntimeException($this->message);
    }
}
