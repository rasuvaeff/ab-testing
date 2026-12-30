<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tests;

use Closure;
use DateTimeImmutable;
use InvalidArgumentException;
use Rasuvaeff\AbTesting\AbTesting;
use Rasuvaeff\AbTesting\AssignmentContext;
use Rasuvaeff\AbTesting\AssignmentSource;
use Rasuvaeff\AbTesting\AssignmentStore;
use Rasuvaeff\AbTesting\ConfigExperimentProvider;
use Rasuvaeff\AbTesting\DecisionReason;
use Rasuvaeff\AbTesting\DimensionAllowList;
use Rasuvaeff\AbTesting\Event\ConversionValue;
use Rasuvaeff\AbTesting\Exception\UnknownExperimentException;
use Rasuvaeff\AbTesting\ExperimentRegistry;
use Rasuvaeff\AbTesting\InMemoryAssignmentStore;
use Rasuvaeff\AbTesting\Tests\Support\Events;
use Rasuvaeff\AbTesting\Tests\Support\FrozenClock;
use Rasuvaeff\AbTesting\Tests\Support\RecordingTracker;
use Rasuvaeff\AbTesting\Tests\Support\SequentialIds;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

#[Test]
#[Covers(AbTesting::class)]
final class AbTestingTest
{
    private const array EXPERIMENTS = [
        'checkout' => ['variants' => ['control' => 50, 'green' => 50], 'fallbackVariant' => 'control'],
        'closed' => ['variants' => ['control' => 1], 'fallbackVariant' => 'control', 'enabled' => false],
    ];

    private RecordingTracker $tracker;

    #[BeforeTest]
    public function setUp(): void
    {
        $this->tracker = new RecordingTracker();
    }

    public function assigningRecordsNothing(): void
    {
        $assignment = $this->abTesting()->assign('checkout', 'user-1');

        Assert::same($assignment->reason, DecisionReason::Assigned);
        Assert::same($this->tracker->exposures, []);
    }

    public function passesContextAndForcedVariantOn(): void
    {
        $context = new AssignmentContext(environment: 'production');

        foreach (['assign', 'tryAssign'] as $method) {
            $assignment = $this->abTesting()->{$method}('checkout', 'user-1', $context, 'green');

            Assert::same($assignment->variant, 'green');
            Assert::same($assignment->reason, DecisionReason::Forced);
            Assert::same($assignment->context, $context);
        }
    }

    public function throwsOnAnUnknownExperimentUnlessAskedToTry(): void
    {
        Assert::null($this->abTesting()->tryAssign('gone', 'user-1'));

        Expect::exception(UnknownExperimentException::class);

        $this->abTesting()->assign('gone', 'user-1');
    }

    public function triesOnlyTheName(): void
    {
        Expect::exception(InvalidArgumentException::class)->withMessage('Subject id must not be empty');

        $this->abTesting()->tryAssign('checkout', '');
    }

    public function exposureCarriesTheDecision(): void
    {
        $abTesting = $this->abTesting(dimensions: new DimensionAllowList('country'));
        $assignment = $abTesting->assign('checkout', 'user-1', new AssignmentContext(
            environment: 'production',
            attributes: ['country' => 'DE', 'email' => 'a@example.com'],
        ));
        $event = $abTesting->expose($assignment);

        Assert::same($this->tracker->exposures, [$event]);
        Assert::same($event?->eventId, 'id-1');
        Assert::same($event->occurredAt->format('Y-m-d H:i:s.u'), '2026-12-29 10:20:30.123000');
        Assert::same($event->variant, $assignment->variant);
        Assert::same($event->environment, 'production');
        Assert::same($event->dimensions, ['country' => 'DE']);
    }

    public function nothingIsRecordedWithoutASubject(): void
    {
        $abTesting = $this->abTesting();

        foreach ([$abTesting->assign('checkout', subjectId: null), $abTesting->tryAssign('checkout', subjectId: null, forcedVariant: 'green')] as $assignment) {
            Assert::notNull($assignment);
            Assert::null($abTesting->expose($assignment));
            Assert::null($abTesting->convert($assignment, 'purchase', key: 'order-1'));
        }

        Assert::same($this->tracker->exposures, []);
        Assert::same($this->tracker->conversions, []);
    }

