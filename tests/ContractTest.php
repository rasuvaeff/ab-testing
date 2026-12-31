<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tests;

use DateTimeImmutable;
use Rasuvaeff\AbTesting\AbTesting;
use Rasuvaeff\AbTesting\Assignment;
use Rasuvaeff\AbTesting\AssignmentContext;
use Rasuvaeff\AbTesting\AssignmentSource;
use Rasuvaeff\AbTesting\ConfigExperimentProvider;
use Rasuvaeff\AbTesting\DecisionReason;
use Rasuvaeff\AbTesting\Event\AssignmentReceipt;
use Rasuvaeff\AbTesting\Event\ConversionValue;
use Rasuvaeff\AbTesting\Event\EventSerializer;
use Rasuvaeff\AbTesting\Event\ExposureEvent;
use Rasuvaeff\AbTesting\Experiment;
use Rasuvaeff\AbTesting\Internal\CanonicalJson;
use Rasuvaeff\AbTesting\Targeting\RuleParser;
use Rasuvaeff\AbTesting\Targeting\ShareRule;
use Rasuvaeff\AbTesting\Tests\Support\Events;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

/**
 * Contract v1 against `fixtures/contract-v1.json`, which `fixtures/generate.py`
 * computes from docs/contract-v1.md without this code. A red test here means
 * stored assignments and collected events no longer mean what they meant:
 * fix the code, do not regenerate the file.
 */
#[Test]
#[Covers(ShareRule::class)]
#[Covers(Experiment::class)]
#[Covers(CanonicalJson::class)]
#[Covers(EventSerializer::class)]
#[Covers(AbTesting::class)]
final class ContractTest
{
    #[DataProvider('assignmentProvider')]
    public function drawsTheReferenceVariant(string $salt, string $subject, array $variants, string $variant): void
    {
        Assert::same($this->experiment($salt, $variants)->draw($subject), $variant);
    }

    public static function assignmentProvider(): iterable
    {
        foreach (self::fixture()['assignments'] as $index => $case) {
            yield sprintf('#%d %s:%s', $index, $case['salt'], $case['subject'])
                => [$case['salt'], $case['subject'], $case['variants'], $case['variant']];
        }
    }

    #[DataProvider('sequenceProvider')]
    public function drawsTheReferenceSequence(string $salt, array $variants, int $count, string $sha256): void
    {
        $experiment = $this->experiment($salt, $variants);
        $drawn = array_map(static fn(int $n): string => $experiment->draw('user-' . $n), range(0, $count - 1));

        Assert::same(hash('sha256', implode(',', $drawn)), $sha256);
    }

    public static function sequenceProvider(): iterable
    {
        foreach (self::fixture()['sequences'] as $index => $case) {
            yield sprintf('#%d %s', $index, $case['salt']) => [$case['salt'], $case['variants'], $case['count'], $case['sha256']];
        }
    }

    #[DataProvider('canonicalProvider')]
    public function writesTheReferenceCanonicalJson(mixed $value, string $json): void
    {
        Assert::same(CanonicalJson::encode($value), $json);
    }

    public static function canonicalProvider(): iterable
    {
        foreach (self::fixture()['canonical'] as $index => $case) {
            yield sprintf('#%d %s', $index, $case['json']) => [$case['value'], $case['json']];
        }
    }

    #[DataProvider('fingerprintProvider')]
    public function takesTheReferenceFingerprint(string $value, string $fingerprint): void
    {
        Assert::same(CanonicalJson::fingerprint($value), $fingerprint);
    }

    public static function fingerprintProvider(): iterable
    {
        foreach (self::fixture()['fingerprints'] as $case) {
            yield 'of "' . $case['value'] . '"' => [$case['value'], $case['fingerprint']];
        }
    }

    #[DataProvider('allocationProvider')]
    public function givesTheReferenceAllocationId(string $salt, array $variants, ?array $targeting, string $id): void
    {
        $experiment = new Experiment(
            name: 'any-name',
            variants: $variants,
            fallbackVariant: 'a',
            salt: $salt,
            targeting: $targeting === null ? null : (new RuleParser())->parse($targeting),
        );

        Assert::same($experiment->allocationId, $id);
    }

    public static function allocationProvider(): iterable
    {
        foreach ([...self::fixture()['allocations'], ...self::fixture()['shareAllocations']] as $index => $case) {
            yield sprintf('#%d %s', $index, $case['canonical'])
                => [$case['salt'], $case['variants'], $case['targeting'], $case['id']];
        }
    }

    #[DataProvider('slotProvider')]
    public function givesTheReferenceSlot(string $salt, string $subject, int $slot): void
    {
        Assert::same($this->slot($salt, $subject), $slot);
        Assert::true((new ShareRule($salt, $slot, $slot + 1))->matches(new AssignmentContext(), $subject));
    }

    public static function slotProvider(): iterable
    {
        foreach (self::fixture()['slots'] as $case) {
            yield $case['salt'] . ' / ' . $case['subject'] => [$case['salt'], $case['subject'], $case['slot']];
        }
    }

