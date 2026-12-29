<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tests\Internal;

use DateTimeImmutable;
use Rasuvaeff\AbTesting\Internal\Moment;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

#[Test]
#[Covers(Moment::class)]
final class MomentTest
{
    #[DataProvider('timeProvider')]
    public function isUtcCutToMilliseconds(string $time, string $expected): void
    {
        $normalised = Moment::normalise(new DateTimeImmutable($time));

        Assert::same($normalised->format('Y-m-d H:i:s.u e'), $expected);
    }

    public static function timeProvider(): iterable
    {
        yield 'cut, not rounded' => ['2026-12-31 23:59:59.999999 UTC', '2026-12-31 23:59:59.999000 UTC'];
        yield 'another zone, the day before' => ['2026-01-01 01:02:03.004005 +05:30', '2025-12-31 19:32:03.004000 UTC'];
        yield 'before 1970' => ['1969-12-31 23:59:59.123456 UTC', '1969-12-31 23:59:59.123000 UTC'];
        yield 'the repeated hour of a clock change' => ['2026-10-25 02:30:15.5 CET', '2026-10-25 01:30:15.500000 UTC'];
    }
}