    public function withoutATrackerNothingIsRecordedAndThereIsNoReceipt(): void
    {
        $abTesting = new AbTesting(experiments: new ConfigExperimentProvider(self::EXPERIMENTS));
        $assignment = $abTesting->assign('checkout', 'user-1');

        Assert::null($abTesting->expose($assignment));
        Assert::null($abTesting->convert($assignment, 'purchase')?->exposureEventId);
    }

    public function makesItsOwnClockAndIds(): void
    {
        $abTesting = new AbTesting(experiments: new ConfigExperimentProvider(self::EXPERIMENTS), tracker: $this->tracker);
        $first = $abTesting->expose($abTesting->assign('checkout', 'user-1'));
        $second = $abTesting->expose($abTesting->assign('checkout', 'user-1'));

        Assert::string((string) $first?->eventId)->matchesRegex('/^[0-9a-f]{8}-[0-9a-f]{4}-7/');
        Assert::notSame($first?->eventId, $second?->eventId);
        Assert::true(abs((int) $first?->occurredAt->getTimestamp() - time()) < 60);
    }

    public function convertsAnAssignment(): void
    {
        $abTesting = $this->abTesting(dimensions: new DimensionAllowList('country'));
        $assignment = $abTesting->assign('checkout', 'user-1', new AssignmentContext(
            environment: 'production',
            attributes: ['country' => 'DE', 'email' => 'a@example.com'],
        ));
        $event = $abTesting->convert($assignment, 'signup');

        Assert::same($this->tracker->conversions, [$event]);
        Assert::same($event?->eventId, 'id-1');
        Assert::same($event->occurredAt->format('Y-m-d H:i:s.u'), '2026-12-29 10:20:30.123000');
        Assert::same($event->experiment, 'checkout');
        Assert::same($event->variant, $assignment->variant);
        Assert::same($event->subjectId, 'user-1');
        Assert::same($event->goal, 'signup');
        Assert::same($event->reason, DecisionReason::Assigned);
        Assert::same($event->source, AssignmentSource::Computed);
        Assert::same($event->allocationId, $assignment->allocationId);
        Assert::null($event->exposureEventId);
        Assert::null($event->key);
        Assert::null($event->value);
        Assert::same($event->environment, 'production');
        Assert::same($event->dimensions, ['country' => 'DE']);
    }

    public function convertsAnExposure(): void
    {
        $abTesting = $this->abTesting(dimensions: new DimensionAllowList('country'));
        $exposure = $abTesting->expose($abTesting->assign('checkout', 'user-1', new AssignmentContext(
            environment: 'production',
            attributes: ['country' => 'DE'],
        )));
        Assert::notNull($exposure);

        $event = $abTesting->convert($exposure, 'signup');

        Assert::same($event?->exposureEventId, 'id-1');
        Assert::same($event->environment, 'production');
        Assert::same($event->dimensions, ['country' => 'DE']);

        $elsewhere = $abTesting->convert($exposure, 'signup', context: new AssignmentContext(attributes: ['country' => 'AT']));

        Assert::same($elsewhere?->environment, '');
        Assert::same($elsewhere->dimensions, ['country' => 'AT']);
    }

    public function convertsAReceiptOfAnEarlierRequest(): void
    {
        $receipt = Events::exposure('exposure-9')->receipt();
        $event = $this->abTesting(dimensions: new DimensionAllowList('country'))->convert(
            source: $receipt,
            goal: 'purchase',
            context: new AssignmentContext(environment: 'worker', attributes: ['country' => 'AT']),
        );

        Assert::same($event?->exposureEventId, 'exposure-9');
        Assert::same($event->variant, 'green');
        Assert::same($event->subjectId, 'user-1');
        Assert::same($event->environment, 'worker');
        Assert::same($event->dimensions, ['country' => 'AT']);
        Assert::same($this->abTesting()->convert($receipt, 'purchase')?->environment, '');
    }

    public function theContextOfTheConversionWinsOverTheOneOfTheAssignment(): void
    {
        $assignment = Events::assignment(context: new AssignmentContext(environment: 'web'));
        $event = $this->abTesting()->convert($assignment, 'signup', context: new AssignmentContext(environment: 'worker'));

        Assert::same($event?->environment, 'worker');
    }

