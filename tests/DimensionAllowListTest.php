<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tests;

use InvalidArgumentException;
use Rasuvaeff\AbTesting\AssignmentContext;
use Rasuvaeff\AbTesting\DimensionAllowList;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Test;

#[Test]
#[Covers(DimensionAllowList::class)]
final class DimensionAllowListTest
{
    public function letsThroughOnlyWhatIsListed(): void
    {
        $context = new AssignmentContext(attributes: ['country' => 'DE', 'email' => 'a@example.com', 'returning' => false]);

        Assert::same(
            (new DimensionAllowList('returning', 'country', 'device'))->filter($context),
            ['country' => 'DE', 'returning' => false],
        );
    }

    public function isEmptyByDefault(): void
    {
        Assert::same((new DimensionAllowList())->filter(new AssignmentContext(attributes: ['country' => 'DE'])), []);
    }

    public function hasNothingToFilterWithoutAContext(): void
    {
        Assert::same((new DimensionAllowList('country'))->filter(null), []);
    }

    #[DataProvider('validNameProvider')]
    public function acceptsAName(string $name): void
    {
        Assert::same(
            (new DimensionAllowList($name))->filter(new AssignmentContext(attributes: [$name => 1])),
            [$name => 1],
        );
    }

    public static function validNameProvider(): iterable
    {
        yield 'one letter' => ['a'];
        yield 'underscore first' => ['_a'];
        yield 'every kind of character' => ['Country_2'];
        yield 'longest' => [str_repeat('a', 64)];
    }

    #[DataProvider('invalidNameProvider')]
    public function rejectsAName(string $name): void
    {
        Expect::exception(InvalidArgumentException::class)->withMessage(
            sprintf('Invalid dimension name "%s": a letter or "_", then letters, digits or "_", 64 at most', $name),
        );

        new DimensionAllowList('country', $name);
    }

    public static function invalidNameProvider(): iterable
    {
        yield 'empty' => [''];
        yield 'leading digit' => ['2nd'];
        yield 'dash' => ['a-b'];
        yield 'dash first' => ['-ab'];
        yield 'trailing newline' => ["country\n"];
        yield 'too long' => [str_repeat('a', 65)];
    }
}
