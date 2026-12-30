<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tests;

use InvalidArgumentException;
use Rasuvaeff\AbTesting\Exception\InvalidExperimentException;
use Rasuvaeff\AbTesting\Experiment;
use Rasuvaeff\AbTesting\Targeting\AttributeRule;
use Rasuvaeff\AbTesting\Targeting\NotRule;
use Rasuvaeff\AbTesting\Targeting\TargetingRule;
use Rasuvaeff\AbTesting\Tests\Support\Generators;
use Rasuvaeff\AbTesting\Tests\Support\PrefixRule;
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
#[Covers(Experiment::class)]
final class ExperimentTest
{
    public function keepsTheDefinition(): void
    {
        $targeting = new AttributeRule('country', 'DE');
        $experiment = new Experiment(
            name: 'checkout',
            variants: ['green' => 30, 'control' => 70],
            fallbackVariant: 'control',
            enabled: false,
            salt: 'checkout.2',
            targeting: $targeting,
        );

        Assert::same($experiment->name, 'checkout');
        Assert::same($experiment->variants, ['control' => 70, 'green' => 30]);
        Assert::same($experiment->totalWeight, 100);
        Assert::same($experiment->fallbackVariant, 'control');
        Assert::false($experiment->enabled);
        Assert::same($experiment->salt, 'checkout.2');
        Assert::same($experiment->targeting, $targeting);
    }

    public function isEnabledAndSaltedWithItsNameByDefault(): void
    {
        $experiment = $this->halves();

        Assert::true($experiment->enabled);
        Assert::same($experiment->salt, 'checkout');
        Assert::null($experiment->targeting);
    }

    #[DataProvider('validNameProvider')]
    public function acceptsNames(string $name): void
    {
        $experiment = new Experiment(name: $name, variants: [$name => 1], fallbackVariant: $name);

        Assert::same($experiment->name, $name);
        Assert::same($experiment->variants, [$name => 1]);
    }

    public static function validNameProvider(): iterable
    {
        yield 'one letter' => ['a'];
        yield 'every kind of character' => ['a9_-z'];
        yield 'longest' => ['a' . str_repeat('b', 63)];
    }

    #[DataProvider('invalidNameProvider')]
    public function rejectsAnExperimentName(string $name): void
    {
        Expect::exception(InvalidExperimentException::class)->withMessage(sprintf(
            'Invalid experiment name "%s" in experiment "%s": a lower-case letter, then letters, digits, "_" or "-", 64 at most',
            $name,
            $name,
        ));

        new Experiment(name: $name, variants: ['a' => 1], fallbackVariant: 'a');
    }

    #[DataProvider('invalidNameProvider')]
    public function rejectsAVariantName(string $name): void
    {
        Expect::exception(InvalidExperimentException::class)->withMessage(sprintf(
            'Invalid variant name "%s" in experiment "checkout": a lower-case letter, then letters, digits, "_" or "-", 64 at most',
            $name,
        ));

        new Experiment(name: 'checkout', variants: ['a' => 1, $name => 1], fallbackVariant: 'a');
    }

    public static function invalidNameProvider(): iterable
    {
        yield 'empty' => [''];
        yield 'upper case' => ['Green'];
        yield 'leading digit' => ['1green'];
        yield 'leading dash' => ['-green'];
        yield 'inner upper case' => ['gReen'];
        yield 'space' => ['green button'];
        yield 'trailing newline' => ["green\n"];
        yield 'too long' => ['a' . str_repeat('b', 64)];
        yield 'list index' => ['0'];
    }

    #[DataProvider('validSaltProvider')]
    public function acceptsASalt(string $salt): void
    {
        Assert::same($this->halves(salt: $salt)->salt, $salt);
    }

    public static function validSaltProvider(): iterable
    {
        yield 'zero' => ['0'];
        yield 'every kind of character' => ['aZ9._-'];
        yield 'longest' => [str_repeat('s', 128)];
    }

    #[DataProvider('invalidSaltProvider')]
    public function rejectsASalt(string $salt): void
    {
        Expect::exception(InvalidExperimentException::class)->withMessage(
            sprintf('Salt "%s" of experiment "checkout" must be 1 to 128 characters of A-Z a-z 0-9 . _ -', $salt),
        );

        $this->halves(salt: $salt);
    }

