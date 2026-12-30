<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tests\Internal;

use InvalidArgumentException;
use Rasuvaeff\AbTesting\Internal\Text;
use Rasuvaeff\PropertyTesting\ArbitraryInterface;
use Rasuvaeff\PropertyTesting\Classify;
use Rasuvaeff\PropertyTesting\Gen;
use Rasuvaeff\PropertyTesting\Property;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Test;

#[Test]
#[Covers(Text::class)]
final class TextTest
{
    #[DataProvider('validProvider')]
    public function returnsAValidValueUnchanged(string $value, int $maxBytes): void
    {
        Assert::same(Text::require($value, 'Goal', $maxBytes), $value);
    }

    public static function validProvider(): iterable
    {
        yield 'zero' => ['0', 1];
        yield 'space' => [' ', 1];
        yield 'at the limit, in bytes' => ['яя', 4];
        yield 'any other characters' => ["a\n\x01:/🙂", 64];
    }

    #[DataProvider('invalidProvider')]
    public function rejects(string $value, string $message): void
    {
        Expect::exception(InvalidArgumentException::class)->withMessage($message);

        Text::require($value, 'Goal', 3);
    }

    public static function invalidProvider(): iterable
    {
        yield 'empty' => ['', 'Goal must not be empty'];
        yield 'above the limit in bytes, not in characters' => ['яя', 'Goal must be at most 3 bytes, got 4'];
        yield 'broken UTF-8' => ["a\xC3", 'Goal must be valid UTF-8'];
        yield 'U+0000 alone' => ["\0", 'Goal must not contain U+0000'];
        yield 'U+0000 at the end' => ["ab\0", 'Goal must not contain U+0000'];
        yield 'U+0000 at the start' => ["\0ab", 'Goal must not contain U+0000'];
        yield 'too long before anything else' => ["\0\xC3яя", 'Goal must be at most 3 bytes, got 6'];
        yield 'broken UTF-8 before U+0000' => ["\0\xC3", 'Goal must be valid UTF-8'];
    }

    /**
     * PostgreSQL cuts a text at U+0000: "t1\0a" and "t1\0b" would be one subject.
     */
    #[Property(runs: 200)]
    public function refusesExactlyTheTextsWithTheNulCharacter(string $value): void
    {
        $refused = false;

        try {
            Assert::same(Text::require($value, 'Subject id'), $value);
        } catch (InvalidArgumentException $failure) {
            $refused = true;
            Assert::same($failure->getMessage(), 'Subject id must not contain U+0000');
        }

        Classify::cover($refused, 'has U+0000', 20.0);
        Classify::cover(!$refused, 'has none', 10.0);
        Assert::same($refused, str_contains($value, "\0"));
    }

    /** @return array<string, ArbitraryInterface> */
    public static function refusesExactlyTheTextsWithTheNulCharacterGenerators(): array
    {
        return ['value' => Gen::stringFrom("ab\0я🙂 ", minLength: 1, maxLength: 12)];
    }

    public static function refusesExactlyTheTextsWithTheNulCharacterExamples(): iterable
    {
        yield 'two subjects PostgreSQL would store as one' => ["t1\0a"];
        yield 'the other one' => ["t1\0b"];
        yield 'what they would both become' => ['t1'];
    }

    public function allowsAHundredAndNinetyBytesByDefault(): void
    {
        Assert::same(\strlen(Text::require(str_repeat('x', 190), 'Subject id')), 190);

        Expect::exception(InvalidArgumentException::class);

        Text::require(str_repeat('x', 191), 'Subject id');
    }
}
