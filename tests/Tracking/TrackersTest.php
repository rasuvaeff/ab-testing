<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tests\Tracking;

use Psr\Log\LogLevel;
use Rasuvaeff\AbTesting\DecisionReason;
use Rasuvaeff\AbTesting\Event\EventSerializer;
use Rasuvaeff\AbTesting\Exception\TrackingFailedException;
use Rasuvaeff\AbTesting\Tests\Support\Events;
use Rasuvaeff\AbTesting\Tests\Support\FailingTracker;
use Rasuvaeff\AbTesting\Tests\Support\RecordingLogger;
use Rasuvaeff\AbTesting\Tests\Support\RecordingTracker;
use Rasuvaeff\AbTesting\Tracking\CompositeTracker;
use Rasuvaeff\AbTesting\Tracking\DeduplicatingExposureTracker;
use Rasuvaeff\AbTesting\Tracking\EventTracker;
use Rasuvaeff\AbTesting\Tracking\FailSafeExposureTracker;
use Rasuvaeff\AbTesting\Tracking\LoggerTracker;
use Rasuvaeff\AbTesting\Tracking\NullTracker;
use RuntimeException;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Test;

#[Test]
#[Covers(NullTracker::class)]
#[Covers(LoggerTracker::class)]
#[Covers(CompositeTracker::class)]
#[Covers(FailSafeExposureTracker::class)]
#[Covers(DeduplicatingExposureTracker::class)]
#[Covers(TrackingFailedException::class)]
final class TrackersTest
{
    public function nullTrackerRecordsNothing(): void
    {
        $tracker = new NullTracker();
        $tracker->trackConversion(Events::conversion());
        $tracker->trackRefund(Events::refund());

        Assert::null($tracker->trackExposure(Events::exposure()));
    }

    public function loggerWritesTheRowUnderTheEventType(): void
    {
        $logger = new RecordingLogger();
        $tracker = new LoggerTracker($logger);
        $serializer = new EventSerializer();
        $exposure = Events::exposure();

        Assert::same($tracker->trackExposure($exposure), $exposure);
        $tracker->trackConversion(Events::conversion());
        $tracker->trackRefund(Events::refund());

        Assert::same($logger->records, [
            ['level' => 'info', 'message' => 'ab.exposure.v1', 'context' => ['event' => $serializer->exposure($exposure)]],
            ['level' => 'info', 'message' => 'ab.conversion.v1', 'context' => ['event' => $serializer->conversion(Events::conversion())]],
            ['level' => 'info', 'message' => 'ab.refund.v1', 'context' => ['event' => $serializer->refund(Events::refund())]],
        ]);
    }

    public function loggerUsesTheGivenLevel(): void
    {
        $logger = new RecordingLogger();
        (new LoggerTracker($logger, LogLevel::NOTICE))->trackRefund(Events::refund());

        Assert::same($logger->records[0]['level'], 'notice');
    }

    public function compositeSendsEveryEventToEveryTracker(): void
    {
        $first = new RecordingTracker();
        $second = new RecordingTracker();
        $tracker = new CompositeTracker($first, $second);

        $tracker->trackExposure($exposure = Events::exposure());
        $tracker->trackConversion($conversion = Events::conversion());
        $tracker->trackRefund($refund = Events::refund());

        foreach ([$first, $second] as $received) {
            Assert::same($received->exposures, [$exposure]);
            Assert::same($received->conversions, [$conversion]);
            Assert::same($received->refunds, [$refund]);
        }
    }

    public function compositeAnswersWithTheFirstRecordedExposure(): void
    {
        $earlier = Events::exposure('earlier');
        $remembering = new DeduplicatingExposureTracker(new RecordingTracker());
        $remembering->trackExposure($earlier);
        $later = Events::exposure('later');

        Assert::same((new CompositeTracker(new NullTracker(), $remembering, new RecordingTracker()))->trackExposure($later), $earlier);
        Assert::same((new CompositeTracker(new RecordingTracker(), $remembering))->trackExposure($later), $later);
        Assert::null((new CompositeTracker(new NullTracker()))->trackExposure($later));
        Assert::null((new CompositeTracker())->trackExposure($later));
    }

    /**
     * T5.
     */
    #[DataProvider('eventProvider')]
    public function compositeCallsTheRestAfterAFailureAndThenReportsEvery(\Closure $track, string $received): void
    {
        $last = new RecordingTracker();
        $tracker = new CompositeTracker(new FailingTracker('queue is down'), new FailingTracker('log is full'), $last);
        $thrown = null;

        try {
            $track($tracker);
        } catch (TrackingFailedException $failure) {
            $thrown = $failure;
        }

        Assert::count($last->{$received}, 1);
        Assert::same($thrown?->getMessage(), 'Tracking failed in 2 tracker(s): queue is down; log is full');
        Assert::count($thrown->failures, 2);
        Assert::same($thrown->getPrevious(), $thrown->failures[0]);
        Assert::same($thrown->failures[1]->getMessage(), 'log is full');
    }

