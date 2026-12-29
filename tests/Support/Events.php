<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tests\Support;

use DateTimeImmutable;
use Rasuvaeff\AbTesting\Assignment;
use Rasuvaeff\AbTesting\AssignmentContext;
use Rasuvaeff\AbTesting\AssignmentSource;
use Rasuvaeff\AbTesting\DecisionReason;
use Rasuvaeff\AbTesting\Event\ConversionEvent;
use Rasuvaeff\AbTesting\Event\ConversionValue;
use Rasuvaeff\AbTesting\Event\ExposureEvent;
use Rasuvaeff\AbTesting\Event\RefundEvent;

final class Events
{
    public const string TIME = '2026-12-29 10:20:30.123 UTC';

    public static function assignment(
        string $experiment = 'checkout',
        string $variant = 'green',
        ?string $subjectId = 'user-1',
        DecisionReason $reason = DecisionReason::Assigned,
        string $allocationId = '0123456789abcdef',
        ?AssignmentContext $context = null,
    ): Assignment {
        return new Assignment(
            experiment: $experiment,
            variant: $variant,
            subjectId: $subjectId,
            reason: $reason,
            source: AssignmentSource::Computed,
            allocationId: $allocationId,
            variantWeight: 10,
            totalWeight: 100,
            context: $context,
        );
    }

    public static function exposure(string $eventId = 'exposure-1', ?Assignment $assignment = null): ExposureEvent
    {
        return new ExposureEvent(
            eventId: $eventId,
            occurredAt: new DateTimeImmutable(self::TIME),
            assignment: $assignment ?? self::assignment(),
        );
    }

    public static function conversion(string $eventId = 'conversion-1'): ConversionEvent
    {
        return new ConversionEvent(
            eventId: $eventId,
            occurredAt: new DateTimeImmutable(self::TIME),
            experiment: 'checkout',
            variant: 'green',
            subjectId: 'user-1',
            goal: 'purchase',
            reason: DecisionReason::Assigned,
            source: AssignmentSource::Computed,
            allocationId: '0123456789abcdef',
        );
    }

    public static function refund(string $eventId = 'refund-1'): RefundEvent
    {
        return new RefundEvent(
            eventId: $eventId,
            occurredAt: new DateTimeImmutable(self::TIME),
            conversionKey: 'order-1',
            value: new ConversionValue(minor: 100, currency: 'EUR'),
        );
    }
}