    public static function invalidSaltProvider(): iterable
    {
        yield 'empty' => [''];
        yield 'colon, which ends the salt in the hashed string' => ['a:b'];
        yield 'space' => ['a b'];
        yield 'trailing newline' => ["a\n"];
        yield 'too long' => [str_repeat('s', 129)];
    }

    #[DataProvider('invalidWeightProvider')]
    public function rejectsAWeight(mixed $weight, string $printed): void
    {
        Expect::exception(InvalidExperimentException::class)->withMessage(sprintf(
            'Weight of variant "b" in experiment "checkout" must be a non-negative integer, got %s',
            $printed,
        ));

        new Experiment(name: 'checkout', variants: ['a' => 1, 'b' => $weight], fallbackVariant: 'a');
    }

    public static function invalidWeightProvider(): iterable
    {
        yield 'negative' => [-1, '-1'];
        yield 'fraction' => [0.5, 'float'];
        yield 'numeric string' => ['50', 'string'];
        yield 'null' => [null, 'null'];
    }

    #[DataProvider('invalidSumProvider')]
    public function rejectsASumOfWeights(array $variants, string $printed): void
    {
        Expect::exception(InvalidExperimentException::class)->withMessage(
            sprintf('Weights of experiment "checkout" must add up to 1 to 1000000, got %s', $printed),
        );

        new Experiment(name: 'checkout', variants: $variants, fallbackVariant: 'a');
    }

    public static function invalidSumProvider(): iterable
    {
        yield 'zero' => [['a' => 0, 'b' => 0], '0'];
        yield 'one above the limit' => [['a' => 1_000_000, 'b' => 1], '1000001'];
        yield 'above the integer range' => [['a' => PHP_INT_MAX, 'b' => PHP_INT_MAX], (string) (PHP_INT_MAX * 2)];
    }

    public function acceptsTheLargestSumOfWeights(): void
    {
        $experiment = new Experiment(name: 'checkout', variants: ['a' => 999_999, 'b' => 1], fallbackVariant: 'a');

        Assert::same($experiment->totalWeight, Experiment::MAX_TOTAL_WEIGHT);
    }

    #[DataProvider('unknownFallbackProvider')]
    public function rejectsAnUnknownFallback(string $fallback): void
    {
        Expect::exception(InvalidExperimentException::class)->withMessage(
            sprintf('Fallback variant "%s" does not exist in experiment "checkout"', $fallback),
        );

        new Experiment(name: 'checkout', variants: ['a' => 1], fallbackVariant: $fallback);
    }

    public static function unknownFallbackProvider(): iterable
    {
        yield 'another name' => ['b'];
        yield 'empty' => [''];
    }

    public function acceptsAFallbackWithoutTraffic(): void
    {
        $experiment = new Experiment(name: 'checkout', variants: ['off' => 0, 'a' => 1], fallbackVariant: 'off');

        Assert::same($experiment->fallbackVariant, 'off');
    }

    public function knowsTheWeightOfAVariant(): void
    {
        $experiment = new Experiment(name: 'checkout', variants: ['a' => 7, 'b' => 0], fallbackVariant: 'a');

        Assert::same($experiment->weightOf('a'), 7);
        Assert::same($experiment->weightOf('b'), 0);
        Assert::same($experiment->weightOf('c'), 0);
    }

    /**
     * T10: switching off and on again continues the same allocation.
     */
    public function switchAndFallbackAndNameDoNotChangeTheAllocation(): void
    {
        $id = $this->halves()->allocationId;

        Assert::same($this->halves(enabled: false)->allocationId, $id);
        Assert::same($this->halves(fallback: 'green')->allocationId, $id);
        Assert::same($this->halves(name: 'renamed', salt: 'checkout')->allocationId, $id);
    }

    public function saltWeightsAndTargetingChangeTheAllocation(): void
    {
        $id = static fn(array $variants, ?AttributeRule $targeting = null): string => (new Experiment(
            name: 'checkout',
            variants: $variants,
            fallbackVariant: 'control',
            targeting: $targeting,
        ))->allocationId;

        Assert::count(array_unique([
            $this->halves()->allocationId,
            $this->halves(salt: 'checkout.2')->allocationId,
            $id(['control' => 51, 'green' => 50]),
            $id(['control' => 50, 'blue' => 50]),
            $id(['control' => 50, 'green' => 50], new AttributeRule('country', 'DE')),
        ]), 5);
    }

