<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tests\Targeting;

use InvalidArgumentException;
use Rasuvaeff\AbTesting\AssignmentContext;
use Rasuvaeff\AbTesting\AssignmentResolver;
use Rasuvaeff\AbTesting\AssignmentSource;
use Rasuvaeff\AbTesting\DecisionReason;
use Rasuvaeff\AbTesting\Experiment;
use Rasuvaeff\AbTesting\ExperimentRegistry;
use Rasuvaeff\AbTesting\InMemoryAssignmentStore;
use Rasuvaeff\AbTesting\StoredAssignment;
use Rasuvaeff\AbTesting\Targeting\ShareRule;
use Rasuvaeff\AbTesting\Tests\Support\Generators;
use Rasuvaeff\AbTesting\Tests\Support\MutableProvider;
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
#[Covers(ShareRule::class)]
final class ShareRuleTest
{
    #[DataProvider('invalidProvider')]
    public function rejects(string $salt, int $from, int $to, string $message): void
    {
        Expect::exception(InvalidArgumentException::class)->withMessage($message);

        new ShareRule($salt, $from, $to);
    }

    public static function invalidProvider(): iterable
    {
        $salt = 'Salt "%s" of a "share" targeting rule must be 1 to 128 characters of A-Z a-z 0-9 . _ -';
        $slots = 'Slots of a "share" targeting rule must be 0 <= from < to <= 10000, got %d and %d';

        yield 'no salt' => ['', 0, 1, sprintf($salt, '')];
        yield 'a colon would end the salt' => ['a:b', 0, 1, sprintf($salt, 'a:b')];
        yield 'a slash is of the prefix' => ['a/b', 0, 1, sprintf($salt, 'a/b')];
        yield 'a line break at the end' => ["a\n", 0, 1, sprintf($salt, "a\n")];
        yield 'too long a salt' => [str_repeat('a', 129), 0, 1, sprintf($salt, str_repeat('a', 129))];
        yield 'below the first slot' => ['a', -1, 1, sprintf($slots, -1, 1)];
        yield 'above the last slot' => ['a', 0, 10_001, sprintf($slots, 0, 10_001)];
        yield 'nobody' => ['a', 5, 5, sprintf($slots, 5, 5)];
        yield 'the wrong way round' => ['a', 6, 5, sprintf($slots, 6, 5)];
    }

    public function takesTheWholeRangeAndDescribesItself(): void
    {
        $rule = new ShareRule(str_repeat('a', 128), 0, 10_000);

        Assert::true($rule->matches(new AssignmentContext(), 'user-1'));
        Assert::same($rule->toArray(), ['type' => 'share', 'salt' => str_repeat('a', 128), 'from' => 0, 'to' => 10_000]);
    }

    public function nobodyHasNoSlot(): void
    {
        Assert::false((new ShareRule('checkout', 0, 10_000))->matches(new AssignmentContext(), null));
    }

    /**
     * Cut anywhere, the two parts share nobody and lose nobody.
     */
    #[Property(runs: 500)]
    public function rangesNextToEachOtherExcludeEachOther(string $subject, int $cut): void
    {
        $first = (new ShareRule('checkout', 0, $cut))->matches(new AssignmentContext(), $subject);
        $second = (new ShareRule('checkout', $cut, ShareRule::SLOTS))->matches(new AssignmentContext(), $subject);

        Classify::cover($first, 'in the first', 20.0);
        Classify::cover($second, 'in the second', 20.0);
        Assert::notSame($first, $second);
    }

    /** @return array<string, ArbitraryInterface> */
    public static function rangesNextToEachOtherExcludeEachOtherGenerators(): array
    {
        return ['subject' => Generators::subject(), 'cut' => Gen::intBetween(1, ShareRule::SLOTS - 1)];
    }

    /**
     * The slot says nothing about the variant, also when both have one salt: otherwise the
     * lower half of the slots would be the first variant.
     */
    public function theVariantsAreEvenInsideAShareOfTheSameSalt(): void
    {
        $experiment = new Experiment(
            name: 'checkout',
            variants: ['a' => 50, 'b' => 50],
            fallbackVariant: 'a',
            targeting: new ShareRule('checkout', 0, 1_000),
        );
        $drawn = ['a' => 0, 'b' => 0];

        for ($number = 0; $number < 40_000; ++$number) {
            if ($experiment->targeting?->matches(new AssignmentContext(), 'user-' . $number) === true) {
                ++$drawn[$experiment->draw('user-' . $number)];
            }
        }

        $taken = $drawn['a'] + $drawn['b'];

        // five standard deviations of 40 000 draws at 10%, and of the half of those
        Assert::true(abs($taken - 4_000) < 300, sprintf('%d of 40000 take part', $taken));
        Assert::true(abs($drawn['a'] - $drawn['b']) < 317, sprintf('%d against %d', $drawn['a'], $drawn['b']));
    }

    /**
     * A stored variant does not let in a subject whose slot is not in the range: after a
     * sign-in they would be in two experiments that exclude each other.
     */
    public function aStoredVariantDoesNotOpenAShare(): void
    {
        $price = $this->experiment('price', 0, 5_000);
        $button = $this->experiment('button', 5_000, 10_000);
        $store = new InMemoryAssignmentStore();
        $resolver = new AssignmentResolver(new ExperimentRegistry(new MutableProvider([$price, $button])), $store);
        $seen = ['price' => 0, 'button' => 0];

        for ($number = 0; $number < 50; ++$number) {
            $subject = 'user-' . $number;

            foreach ([$price, $button] as $experiment) {
                $store->put($experiment->name, $subject, new StoredAssignment(
                    variant: 'b',
                    saltFingerprint: $experiment->saltFingerprint(),
                    allocationId: $experiment->allocationId,
                ));
            }

            $inPrice = $resolver->assign('price', $subject);
            $inButton = $resolver->assign('button', $subject);
            $in = $inPrice->reason === DecisionReason::Assigned ? $inPrice : $inButton;
            $out = $in === $inPrice ? $inButton : $inPrice;
            ++$seen[$in->experiment];

            Assert::same([$in->reason, $in->source, $in->variant], [DecisionReason::Assigned, AssignmentSource::Store, 'b']);
            Assert::same([$out->reason, $out->variant], [DecisionReason::FallbackTargetingMismatch, 'a']);
        }

        Assert::true($seen['price'] > 0 && $seen['button'] > 0);
    }

    private function experiment(string $name, int $from, int $to): Experiment
    {
        return new Experiment(
            name: $name,
            variants: ['a' => 1, 'b' => 1],
            fallbackVariant: 'a',
            targeting: new ShareRule('checkout-page', $from, $to),
        );
    }
}
