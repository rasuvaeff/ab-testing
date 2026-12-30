<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tests\Event;

use Closure;
use DateTimeImmutable;
use InvalidArgumentException;
use Rasuvaeff\AbTesting\AssignmentContext;
use Rasuvaeff\AbTesting\AssignmentSource;
use Rasuvaeff\AbTesting\DecisionReason;
use Rasuvaeff\AbTesting\Event\ConversionEvent;
use Rasuvaeff\AbTesting\Event\ConversionValue;
use Rasuvaeff\AbTesting\Event\ExposureEvent;
use Rasuvaeff\AbTesting\Event\RefundEvent;
use Rasuvaeff\AbTesting\Tests\Support\Events;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Test;

#[Test]
#[Covers(ExposureEvent::class)]
#[Covers(ConversionEvent::class)]
#[Covers(RefundEvent::class)]
final class EventsTest
{
    public function exposureCopiesTheAssignment(): void
    {
        $event = new ExposureEvent(
            eventId: 'exposure-1',
            occurredAt: new DateTimeImmutable('2026-12-29 13:20:30.123999 +03:00'),
            assignment: Events::assignment(context: new AssignmentContext(environment: 'production')),
            dimensions: ['country' => 'DE'],
        );

        Assert::same($event->eventId, 'exposure-1');
        Assert::same($event->occurredAt->format('Y-m-d H:i:s.u e'), '2026-12-29 10:20:30.123000 UTC');
        Assert::same($event->experiment, 'checkout');
        Assert::same($event->variant, 'green');
        Assert::same($event->subjectId, 'user-1');
        Assert::same($event->reason, DecisionReason::Assigned);
        Assert::same($event->source, AssignmentSource::Computed);
        Assert::same($event->allocationId, '0123456789abcdef');
        Assert::same($event->variantWeight, 10);
        Assert::same($event->totalWeight, 100);
        Assert::same($event->environment, 'production');
        Assert::same($event->dimensions, ['country' => 'DE']);
        Assert::same(Events::exposure()->environment, '');
        Assert::same(Events::exposure()->dimensions, []);
    }

    #[DataProvider('subjectProvider')]
    public function refusesASubjectOutsideTheLimits(string $subject, string $message): void
    {
        $assignment = new \Rasuvaeff\AbTesting\Assignment('checkout', 'green', $subject, DecisionReason::Assigned, AssignmentSource::Computed, '0123456789abcdef', 10, 100);
        $refused = 0;

        foreach ([
            static fn(): ExposureEvent => Events::exposure('exposure-1', $assignment),
            static fn(): ConversionEvent => new ConversionEvent('conversion-1', new DateTimeImmutable('2026-01-01 UTC'), 'checkout', 'green', $subject, 'purchase', DecisionReason::Assigned, AssignmentSource::Computed, '0123456789abcdef'),
        ] as $event) {
            try {
                $event();
            } catch (InvalidArgumentException $failure) {
                ++$refused;
                Assert::same($failure->getMessage(), $message);
            }
        }

        Assert::same($refused, 2);
    }

    public static function subjectProvider(): iterable
    {
        yield 'empty' => ['', 'Subject id must not be empty'];
        yield 'too long' => [str_repeat('u', 191), 'Subject id must be at most 190 bytes, got 191'];
        yield 'U+0000' => ["user\x00-1", 'Subject id must not contain U+0000'];
    }

    public function receiptNamesTheExposure(): void
    {
        $event = Events::exposure('exposure-1', Events::assignment(reason: DecisionReason::Forced));
        $receipt = $event->receipt();

        Assert::same($receipt->exposureEventId, 'exposure-1');
        Assert::equals($receipt->exposedAt, $event->occurredAt);
        Assert::same($receipt->experiment, 'checkout');
        Assert::same($receipt->variant, 'green');
        Assert::same($receipt->subjectId, 'user-1');
        Assert::same($receipt->reason, DecisionReason::Forced);
        Assert::same($receipt->source, AssignmentSource::Computed);
        Assert::same($receipt->allocationId, '0123456789abcdef');
    }

