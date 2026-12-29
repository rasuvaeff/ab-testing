<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tests\Internal;

use InvalidArgumentException;
use Rasuvaeff\AbTesting\Internal\Text;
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
        yield 'any characters' => ["a\n\0:/🙂", 64];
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
    }

    public function allowsAHundredAndNinetyBytesByDefault(): void
    {
        Assert::same(\strlen(Text::require(str_repeat('x', 190), 'Subject id')), 190);

        Expect::exception(InvalidArgumentException::class);

        Text::require(str_repeat('x', 191), 'Subject id');
    }
}
