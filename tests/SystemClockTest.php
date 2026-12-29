<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tests;

use Rasuvaeff\AbTesting\SystemClock;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Test;

#[Test]
#[Covers(SystemClock::class)]
final class SystemClockTest
{
    public function tellsTheTimeInUtc(): void
    {
        $now = (new SystemClock())->now();

        Assert::same($now->getTimezone()->getName(), 'UTC');
        Assert::true(abs($now->getTimestamp() - time()) <= 1);
    }
}
