<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tests\Event;

use DateTimeImmutable;
use InvalidArgumentException;
use Rasuvaeff\AbTesting\AssignmentSource;
use Rasuvaeff\AbTesting\DecisionReason;
use Rasuvaeff\AbTesting\Event\AssignmentReceipt;
use Rasuvaeff\AbTesting\Tests\Support\Events;
use Rasuvaeff\PropertyTesting\ArbitraryInterface;
use Rasuvaeff\PropertyTesting\Gen;
use Rasuvaeff\PropertyTesting\Property;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Test;

#[Test]
#[Covers(AssignmentReceipt::class)]
final class AssignmentReceiptTest
{
    private const array DATA = [
        'a' => '0123456789abcdef',
        'at' => 1_798_539_630_123,
        'e' => 'checkout',
        'id' => 'exposure-1',
        'r' => 'assigned',
        's' => 'user-1',
        'src' => 'computed',
        'v' => 'green',
    ];

    public function writesShortKeysInByteOrder(): void
    {
        Assert::same(Events::exposure()->receipt()->toArray(), self::DATA);
    }

    public function readsWhatItWrites(): void
    {
        $receipt = AssignmentReceipt::fromArray(self::DATA);

        Assert::equals($receipt, Events::exposure()->receipt());
        Assert::same($receipt->toArray(), self::DATA);
    }

    #[Property(runs: 200)]
    public function survivesTheRoundTrip(
        string $subject,
        DateTimeImmutable $time,
        DecisionReason $reason,
        AssignmentSource $source,
    ): void {
        $receipt = new AssignmentReceipt(
            exposureEventId: 'exposure-1',
            exposedAt: $time,
            experiment: 'checkout',
            variant: 'green',
            subjectId: $subject,
            reason: $reason,
            source: $source,
            allocationId: '0123456789abcdef',
        );

        Assert::equals(AssignmentReceipt::fromArray($receipt->toArray()), $receipt);
    }

    /** @return array<string, ArbitraryInterface> */
    public static function survivesTheRoundTripGenerators(): array
    {
        return [
            'subject' => Gen::stringFrom('ab:я🙂 /', minLength: 1, maxLength: 40),
            'time' => Gen::datetime(new DateTimeImmutable('1970-01-02 UTC'), new DateTimeImmutable('2100-01-01 UTC')),
            'reason' => Gen::enum(DecisionReason::class),
            'source' => Gen::enum(AssignmentSource::class),
        ];
    }

    #[DataProvider('invalidProvider')]
    public function rejects(array $change, string $message): void
    {
        Expect::exception(InvalidArgumentException::class)->withMessage($message);

        AssignmentReceipt::fromArray([...self::DATA, ...$change]);
    }

    public static function invalidProvider(): iterable
    {
        yield 'no time' => [['at' => null], 'Receipt field "at" must be a time in milliseconds'];
        yield 'time as text' => [['at' => '1'], 'Receipt field "at" must be a time in milliseconds'];
        yield 'time before 1970' => [['at' => -1], 'Receipt field "at" must be a time in milliseconds'];
        yield 'time in the year 10000' => [['at' => 253_402_300_800_000], 'Receipt field "at" must be a time in milliseconds'];
        yield 'time that would wrap around' => [['at' => 99_999_999_999_999_999], 'Receipt field "at" must be a time in milliseconds'];
        yield 'largest integer as the time' => [['at' => PHP_INT_MAX], 'Receipt field "at" must be a time in milliseconds'];
        yield 'subject with U+0000' => [['s' => "user\x00-1"], 'Subject id must not contain U+0000'];
        yield 'unknown reason' => [['r' => 'because'], 'Receipt field "r" is not a decision reason'];
        yield 'unknown source' => [['src' => 'air'], 'Receipt field "src" is not an assignment source'];
        yield 'subject as a number' => [['s' => 7], 'Receipt field "s" must be a string'];
        yield 'no variant' => [['v' => null], 'Receipt field "v" must be a string'];
        yield 'empty event id' => [['id' => ''], 'Exposure event id must not be empty'];
        yield 'long experiment' => [['e' => str_repeat('e', 65)], 'Experiment must be at most 64 bytes, got 65'];
        yield 'long variant' => [['v' => str_repeat('v', 65)], 'Variant must be at most 64 bytes, got 65'];
        yield 'empty subject' => [['s' => ''], 'Subject id must not be empty'];
        yield 'long allocation' => [['a' => str_repeat('a', 65)], 'Allocation id must be at most 64 bytes, got 65'];
    }

    public function acceptsTheFirstMillisecondOf1970(): void
    {
        Assert::same(AssignmentReceipt::fromArray([...self::DATA, 'at' => 0])->toArray()['at'], 0);
    }

    public function acceptsTheLastMillisecondTheTimeFormatHolds(): void
    {
        $receipt = AssignmentReceipt::fromArray([...self::DATA, 'at' => 253_402_300_799_999]);

        Assert::same($receipt->exposedAt->format('Y-m-d H:i:s.v'), '9999-12-31 23:59:59.999');
        Assert::same($receipt->toArray()['at'], 253_402_300_799_999);
    }

    public function rejectsNothingAtAll(): void
    {
        Expect::exception(InvalidArgumentException::class);

        AssignmentReceipt::fromArray([]);
    }
}