    public static function eventProvider(): iterable
    {
        yield 'exposure' => [static fn(EventTracker $tracker): mixed => $tracker->trackExposure(Events::exposure()), 'exposures'];
        yield 'conversion' => [static fn(EventTracker $tracker): mixed => $tracker->trackConversion(Events::conversion()), 'conversions'];
        yield 'refund' => [static fn(EventTracker $tracker): mixed => $tracker->trackRefund(Events::refund()), 'refunds'];
    }

    public function failSafeLogsALostExposure(): void
    {
        $logger = new RecordingLogger();
        $tracker = new FailSafeExposureTracker(new FailingTracker('queue is down'), $logger);

        Assert::null($tracker->trackExposure(Events::exposure()));
        Assert::count($logger->records, 1);
        Assert::same($logger->records[0]['level'], 'error');
        Assert::same($logger->records[0]['message'], 'A/B exposure was not recorded');
        Assert::same($logger->records[0]['context']['experiment'], 'checkout');
        Assert::same($logger->records[0]['context']['event_id'], 'exposure-1');
        Assert::instanceOf($logger->records[0]['context']['exception'], RuntimeException::class);
    }

    public function failSafePassesEverythingOn(): void
    {
        $inner = new RecordingTracker();
        $logger = new RecordingLogger();
        $tracker = new FailSafeExposureTracker($inner, $logger);
        $exposure = Events::exposure();

        Assert::same($tracker->trackExposure($exposure), $exposure);
        $tracker->trackConversion($conversion = Events::conversion());
        $tracker->trackRefund($refund = Events::refund());

        Assert::same($inner->conversions, [$conversion]);
        Assert::same($inner->refunds, [$refund]);
        Assert::same($logger->records, []);
    }

    #[DataProvider('orderEventProvider')]
    public function failSafeDoesNotHideALostOrderEvent(\Closure $track): void
    {
        Expect::exception(RuntimeException::class)->withMessage('queue is down');

        $track(new FailSafeExposureTracker(new FailingTracker('queue is down'), new RecordingLogger()));
    }

    public static function orderEventProvider(): iterable
    {
        yield 'conversion' => [static fn(EventTracker $tracker): mixed => $tracker->trackConversion(Events::conversion())];
        yield 'refund' => [static fn(EventTracker $tracker): mixed => $tracker->trackRefund(Events::refund())];
    }

    /**
     * T4.
     */
    public function deduplicationAnswersWithTheExposureThatWasRecorded(): void
    {
        $inner = new RecordingTracker();
        $tracker = new DeduplicatingExposureTracker($inner);
        $first = Events::exposure('first');

        Assert::same($tracker->trackExposure($first), $first);
        Assert::same($tracker->trackExposure(Events::exposure('second')), $first);
        Assert::same($inner->exposures, [$first]);
    }

    #[DataProvider('differentProvider')]
    public function deduplicationKeepsDifferentExposuresApart(array $change): void
    {
        $inner = new RecordingTracker();
        $tracker = new DeduplicatingExposureTracker($inner);

        $tracker->trackExposure(Events::exposure('first'));
        $tracker->trackExposure(Events::exposure('second', Events::assignment(...$change)));

        Assert::count($inner->exposures, 2);
    }

    public static function differentProvider(): iterable
    {
        yield 'experiment' => [['experiment' => 'pricing']];
        yield 'variant' => [['variant' => 'control']];
        yield 'subject' => [['subjectId' => 'user-2']];
        yield 'allocation' => [['allocationId' => 'fedcba9876543210']];
        yield 'reason' => [['reason' => DecisionReason::Forced]];
    }

    public function deduplicationTriesAgainWhenNothingWasRecorded(): void
    {
        $logger = new RecordingLogger();
        $tracker = new DeduplicatingExposureTracker(new FailSafeExposureTracker(new FailingTracker(), $logger));

        Assert::null($tracker->trackExposure(Events::exposure()));
        Assert::null($tracker->trackExposure(Events::exposure()));
        Assert::count($logger->records, 2);
    }

    public function deduplicationLetsEveryOrderEventThrough(): void
    {
        $inner = new RecordingTracker();
        $tracker = new DeduplicatingExposureTracker($inner);

        for ($n = 0; $n < 2; ++$n) {
            $tracker->trackConversion(Events::conversion());
            $tracker->trackRefund(Events::refund());
        }

        Assert::count($inner->conversions, 2);
        Assert::count($inner->refunds, 2);
    }
}