    /**
     * T8.
     */
    public function repeatedConversionIsTheSameEvent(): void
    {
        $order = fn(string $key = 'order-1', string $goal = 'purchase', string $experiment = 'checkout'): ?string
            => $this->abTesting()->convert(
                source: Events::assignment(experiment: $experiment),
                goal: $goal,
                key: $key,
                value: new ConversionValue(minor: 129_900, currency: 'RUB'),
                occurredAt: new DateTimeImmutable('2026-01-02 UTC'),
            )?->eventId;

        Assert::same($order(), $order());
        Assert::equals($this->tracker->conversions[0], $this->tracker->conversions[1]);
        Assert::same($this->tracker->conversions[0]->key, 'order-1');
        Assert::same($this->tracker->conversions[0]->value?->minor, 129_900);
        Assert::same($this->tracker->conversions[0]->occurredAt->format('Y-m-d'), '2026-01-02');
        Assert::count(array_unique([$order(), $order(key: 'order-2'), $order(goal: 'signup'), $order(experiment: 'pricing')]), 4);
    }

    /**
     * T8.
     */
    public function repeatedRefundIsTheSameEvent(): void
    {
        $refund = fn(string $conversionKey = 'order-1', string $refundKey = '1'): string => $this->abTesting()->refund(
            conversionKey: $conversionKey,
            refundKey: $refundKey,
            value: new ConversionValue(minor: 500, currency: 'RUB'),
            occurredAt: new DateTimeImmutable('2026-01-09 UTC'),
        )->eventId;

        Assert::same($refund(), $refund());
        Assert::equals($this->tracker->refunds[0], $this->tracker->refunds[1]);
        Assert::same($this->tracker->refunds[0]->conversionKey, 'order-1');
        Assert::same($this->tracker->refunds[0]->value->minor, 500);
        Assert::same($this->tracker->refunds[0]->occurredAt->format('Y-m-d'), '2026-01-09');
        Assert::count(array_unique([$refund(), $refund(refundKey: '2'), $refund(conversionKey: 'order-2')]), 3);
    }

    public function refundIsNowByDefault(): void
    {
        $refund = $this->abTesting()->refund('order-1', '1', new ConversionValue(minor: 500, currency: 'RUB'));

        Assert::same($refund->occurredAt->format('Y-m-d H:i:s.u'), '2026-12-29 10:20:30.123000');
    }

    /**
     * Those outside the test are recorded with the reason, and the report leaves them out.
     */
    public function recordsTheFallbackWithItsReason(): void
    {
        $tracker = new \Rasuvaeff\AbTesting\Tests\Support\RecordingTracker();
        $abTesting = new AbTesting(new \Rasuvaeff\AbTesting\ConfigExperimentProvider([
            'off' => ['variants' => ['control' => 1, 'green' => 1], 'fallbackVariant' => 'control', 'enabled' => false],
            'phones' => [
                'variants' => ['control' => 1, 'green' => 1],
                'fallbackVariant' => 'control',
                'targeting' => ['type' => 'attribute', 'attribute' => 'device', 'value' => 'phone'],
            ],
        ]), tracker: $tracker);

        foreach (['off', 'phones'] as $experiment) {
            $assignment = $abTesting->assign($experiment, 'user-1');
            $abTesting->expose($assignment);
            $abTesting->convert($assignment, 'purchase');
        }

        $reasons = [\Rasuvaeff\AbTesting\DecisionReason::FallbackDisabled, \Rasuvaeff\AbTesting\DecisionReason::FallbackTargetingMismatch];
        Assert::same(array_column($tracker->exposures, 'reason'), $reasons);
        Assert::same(array_column($tracker->conversions, 'reason'), $reasons);
    }

    #[DataProvider('refusedTextProvider')]
    public function rejectsATextOutsideTheLimits(Closure $call, string $message): void
    {
        Expect::exception(InvalidArgumentException::class)->withMessage($message);

        $call($this->abTesting());
    }