    public function conversionKeepsWhatHappened(): void
    {
        $value = new ConversionValue(minor: 100, currency: 'EUR');
        $event = $this->conversion(goal: 'purchase', key: 'order-1', value: $value);

        Assert::same($event->eventId, 'conversion-1');
        Assert::same($event->occurredAt->format('Y-m-d H:i:s.u e'), '2026-12-29 10:20:30.123000 UTC');
        Assert::same($event->goal, 'purchase');
        Assert::same($event->key, 'order-1');
        Assert::same($event->value, $value);
        Assert::null(Events::conversion()->key);
        Assert::null(Events::conversion()->value);
        Assert::null(Events::conversion()->exposureEventId);
    }

    public function refundKeepsWhatWasGivenBack(): void
    {
        $value = new ConversionValue(minor: 1, currency: 'EUR');
        $event = new RefundEvent(
            eventId: 'refund-1',
            occurredAt: new DateTimeImmutable('2026-12-29 13:20:30.123999 +03:00'),
            conversionKey: 'order-1',
            value: $value,
        );

        Assert::same($event->eventId, 'refund-1');
        Assert::same($event->occurredAt->format('Y-m-d H:i:s.u e'), '2026-12-29 10:20:30.123000 UTC');
        Assert::same($event->conversionKey, 'order-1');
        Assert::same($event->value, $value);
    }

    #[DataProvider('invalidProvider')]
    public function rejects(Closure $create, string $message): void
    {
        Expect::exception(InvalidArgumentException::class)->withMessage($message);

        $create($this);
    }

    public static function invalidProvider(): iterable
    {
        $value = new ConversionValue(minor: 1, currency: 'EUR');

        yield 'exposure without an id' => [static fn(): mixed => Events::exposure(''), 'Event id must not be empty'];
        yield 'exposure of nobody' => [
            static fn(): mixed => Events::exposure('exposure-1', Events::assignment(subjectId: null)),
            'An assignment without a subject is not an exposure',
        ];
        yield 'conversion without an id' => [static fn(): mixed => Events::conversion(''), 'Event id must not be empty'];
        yield 'refund without an id' => [static fn(): mixed => Events::refund(''), 'Event id must not be empty'];
        yield 'conversion without a goal' => [
            static fn(self $test): mixed => $test->conversion(goal: ''),
            'Goal must not be empty',
        ];
        yield 'conversion with a long goal' => [
            static fn(self $test): mixed => $test->conversion(goal: str_repeat('g', 65)),
            'Goal must be at most 64 bytes, got 65',
        ];
        yield 'conversion with an empty key' => [
            static fn(self $test): mixed => $test->conversion(key: ''),
            'Conversion key must not be empty',
        ];
        yield 'amount without a key' => [
            static fn(self $test): mixed => $test->conversion(value: $value),
            'A conversion with an amount needs a key, such as the order number: without it a repeat counts twice and a refund finds nothing',
        ];
        yield 'refund of nothing' => [
            static fn(): mixed => new RefundEvent('refund-1', new DateTimeImmutable(), 'order-1', new ConversionValue(0, 'EUR')),
            'Refund amount must be above zero',
        ];
        yield 'refund of no conversion' => [
            static fn(): mixed => new RefundEvent('refund-1', new DateTimeImmutable(), '', $value),
            'Conversion key must not be empty',
        ];
    }

    private function conversion(string $goal = 'purchase', ?string $key = null, ?ConversionValue $value = null): ConversionEvent
    {
        return new ConversionEvent(
            eventId: 'conversion-1',
            occurredAt: new DateTimeImmutable('2026-12-29 13:20:30.123999 +03:00'),
            experiment: 'checkout',
            variant: 'green',
            subjectId: 'user-1',
            goal: $goal,
            reason: DecisionReason::Assigned,
            source: AssignmentSource::Computed,
            allocationId: '0123456789abcdef',
            key: $key,
            value: $value,
        );
    }
}
