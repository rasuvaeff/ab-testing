<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tests\Event;

use DateTimeImmutable;
use Rasuvaeff\AbTesting\Event\EventSerializer;
use Rasuvaeff\AbTesting\Event\ExposureEvent;
use Rasuvaeff\AbTesting\Tests\Support\Events;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Test;

/**
 * The full rows are checked in ContractTest against the reference file; here is
 * what a row looks like when there is little to say.
 */
#[Test]
#[Covers(EventSerializer::class)]
final class EventSerializerTest
{
    public function conversionWithoutAnAmountHasNullAndNotZero(): void
    {
        Assert::same((new EventSerializer())->conversion(Events::conversion()), [
            'v' => 1,
            'event_id' => 'conversion-1',
            'occurred_at' => '2026-12-29 10:20:30.123',
            'experiment' => 'checkout',
            'variant' => 'green',
            'subject_id' => 'user-1',
            'goal' => 'purchase',
            'decision_reason' => 'assigned',
            'assignment_source' => 'computed',
            'allocation_id' => '0123456789abcdef',
            'exposure_event_id' => '',
            'conversion_key' => '',
            'value_minor' => null,
            'currency' => '',
            'environment' => '',
            'dimensions' => '{}',
        ]);
    }

    public function dimensionsWithBrokenTextDoNotLoseTheEvent(): void
    {
        $event = new ExposureEvent(
            eventId: 'exposure-1',
            occurredAt: new DateTimeImmutable(Events::TIME),
            assignment: Events::assignment(),
            dimensions: ['page' => "/caf\xC3", 'country' => 'Österreich'],
        );

        Assert::same(
            (new EventSerializer())->exposure($event)['dimensions'],
            "{\"country\":\"Österreich\",\"page\":\"/caf\u{FFFD}\"}",
        );
    }
}
