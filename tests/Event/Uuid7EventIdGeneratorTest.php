<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tests\Event;

use DateTimeImmutable;
use Rasuvaeff\AbTesting\Event\Uuid7EventIdGenerator;
use Rasuvaeff\AbTesting\Tests\Support\FrozenClock;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Test;

#[Test]
#[Covers(Uuid7EventIdGenerator::class)]
final class Uuid7EventIdGeneratorTest
{
    public function followsTheLayoutOfRfc9562(): void
    {
        // the timestamp of the example in RFC 9562, appendix A.6
        $clock = new FrozenClock(new DateTimeImmutable('2022-02-22 19:22:22.000 UTC'));
        $generator = new Uuid7EventIdGenerator($clock);
        $variants = [];
        $randomBits = [];

        for ($n = 0; $n < 500; ++$n) {
            $id = $generator->generate();

            Assert::string($id)->matchesRegex('/^017f22e2-79b0-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/');
            $variants[$id[19]] = true;
            $randomBits[$id[15]] = true;
        }

        // both free bits next to the variant, and the four next to the version, do vary
        Assert::count($variants, 4);
        Assert::count($randomBits, 16);
    }

    public function idsOfALaterMillisecondSortAfter(): void
    {
        $clock = new FrozenClock(new DateTimeImmutable('2026-12-29 10:20:30.999 UTC'));
        $generator = new Uuid7EventIdGenerator($clock);
        $earlier = $generator->generate();
        $clock->now = new DateTimeImmutable('2026-12-29 10:20:31.000 UTC');

        Assert::true(strcmp($earlier, $generator->generate()) < 0);
    }

    public function doesNotRepeatWithinAMillisecond(): void
    {
        $generator = new Uuid7EventIdGenerator(new FrozenClock());
        $ids = array_map($generator->generate(...), range(1, 1000));

        Assert::count(array_unique($ids), 1000);
    }
}