    #[DataProvider('slotSequenceProvider')]
    public function givesTheReferenceSlotsOfManySubjects(string $salt, int $count, int $below, string $hash): void
    {
        $half = new ShareRule($salt, 0, 5000);
        $slots = [];
        $inside = 0;

        for ($number = 0; $number < $count; ++$number) {
            $slots[] = $this->slot($salt, 'user-' . $number);
            $inside += (int) $half->matches(new AssignmentContext(), 'user-' . $number);
        }

        Assert::same(hash('sha256', implode(',', $slots)), $hash);
        Assert::same($inside, $below);
    }

    public static function slotSequenceProvider(): iterable
    {
        foreach (self::fixture()['slotSequences'] as $case) {
            yield $case['salt'] => [$case['salt'], $case['count'], $case['below5000'], $case['sha256']];
        }
    }

    #[DataProvider('conversionIdProvider')]
    public function derivesTheReferenceConversionId(string $experiment, string $goal, string $key, string $id): void
    {
        $event = $this->abTesting()->convert(Events::assignment(experiment: $experiment), goal: $goal, key: $key);

        Assert::same($event?->eventId, $id);
    }

    public static function conversionIdProvider(): iterable
    {
        foreach (self::fixture()['eventIds']['conversion'] as $index => $case) {
            yield '#' . $index => [$case['experiment'], $case['goal'], $case['key'], $case['id']];
        }
    }

    #[DataProvider('refundIdProvider')]
    public function derivesTheReferenceRefundId(string $conversionKey, string $refundKey, string $id): void
    {
        $refund = $this->abTesting()->refund($conversionKey, $refundKey, new ConversionValue(minor: 1, currency: 'EUR'));

        Assert::same($refund->eventId, $id);
    }

    public static function refundIdProvider(): iterable
    {
        foreach (self::fixture()['eventIds']['refund'] as $index => $case) {
            yield '#' . $index => [$case['conversionKey'], $case['refundKey'], $case['id']];
        }
    }

    public function writesTheReferenceExposureRow(): void
    {
        ['input' => $input, 'row' => $row] = self::fixture()['events']['exposure'];

        $event = new ExposureEvent(
            eventId: $input['eventId'],
            occurredAt: $this->time($input['occurredAtMs']),
            assignment: new Assignment(
                experiment: $input['experiment'],
                variant: $input['variant'],
                subjectId: $input['subjectId'],
                reason: DecisionReason::from($input['reason']),
                source: AssignmentSource::from($input['source']),
                allocationId: $input['allocationId'],
                variantWeight: $input['variantWeight'],
                totalWeight: $input['totalWeight'],
                context: new AssignmentContext(environment: $input['environment']),
            ),
            dimensions: $input['dimensions'],
        );

        Assert::same((new EventSerializer())->exposure($event), $row);
    }

    public function writesTheReferenceConversionRow(): void
    {
        ['input' => $input, 'row' => $row] = self::fixture()['events']['conversion'];

        $event = $this->abTesting()->convert(
            source: new AssignmentReceipt(
                exposureEventId: $input['exposureEventId'],
                exposedAt: $this->time($input['occurredAtMs']),
                experiment: $input['experiment'],
                variant: $input['variant'],
                subjectId: $input['subjectId'],
                reason: DecisionReason::from($input['reason']),
                source: AssignmentSource::from($input['source']),
                allocationId: $input['allocationId'],
            ),
            goal: $input['goal'],
            key: $input['conversionKey'],
            value: new ConversionValue(minor: $input['valueMinor'], currency: $input['currency']),
            occurredAt: $this->time($input['occurredAtMs']),
        );

        Assert::notNull($event);
        Assert::same((new EventSerializer())->conversion($event), $row);
    }

    public function writesTheReferenceRefundRow(): void
    {
        ['input' => $input, 'row' => $row] = self::fixture()['events']['refund'];

        $event = $this->abTesting()->refund(
            conversionKey: $input['conversionKey'],
            refundKey: $input['refundKey'],
            value: new ConversionValue(minor: $input['valueMinor'], currency: $input['currency']),
            occurredAt: $this->time($input['occurredAtMs']),
        );

        Assert::same((new EventSerializer())->refund($event), $row);
    }

    private function experiment(string $salt, array $variants): Experiment
    {
        return new Experiment(
            name: 'any-name',
            variants: $variants,
            fallbackVariant: (string) array_key_first($variants),
            salt: $salt,
        );
    }

    /**
     * The rule only tells whether a slot is inside, so the slot is found by halves.
     */
    private function slot(string $salt, string $subject): int
    {
        $from = 0;
        $to = ShareRule::SLOTS;

        while ($to - $from > 1) {
            $middle = intdiv($from + $to, 2);
            (new ShareRule($salt, $from, $middle))->matches(new AssignmentContext(), $subject) ? $to = $middle : $from = $middle;
        }

        return $from;
    }

    private function abTesting(): AbTesting
    {
        return new AbTesting(experiments: new ConfigExperimentProvider([]));
    }

    private function time(int $milliseconds): DateTimeImmutable
    {
        // another zone on purpose: the row must be in UTC whatever the event was given
        return (new DateTimeImmutable(sprintf('@%d.%03d', intdiv($milliseconds, 1000), $milliseconds % 1000)))
            ->setTimezone(new \DateTimeZone('Asia/Tokyo'));
    }

    private static function fixture(): array
    {
        return json_decode(
            (string) file_get_contents(__DIR__ . '/../fixtures/contract-v1.json'),
            associative: true,
            flags: JSON_THROW_ON_ERROR,
        );
    }
}
