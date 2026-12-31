<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tests\Targeting;

use InvalidArgumentException;
use Rasuvaeff\AbTesting\AssignmentContext;
use Rasuvaeff\AbTesting\Targeting\AndRule;
use Rasuvaeff\AbTesting\Targeting\AttributeRule;
use Rasuvaeff\AbTesting\Targeting\EnvironmentRule;
use Rasuvaeff\AbTesting\Targeting\InRule;
use Rasuvaeff\AbTesting\Targeting\NotRule;
use Rasuvaeff\AbTesting\Targeting\OrRule;
use Rasuvaeff\AbTesting\Targeting\ShareRule;
use Rasuvaeff\AbTesting\Targeting\TargetingRule;
use Rasuvaeff\AbTesting\Tests\Support\Generators;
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
#[Covers(AttributeRule::class)]
#[Covers(InRule::class)]
#[Covers(NotRule::class)]
#[Covers(AndRule::class)]
#[Covers(OrRule::class)]
#[Covers(EnvironmentRule::class)]
final class TargetingRulesTest
{
    #[DataProvider('decisionProvider')]
    public function decides(TargetingRule $rule, bool $expected): void
    {
        $context = new AssignmentContext(
            environment: 'production',
            attributes: ['country' => 'DE', 'age' => 1, 'returning' => false],
        );

        Assert::same($rule->matches($context, 'user-1'), $expected);
    }

    public static function decisionProvider(): iterable
    {
        $yes = new AttributeRule('country', 'DE');
        $no = new AttributeRule('country', 'AT');

        yield 'equal' => [$yes, true];
        yield 'not equal' => [$no, false];
        yield 'integer against its string' => [new AttributeRule('age', '1'), false];
        yield 'integer against its float' => [new AttributeRule('age', 1.0), false];
        yield 'integer against true' => [new AttributeRule('age', value: true), false];
        yield 'false is a value' => [new AttributeRule('returning', value: false), true];
        yield 'unknown attribute' => [new AttributeRule('device', ''), false];
        yield 'in the list' => [new InRule('country', ['AT', 'DE']), true];
        yield 'not in the list' => [new InRule('country', ['AT', 'CH']), false];
        yield 'in the list by type as well' => [new InRule('age', ['1', 1.0, true]), false];
        yield 'unknown attribute in no list' => [new InRule('device', ['', false, 0]), false];
        yield 'environment' => [new EnvironmentRule(['staging', 'production']), true];
        yield 'another environment' => [new EnvironmentRule(['staging']), false];
        yield 'not' => [new NotRule($no), true];
        yield 'not, matching' => [new NotRule($yes), false];
        yield 'all' => [new AndRule([$yes, new AttributeRule('age', 1)]), true];
        yield 'all but the last' => [new AndRule([$yes, new AttributeRule('age', 2)]), false];
        yield 'all but the first' => [new AndRule([$no, new AttributeRule('age', 1)]), false];
        yield 'share, passed on by and' => [new AndRule([$yes, new ShareRule('checkout', 0, 10_000)]), true];
        yield 'share, passed on by or' => [new OrRule([$no, new ShareRule('checkout', 0, 10_000)]), true];
        yield 'share, passed on by not' => [new NotRule(new ShareRule('checkout', 0, 10_000)), false];
        yield 'any' => [new OrRule([$no, $yes]), true];
        yield 'none' => [new OrRule([$no, new AttributeRule('age', 2)]), false];
    }

    public function noEnvironmentIsInNoList(): void
    {
        Assert::false((new EnvironmentRule(['', 'production']))->matches(new AssignmentContext(), 'user-1'));
    }

    #[DataProvider('recordProvider')]
    public function describesItself(TargetingRule $rule, array $record): void
    {
        Assert::same($rule->toArray(), $record);
    }

    public static function recordProvider(): iterable
    {
        $country = ['type' => 'attribute', 'attribute' => 'country', 'value' => 'DE'];
        $age = ['type' => 'attribute', 'attribute' => 'age', 'value' => 1.0];

        yield 'attribute' => [new AttributeRule('country', 'DE'), $country];
        yield 'in, ordered and without duplicates' => [
            new InRule('country', ['x' => 'DE', 'y' => 'AT', 'z' => 'DE']),
            ['type' => 'in', 'attribute' => 'country', 'values' => ['AT', 'DE']],
        ];
        yield 'in keeps values equal only loosely' => [
            new InRule('age', [true, 1, '1', 1.0]),
            ['type' => 'in', 'attribute' => 'age', 'values' => ['1', 1, true, 1.0]],
        ];
        yield 'environment' => [
            new EnvironmentRule(['staging', 'production', 'staging']),
            ['type' => 'environment', 'values' => ['production', 'staging']],
        ];
        yield 'not' => [new NotRule(new AttributeRule('country', 'DE')), ['type' => 'not', 'rule' => $country]];
        yield 'and' => [
            new AndRule([new AttributeRule('country', 'DE'), new AttributeRule('age', 1.0), new AttributeRule('country', 'DE')]),
            ['type' => 'and', 'rules' => [$age, $country]],
        ];
        yield 'or' => [
            new OrRule(['b' => new AttributeRule('country', 'DE'), 'a' => new AttributeRule('age', 1.0)]),
            ['type' => 'or', 'rules' => [$age, $country]],
        ];
    }