    public static function refusedTextProvider(): iterable
    {
        $value = new ConversionValue(minor: 1, currency: 'EUR');

        yield 'conversion' => [
            static fn(AbTesting $abTesting): mixed => $abTesting->convert(Events::assignment(), 'purchase', key: ''),
            'Conversion key must not be empty',
        ];
        yield 'goal' => [
            static fn(AbTesting $abTesting): mixed => $abTesting->convert(Events::assignment(), '', key: 'order-1'),
            'Goal must not be empty',
        ];
        yield 'refund' => [
            static fn(AbTesting $abTesting): mixed => $abTesting->refund('order-1', '', $value),
            'Refund key must not be empty',
        ];
        yield 'refunded conversion' => [
            static fn(AbTesting $abTesting): mixed => $abTesting->refund('', '1', $value),
            'Conversion key must not be empty',
        ];
        yield 'conversion key with U+0000' => [
            static fn(AbTesting $abTesting): mixed => $abTesting->convert(Events::assignment(), 'purchase', key: "order\x00-1"),
            'Conversion key must not contain U+0000',
        ];
        yield 'goal with U+0000' => [
            static fn(AbTesting $abTesting): mixed => $abTesting->convert(Events::assignment(), "pur\x00chase"),
            'Goal must not contain U+0000',
        ];
        yield 'refund key with U+0000' => [
            static fn(AbTesting $abTesting): mixed => $abTesting->refund('order-1', "1\x00", $value),
            'Refund key must not contain U+0000',
        ];
        yield 'refunded conversion with U+0000' => [
            static fn(AbTesting $abTesting): mixed => $abTesting->refund("order\x00-1", '1', $value),
            'Conversion key must not contain U+0000',
        ];
        yield 'subject with U+0000' => [
            static fn(AbTesting $abTesting): mixed => $abTesting->assign('checkout', "user\x00-1"),
            'Subject id must not contain U+0000',
        ];
    }

    /**
     * T4: the receipt of a repeated exposure names the exposure that was recorded.
     */
    public function aScopedCopyRecordsAnExposureOnce(): void
    {
        $abTesting = $this->abTesting()->scoped();
        $assignment = $abTesting->assign('checkout', 'user-1');
        $first = $abTesting->expose($assignment);
        $second = $abTesting->expose($assignment);

        Assert::count($this->tracker->exposures, 1);
        Assert::same($second, $first);
        Assert::same($second?->receipt()->exposureEventId, $this->tracker->exposures[0]->eventId);

        $next = $this->abTesting()->scoped();
        $next->expose($next->assign('checkout', 'user-1'));

        Assert::count($this->tracker->exposures, 2);
    }

    public function aScopedCopyKeepsEverythingElse(): void
    {
        $abTesting = $this->abTesting(dimensions: new DimensionAllowList('country'))->scoped();
        $event = $abTesting->expose($abTesting->assign(
            'checkout',
            'user-1',
            new AssignmentContext(attributes: ['country' => 'DE']),
        ));

        Assert::same($event?->eventId, 'id-1');
        Assert::same($event->dimensions, ['country' => 'DE']);
        Assert::same($event->occurredAt->format('Y-m-d H:i:s'), '2026-12-29 10:20:30');
    }

    public function aScopedCopyUsesTheStoreOfTheRequestOrTheSharedOne(): void
    {
        $shared = new InMemoryAssignmentStore();
        $own = new InMemoryAssignmentStore();
        $abTesting = $this->abTesting(store: $shared);

        Assert::same($abTesting->store(), $shared);
        Assert::same($abTesting->scoped()->store(), $shared);
        Assert::same($abTesting->scoped($own)->store(), $own);
        Assert::null($this->abTesting()->store());

        $abTesting->scoped()->assign('checkout', 'user-1');
        $abTesting->scoped($own)->assign('checkout', 'user-2');

        Assert::notNull($shared->get('checkout', 'user-1'));
        Assert::null($shared->get('checkout', 'user-2'));
        Assert::notNull($own->get('checkout', 'user-2'));
    }

    public function sharesTheRegistryItWasGiven(): void
    {
        $registry = new ExperimentRegistry(new ConfigExperimentProvider(self::EXPERIMENTS));
        $abTesting = new AbTesting(experiments: $registry);

        Assert::same($abTesting->experiments(), $registry);
        Assert::same($abTesting->scoped()->experiments(), $registry);
        Assert::true($this->abTesting()->experiments()->has('closed'));
    }

    private function abTesting(?AssignmentStore $store = null, ?DimensionAllowList $dimensions = null): AbTesting
    {
        return new AbTesting(
            experiments: new ConfigExperimentProvider(self::EXPERIMENTS),
            tracker: $this->tracker,
            store: $store,
            dimensions: $dimensions,
            clock: new FrozenClock(),
            eventIds: new SequentialIds(),
        );
    }
}
