<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tests;

use InvalidArgumentException;
use Rasuvaeff\AbTesting\AssignmentContext;
use Rasuvaeff\AbTesting\AssignmentResolver;
use Rasuvaeff\AbTesting\AssignmentSource;
use Rasuvaeff\AbTesting\AssignmentStore;
use Rasuvaeff\AbTesting\DecisionReason;
use Rasuvaeff\AbTesting\Exception\UnknownExperimentException;
use Rasuvaeff\AbTesting\Exception\UnknownVariantException;
use Rasuvaeff\AbTesting\Experiment;
use Rasuvaeff\AbTesting\ExperimentRegistry;
use Rasuvaeff\AbTesting\InMemoryAssignmentStore;
use Rasuvaeff\AbTesting\StoredAssignment;
use Rasuvaeff\AbTesting\Targeting\AttributeRule;
use Rasuvaeff\AbTesting\Targeting\NotRule;
use Rasuvaeff\AbTesting\Targeting\TargetingRule;
use Rasuvaeff\AbTesting\Tests\Support\Generators;
use Rasuvaeff\AbTesting\Tests\Support\MutableProvider;
use Rasuvaeff\PropertyTesting\ArbitraryInterface;
use Rasuvaeff\PropertyTesting\Classify;
use Rasuvaeff\PropertyTesting\Property;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Test;

#[Test]
#[Covers(AssignmentResolver::class)]
final class AssignmentResolverTest
{
    public function assignsTheDrawnVariant(): void
    {
        $experiment = $this->experiment();
        $context = new AssignmentContext(environment: 'production');
        $assignment = $this->resolver($experiment)->assign('checkout', 'user-1', $context);

        Assert::same($assignment->experiment, 'checkout');
        Assert::same($assignment->variant, $experiment->draw('user-1'));
        Assert::same($assignment->subjectId, 'user-1');
        Assert::same($assignment->reason, DecisionReason::Assigned);
        Assert::same($assignment->source, AssignmentSource::Computed);
        Assert::same($assignment->allocationId, $experiment->allocationId);
        Assert::same($assignment->context, $context);
    }

    public function reportsTheWeightsOfTheDecision(): void
    {
        $assignment = $this->resolver($this->experiment(['a' => 0, 'b' => 7]))->assign('checkout', 'user-1');

        Assert::same($assignment->variant, 'b');
        Assert::same($assignment->variantWeight, 7);
        Assert::same($assignment->totalWeight, 7);
        Assert::null($assignment->context);
    }

    public function throwsOnAnUnknownExperiment(): void
    {
        Expect::exception(UnknownExperimentException::class);

        $this->resolver($this->experiment())->assign('gone', 'user-1');
    }

    #[DataProvider('invalidSubjectProvider')]
    public function rejectsASubject(string $subject, string $message): void
    {
        Expect::exception(InvalidArgumentException::class)->withMessage($message);

        $this->resolver($this->experiment())->assign('checkout', $subject);
    }

    public static function invalidSubjectProvider(): iterable
    {
        yield 'empty' => ['', 'Subject id must not be empty'];
        yield 'too long' => [str_repeat('x', 191), 'Subject id must be at most 190 bytes, got 191'];
        yield 'broken UTF-8' => ["\xC3", 'Subject id must be valid UTF-8'];
        yield 'U+0000' => ["user\x00-1", 'Subject id must not contain U+0000'];
    }

    /**
     * The limits come before the switch: an id no store could keep is an
     * error in every state of the experiment.
     */
    #[DataProvider('invalidSubjectProvider')]
    public function rejectsASubjectOfASwitchedOffExperimentToo(string $subject, string $message): void
    {
        Expect::exception(InvalidArgumentException::class)->withMessage($message);

        $this->resolver($this->experiment(enabled: false))->assign('checkout', $subject);
    }

    /**
     * T1: 50/50 became 90/10, and everyone who was in stays where they were.
     */
    public function keepsSubjectsInPlaceWhenTheWeightsChange(): void
    {
        $store = new InMemoryAssignmentStore();
        $before = $this->resolver($this->experiment(['a' => 50, 'b' => 50]), $store);
        $after = $this->resolver($this->experiment(['a' => 90, 'b' => 10]), $store);
        $unpinned = $this->resolver($this->experiment(['a' => 90, 'b' => 10]));
        $moved = 0;

        for ($n = 0; $n < 1000; ++$n) {
            $variant = $before->assign('checkout', 'user-' . $n)->variant;
            $kept = $after->assign('checkout', 'user-' . $n);

            Assert::same($kept->variant, $variant);
            Assert::same($kept->source, AssignmentSource::CarriedOver);
            $moved += $unpinned->assign('checkout', 'user-' . $n)->variant === $variant ? 0 : 1;
        }

        // the store is what keeps them: without it the same change moves hundreds
        Assert::true($moved > 300);
    }