    /**
     * A rule whose record cannot be hashed is an invalid definition like any
     * other: the same exception, with the name of the experiment.
     */
    #[DataProvider('targetingWithoutACanonicalFormProvider')]
    public function namesTheExperimentWhenTargetingHasNoCanonicalForm(TargetingRule $targeting, string $reason): void
    {
        $thrown = null;

        try {
            new Experiment(name: 'checkout', variants: ['control' => 1], fallbackVariant: 'control', targeting: $targeting);
        } catch (InvalidExperimentException $failure) {
            $thrown = $failure;
        }

        Assert::same($thrown?->getMessage(), 'Invalid targeting in experiment "checkout": ' . $reason);
        Assert::instanceOf($thrown->getPrevious(), InvalidArgumentException::class);
        Assert::same($thrown->getPrevious()->getMessage(), $reason);
    }

    public static function targetingWithoutACanonicalFormProvider(): iterable
    {
        yield 'NaN as the value' => [new AttributeRule('country', NAN), 'NaN and infinity have no canonical form'];
        yield 'infinity as the value' => [new AttributeRule('age', INF), 'NaN and infinity have no canonical form'];
        yield 'broken UTF-8 as the value' => [new AttributeRule('country', "\xFF"), 'Only valid UTF-8 has a canonical form'];
        yield 'broken UTF-8 as the attribute' => [new AttributeRule("\xFF", 'DE'), 'Only valid UTF-8 has a canonical form'];
        yield 'inside another rule' => [new NotRule(new AttributeRule('country', NAN)), 'NaN and infinity have no canonical form'];
        yield 'a rule of the application' => [new PrefixRule('page', "/shop\xFF"), 'Only valid UTF-8 has a canonical form'];
    }

    public function saltFingerprintFollowsTheSalt(): void
    {
        Assert::same($this->halves()->saltFingerprint(), substr(hash('sha256', 'checkout'), 0, 16));
        Assert::notSame($this->halves(salt: 'checkout.2')->saltFingerprint(), $this->halves()->saltFingerprint());
    }

    /**
     * The formula of the contract written the other way round: the variant is
     * the one whose range of buckets holds the subject's bucket.
     *
     * @param non-empty-array<string, int> $weights
     */
    #[Property(runs: 300)]
    public function drawsTheVariantWhoseRangeHoldsTheBucket(array $weights, string $subject): void
    {
        $drawn = (new Experiment(name: 'checkout', variants: $weights, fallbackVariant: 'a'))->draw($subject);
        $before = 0;

        foreach ($weights as $name => $weight) {
            $before += strcmp($name, $drawn) < 0 ? $weight : 0;
        }

        $bucket = \intval(substr(hash('sha256', 'checkout:' . $subject), 0, 15), 16) % array_sum($weights);

        Classify::cover($drawn !== 'a', 'not the first variant', 15.0);
        Assert::true($bucket >= $before && $bucket < $before + $weights[$drawn]);
    }

    /** @return array<string, ArbitraryInterface> */
    public static function drawsTheVariantWhoseRangeHoldsTheBucketGenerators(): array
    {
        return ['weights' => Generators::weights(), 'subject' => Generators::subject()];
    }

    /**
     * With two variants, giving one more weight moves subjects into it only.
     */
    #[Property(runs: 200)]
    public function rolloutIsMonotonic(int $percent, int $step, string $subject): void
    {
        $isOn = static fn(int $weight): bool => (new Experiment(
            name: 'rollout',
            variants: ['off' => 100 - $weight, 'on' => $weight],
            fallbackVariant: 'off',
        ))->draw($subject) === 'on';

        Classify::cover($isOn($percent), 'on already', 20.0);
        Assert::true(!$isOn($percent) || $isOn(min(100, $percent + $step)));
        Assert::true($isOn($percent) || !$isOn(max(0, $percent - $step)));
    }

    /** @return array<string, ArbitraryInterface> */
    public static function rolloutIsMonotonicGenerators(): array
    {
        return [
            'percent' => Gen::intBetween(0, 100),
            'step' => Gen::intBetween(0, 100),
            'subject' => Generators::subject(),
        ];
    }

    private function halves(
        string $name = 'checkout',
        bool $enabled = true,
        ?string $salt = null,
        string $fallback = 'control',
    ): Experiment {
        return new Experiment(
            name: $name,
            variants: ['control' => 50, 'green' => 50],
            fallbackVariant: $fallback,
            enabled: $enabled,
            salt: $salt,
        );
    }
}
