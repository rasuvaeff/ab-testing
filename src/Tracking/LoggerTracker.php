<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tracking;

use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Rasuvaeff\AbTesting\Event\ConversionEvent;
use Rasuvaeff\AbTesting\Event\EventSerializer;
use Rasuvaeff\AbTesting\Event\EventType;
use Rasuvaeff\AbTesting\Event\ExposureEvent;
use Rasuvaeff\AbTesting\Event\RefundEvent;

/**
 * Writes every event as one log record: the message is the event type, the row
 * is under `event` in the context. A collector (Vector, Fluent Bit) loads the
 * rows into the same tables a queue would.
 *
 * @api
 */
final readonly class LoggerTracker implements EventTracker
{
    private EventSerializer $serializer;

    /**
     * @param LogLevel::* $level
     */
    public function __construct(
        private LoggerInterface $logger,
        private string $level = LogLevel::INFO,
    ) {
        $this->serializer = new EventSerializer();
    }

    #[\Override]
    public function trackExposure(ExposureEvent $event): ExposureEvent
    {
        $this->log(EventType::Exposure, $this->serializer->exposure($event));

        return $event;
    }

    #[\Override]
    public function trackConversion(ConversionEvent $event): void
    {
        $this->log(EventType::Conversion, $this->serializer->conversion($event));
    }

    #[\Override]
    public function trackRefund(RefundEvent $event): void
    {
        $this->log(EventType::Refund, $this->serializer->refund($event));
    }

    /**
     * @param array<string, scalar|null> $row
     */
    private function log(EventType $type, array $row): void
    {
        $this->logger->log($this->level, $type->value, ['event' => $row]);
    }
}