    /**
     * T1 for any change of the weights.
     */
    #[Property(runs: 300)]
    public function pinnedVariantSurvivesAnyWeightsWhileItHasTraffic(array $before, array $after, string $subject): void
    {
        $store = new InMemoryAssignmentStore();
        $first = $this->resolver($this->experiment($before), $store)->assign('checkout', $subject);
        $changed = $this->experiment($after);
        $second = $this->resolver($changed, $store)->assign('checkout', $subject);
        $third = $this->resolver($changed, $store)->assign('checkout', $subject);

        $served = ($after[$first->variant] ?? 0) > 0;
        Classify::cover($served, 'still served', 20.0);
        Classify::cover(!$served, 'lost its traffic', 3.0);

        Assert::same($second->variant, $served ? $first->variant : $changed->draw($subject));
        Assert::same($third->variant, $second->variant);
    }

    /** @return array<string, ArbitraryInterface> */
    public static function pinnedVariantSurvivesAnyWeightsWhileItHasTrafficGenerators(): array
    {
        return ['before' => Generators::weights(), 'after' => Generators::weights(), 'subject' => Generators::subject()];
    }

    public function tellsASubjectOfThisAllocationFromOneCarriedOver(): void
    {
        $store = new InMemoryAssignmentStore();
        $even = $this->resolver($this->experiment(['a' => 50, 'b' => 50]), $store);
        $skewed = $this->resolver($this->experiment(['a' => 90, 'b' => 10]), $store);

        Assert::same($even->assign('checkout', 'user-1')->source, AssignmentSource::Computed);
        Assert::same($even->assign('checkout', 'user-1')->source, AssignmentSource::Store);
        Assert::same($skewed->assign('checkout', 'user-1')->source, AssignmentSource::CarriedOver);
        // kept as it was drawn, not adopted by the allocation that only read it
        Assert::same($skewed->assign('checkout', 'user-1')->source, AssignmentSource::CarriedOver);
        Assert::same($even->assign('checkout', 'user-1')->source, AssignmentSource::Store);
    }

    public function storesTheDrawForTheSubject(): void
    {
        $store = new InMemoryAssignmentStore();
        $experiment = $this->experiment();
        $variant = $this->resolver($experiment, $store)->assign('checkout', 'user-1')->variant;

        $stored = $store->get('checkout', 'user-1');

        Assert::same($stored?->variant, $variant);
        Assert::same($stored->saltFingerprint, $experiment->saltFingerprint());
        Assert::same($stored->allocationId, $experiment->allocationId);
        Assert::null($store->get('checkout', 'user-2'));
    }

    #[DataProvider('staleProvider')]
    public function drawsAgainWhenTheStoredVariantNoLongerApplies(StoredAssignment $stored): void
    {
        $experiment = $this->experiment(['a' => 1, 'b' => 0]);
        $store = new InMemoryAssignmentStore();
        $store->put('checkout', 'user-1', $stored);
        $assignment = $this->resolver($experiment, $store)->assign('checkout', 'user-1');

        Assert::same($assignment->variant, 'a');
        Assert::same($assignment->source, AssignmentSource::Computed);
        Assert::same($store->get('checkout', 'user-1')?->variant, 'a');
        Assert::same($store->get('checkout', 'user-1')->saltFingerprint, $experiment->saltFingerprint());
    }

    public static function staleProvider(): iterable
    {
        $salt = substr(hash('sha256', 'checkout'), 0, 16);

        yield 'variant without traffic' => [new StoredAssignment('b', $salt, 'x')];
        yield 'variant removed' => [new StoredAssignment('c', $salt, 'x')];
        yield 'empty variant' => [new StoredAssignment('', $salt, 'x')];
        yield 'another salt' => [new StoredAssignment('a', 'another', 'x')];
    }

    /**
     * T6.
     */
    #[DataProvider('forcedVariantProvider')]
    public function aSwitchedOffExperimentAlwaysAnswersWithTheFallback(?string $forced): void
    {
        $experiment = $this->experiment(['a' => 1, 'b' => 9], enabled: false);
        $assignment = $this->resolver($experiment, $this->untouchableStore())
            ->assign('checkout', 'user-1', forcedVariant: $forced);

        Assert::same($assignment->variant, 'a');
        Assert::same($assignment->reason, DecisionReason::FallbackDisabled);
        Assert::same($assignment->source, AssignmentSource::Computed);
        Assert::same($assignment->variantWeight, 1);
    }