    #[DataProvider('emptyProvider')]
    public function rejectsAnEmptyList(\Closure $create, string $message): void
    {
        Expect::exception(InvalidArgumentException::class)->withMessage($message);

        $create();
    }

    public static function emptyProvider(): iterable
    {
        yield 'in' => [static fn(): TargetingRule => new InRule('country', []), 'Values of an "in" targeting rule must not be empty'];
        yield 'environment' => [
            static fn(): TargetingRule => new EnvironmentRule([]),
            'Values of an "environment" targeting rule must not be empty',
        ];
        yield 'and' => [static fn(): TargetingRule => new AndRule([]), 'Rules of an "and" targeting rule must not be empty'];
        yield 'or' => [static fn(): TargetingRule => new OrRule([]), 'Rules of an "or" targeting rule must not be empty'];
    }

    #[Property(runs: 200)]
    public function doubleNegationChangesNothing(TargetingRule $rule, AssignmentContext $context, ?string $subjectId): void
    {
        Classify::cover($rule->matches($context, $subjectId), 'matches', 10.0);
        Assert::same((new NotRule(new NotRule($rule)))->matches($context, $subjectId), $rule->matches($context, $subjectId));
    }

    /** @return array<string, ArbitraryInterface> */
    public static function doubleNegationChangesNothingGenerators(): array
    {
        return ['rule' => Generators::rule(), 'context' => Generators::context(), 'subjectId' => Gen::nullable(Generators::subject())];
    }

    /**
     * @param non-empty-list<TargetingRule> $rules
     */
    #[Property(runs: 300)]
    public function deMorganHolds(array $rules, AssignmentContext $context, ?string $subjectId): void
    {
        $negated = array_map(static fn(TargetingRule $rule): TargetingRule => new NotRule($rule), $rules);

        Classify::cover((new AndRule($rules))->matches($context, $subjectId), 'all match', 5.0);
        Classify::cover(!(new OrRule($rules))->matches($context, $subjectId), 'none matches', 5.0);

        Assert::same((new NotRule(new AndRule($rules)))->matches($context, $subjectId), (new OrRule($negated))->matches($context, $subjectId));
        Assert::same((new NotRule(new OrRule($rules)))->matches($context, $subjectId), (new AndRule($negated))->matches($context, $subjectId));
    }

    /** @return array<string, ArbitraryInterface> */
    public static function deMorganHoldsGenerators(): array
    {
        return ['rules' => Gen::nonEmptyArrayOf(Generators::rule(), maxSize: 3), 'context' => Generators::context(), 'subjectId' => Gen::nullable(Generators::subject())];
    }

    /**
     * @param non-empty-list<scalar> $values
     */
    #[Property(runs: 300)]
    public function inIsAnyOfTheEqualities(string $attribute, array $values, AssignmentContext $context, ?string $subjectId): void
    {
        $equalities = array_map(
            static fn(string|int|float|bool $value): TargetingRule => new AttributeRule($attribute, $value),
            $values,
        );
        $expected = (new OrRule($equalities))->matches($context, $subjectId);

        Classify::cover($expected, 'in the list', 5.0);
        Assert::same((new InRule($attribute, $values))->matches($context, $subjectId), $expected);
        Assert::same(
            (new InRule($attribute, [$values[0]]))->matches($context, $subjectId),
            (new AttributeRule($attribute, $values[0]))->matches($context, $subjectId),
        );
    }

    /** @return array<string, ArbitraryInterface> */
    public static function inIsAnyOfTheEqualitiesGenerators(): array
    {
        return [
            'attribute' => Generators::attribute(),
            'values' => Gen::nonEmptyArrayOf(Generators::value(), maxSize: 6),
            'context' => Generators::context(),
            'subjectId' => Gen::nullable(Generators::subject()),
        ];
    }
}
