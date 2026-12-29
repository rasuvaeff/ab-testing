<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tests\Internal;

use InvalidArgumentException;
use Rasuvaeff\AbTesting\Internal\CanonicalJson;
use Rasuvaeff\PropertyTesting\ArbitraryInterface;
use Rasuvaeff\PropertyTesting\Gen;
use Rasuvaeff\PropertyTesting\Property;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Test;

#[Test]
#[Covers(CanonicalJson::class)]
final class CanonicalJsonTest
{
    public function doesNotDependOnThePrecisionOfTheRuntime(): void
    {
        $before = ini_set('serialize_precision', '5');

        try {
            Assert::same(CanonicalJson::encode(0.123456789), '{"$float":"3fbf9add3739635f"}');
            Assert::notSame(CanonicalJson::encode(0.123456789), CanonicalJson::encode(0.123456788));
        } finally {
            ini_set('serialize_precision', (string) $before);
        }
    }

    public function sortsNumericKeysAsText(): void
    {
        Assert::same(CanonicalJson::encode([10 => 'a', 9 => 'b', 'x' => 'c']), '{"10":"a","9":"b","x":"c"}');
    }

    #[DataProvider('impossibleProvider')]
    public function rejectsWhatHasNoCanonicalForm(mixed $value, string $message): void
    {
        Expect::exception(InvalidArgumentException::class)->withMessage($message);

        CanonicalJson::encode(['nested' => [$value]]);
    }

    public static function impossibleProvider(): iterable
    {
        yield 'object' => [new \stdClass(), 'Only arrays, scalars and null have a canonical form, got stdClass'];
        yield 'NaN' => [NAN, 'NaN and infinity have no canonical form'];
        yield 'infinity' => [-INF, 'NaN and infinity have no canonical form'];
        yield 'broken UTF-8' => ["\xC3", 'Only valid UTF-8 has a canonical form'];
    }

    public function ordersMembersWithoutDuplicates(): void
    {
        $members = CanonicalJson::orderless(
            members: ['x' => ['id' => 10], 'y' => ['id' => 9], 'z' => ['id' => 10]],
            record: static fn(array $member): int => $member['id'],
        );

        Assert::same($members, [['id' => 10], ['id' => 9]]);
    }

    /**
     * @param array<string, mixed> $value
     */
    #[Property(runs: 200)]
    public function orderOfKeysHasNoMeaning(array $value): void
    {
        Assert::same(CanonicalJson::encode(array_reverse($value, preserve_keys: true)), CanonicalJson::encode($value));
    }

    /** @return array<string, ArbitraryInterface> */
    public static function orderOfKeysHasNoMeaningGenerators(): array
    {
        return ['value' => Gen::dictOf(Gen::stringFrom('abz_-я', minLength: 1, maxLength: 8), Gen::json(), minSize: 1, maxSize: 6)];
    }
}