    public static function forcedVariantProvider(): iterable
    {
        yield 'nothing forced' => [null];
        yield 'forced' => ['b'];
        yield 'forced to one that does not exist' => ['gone'];
    }

    public function forcedVariantSkipsTargetingAndTheStore(): void
    {
        $experiment = $this->experiment(['a' => 1, 'b' => 0], targeting: new AttributeRule('country', 'DE'));
        $assignment = $this->resolver($experiment, $this->untouchableStore())
            ->assign('checkout', 'user-1', forcedVariant: 'b');

        Assert::same($assignment->variant, 'b');
        Assert::same($assignment->reason, DecisionReason::Forced);
        Assert::same($assignment->source, AssignmentSource::Computed);
        Assert::same($assignment->variantWeight, 0);
    }

    #[DataProvider('unknownVariantProvider')]
    public function rejectsAnUnknownForcedVariant(string $variant): void
    {
        Expect::exception(UnknownVariantException::class)
            ->withMessage(sprintf('Unknown variant "%s" in experiment "checkout"', $variant));

        $this->resolver($this->experiment())->assign('checkout', 'user-1', forcedVariant: $variant);
    }

    public static function unknownVariantProvider(): iterable
    {
        yield 'another name' => ['gone'];
        yield 'empty' => [''];
    }

    public function givesTheFallbackToThoseTargetingExcludes(): void
    {
        $experiment = $this->experiment(['a' => 0, 'b' => 1], targeting: new AttributeRule('country', 'DE'));
        $context = new AssignmentContext(attributes: ['country' => 'AT']);
        $assignment = $this->resolver($experiment, $this->untouchableStore())->assign('checkout', 'user-1', $context);

        Assert::same($assignment->variant, 'a');
        Assert::same($assignment->reason, DecisionReason::FallbackTargetingMismatch);
        Assert::same($assignment->context, $context);
    }

    public function assignsThoseTargetingIncludes(): void
    {
        $experiment = $this->experiment(['a' => 0, 'b' => 1], targeting: new AttributeRule('country', 'DE'));
        $assignment = $this->resolver($experiment)
            ->assign('checkout', 'user-1', new AssignmentContext(attributes: ['country' => 'DE']));

        Assert::same($assignment->variant, 'b');
        Assert::same($assignment->reason, DecisionReason::Assigned);
    }

    public function targetingWithoutAContextSeesAnEmptyOne(): void
    {
        $rule = new AttributeRule('country', 'DE');

        Assert::true($this->resolver($this->experiment(targeting: $rule))->assign('checkout', 'user-1')->isFallback());
        Assert::false($this->resolver($this->experiment(targeting: new NotRule($rule)))->assign('checkout', 'user-1')->isFallback());
    }

    public function givesTheFallbackWhenThereIsNobodyToRemember(): void
    {
        $assignment = $this->resolver($this->experiment(['a' => 0, 'b' => 1]), $this->untouchableStore())
            ->assign('checkout', subjectId: null);

        Assert::same($assignment->variant, 'a');
        Assert::same($assignment->reason, DecisionReason::FallbackNoSubject);
        Assert::null($assignment->subjectId);
    }

    public function namesTheReasonThatComesFirstWithoutASubjectToo(): void
    {
        $off = $this->experiment(enabled: false);
        $closed = $this->experiment(targeting: new AttributeRule('country', 'DE'));

        Assert::same($this->resolver($off)->assign('checkout', subjectId: null)->reason, DecisionReason::FallbackDisabled);
        Assert::same($this->resolver($closed)->assign('checkout', subjectId: null)->reason, DecisionReason::FallbackTargetingMismatch);
        Assert::same($this->resolver($closed)->assign('checkout', subjectId: null, forcedVariant: 'b')->variant, 'b');
    }

    private function experiment(
        array $variants = ['a' => 50, 'b' => 50],
        bool $enabled = true,
        ?TargetingRule $targeting = null,
    ): Experiment {
        return new Experiment(
            name: 'checkout',
            variants: $variants,
            fallbackVariant: 'a',
            enabled: $enabled,
            targeting: $targeting,
        );
    }

    private function resolver(Experiment $experiment, ?AssignmentStore $store = null): AssignmentResolver
    {
        return new AssignmentResolver(new ExperimentRegistry(new MutableProvider([$experiment])), $store);
    }

    private function untouchableStore(): AssignmentStore
    {
        return new class implements AssignmentStore {
            #[\Override]
            public function get(string $experiment, string $subjectId): ?StoredAssignment
            {
                throw new \LogicException('The store must not be read');
            }

            #[\Override]
            public function put(string $experiment, string $subjectId, StoredAssignment $assignment): void
            {
                throw new \LogicException('The store must not be written');
            }
        };
    }
}
