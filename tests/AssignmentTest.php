<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tests;

use Rasuvaeff\AbTesting\Assignment;
use Rasuvaeff\AbTesting\DecisionReason;
use Rasuvaeff\AbTesting\Tests\Support\Events;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

#[Test]
#[Covers(Assignment::class)]
#[Covers(DecisionReason::class)]
final class AssignmentTest
{
    public function comparesTheVariant(): void
    {
        Assert::true(Events::assignment(variant: 'green')->is('green'));
        Assert::false(Events::assignment(variant: 'green')->is('control'));
    }

    #[DataProvider('reasonProvider')]
    public function knowsWhetherTheSubjectTakesPart(DecisionReason $reason, bool $fallback): void
    {
        Assert::same(Events::assignment(reason: $reason)->isFallback(), $fallback);
        Assert::same($reason->isFallback(), $fallback);
    }

    public static function reasonProvider(): iterable
    {
        yield 'assigned' => [DecisionReason::Assigned, false];
        yield 'forced' => [DecisionReason::Forced, false];
        yield 'disabled' => [DecisionReason::FallbackDisabled, true];
        yield 'targeting mismatch' => [DecisionReason::FallbackTargetingMismatch, true];
        yield 'no subject' => [DecisionReason::FallbackNoSubject, true];
    }
}
