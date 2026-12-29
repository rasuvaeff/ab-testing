<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tests\Event;

use InvalidArgumentException;
use Rasuvaeff\AbTesting\Event\ConversionValue;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Test;

#[Test]
#[Covers(ConversionValue::class)]
final class ConversionValueTest
{
    #[DataProvider('validProvider')]
    public function keepsTheAmount(int $minor): void
    {
        $value = new ConversionValue(minor: $minor, currency: 'RUB');

        Assert::same($value->minor, $minor);
        Assert::same($value->currency, 'RUB');
    }

    public static function validProvider(): iterable
    {
        yield 'zero: a free order is an order' => [0];
        yield 'largest' => [2 ** 53 - 1];
    }

    #[DataProvider('invalidProvider')]
    public function rejects(int $minor, string $currency, string $message): void
    {
        Expect::exception(InvalidArgumentException::class)->withMessage($message);

        new ConversionValue(minor: $minor, currency: $currency);
    }

    public static function invalidProvider(): iterable
    {
        yield 'negative' => [-1, 'RUB', 'Amount must be 0 to 9007199254740991 minor units, got -1'];
        yield 'too large' => [2 ** 53, 'RUB', 'Amount must be 0 to 9007199254740991 minor units, got 9007199254740992'];
        yield 'lower case' => [1, 'rub', 'Currency must be a three-letter ISO 4217 code, got "rub"'];
        yield 'too short' => [1, 'RU', 'Currency must be a three-letter ISO 4217 code, got "RU"'];
        yield 'too long' => [1, 'RUBL', 'Currency must be a three-letter ISO 4217 code, got "RUBL"'];
        yield 'leading space' => [1, ' RUB', 'Currency must be a three-letter ISO 4217 code, got " RUB"'];
        yield 'trailing newline' => [1, "RUB\n", "Currency must be a three-letter ISO 4217 code, got \"RUB\n\""];
        yield 'empty' => [1, '', 'Currency must be a three-letter ISO 4217 code, got ""'];
    }
}
