<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tests\Targeting;

use InvalidArgumentException;
use Rasuvaeff\AbTesting\AssignmentContext;
use Rasuvaeff\AbTesting\Targeting\RuleParser;
use Rasuvaeff\AbTesting\Targeting\TargetingRule;
use Rasuvaeff\AbTesting\Tests\Support\Generators;
use Rasuvaeff\AbTesting\Tests\Support\PrefixRuleDecoder;
use Rasuvaeff\PropertyTesting\ArbitraryInterface;
use Rasuvaeff\PropertyTesting\Property;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Test;

#[Test]
#[Covers(RuleParser::class)]
final class RuleParserTest
{
    private const array COUNTRY = ['type' => 'attribute', 'attribute' => 'country', 'value' => 'DE'];

    /**
     * Through JSON and back, as a definition stored in a database goes: the
     * same rule decides the same way and describes itself the same.
     */
    #[Property(runs: 300)]
    public function readsWhatARuleWrites(TargetingRule $rule, AssignmentContext $context): void
    {
        $json = json_encode($rule->toArray(), JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
        $read = (new RuleParser())->parse(json_decode($json, associative: true, flags: JSON_THROW_ON_ERROR));

        Assert::same($read->toArray(), $rule->toArray());
        Assert::same($read->matches($context, 'user-1'), $rule->matches($context, 'user-1'));
    }

    /** @return array<string, ArbitraryInterface> */
    public static function readsWhatARuleWritesGenerators(): array
    {
        return ['rule' => Generators::rule(), 'context' => Generators::context()];
    }

    #[DataProvider('invalidProvider')]
    public function rejectsARecord(mixed $record, string $message): void
    {
        Expect::exception(InvalidArgumentException::class)->withMessage($message);

        (new RuleParser())->parse($record);
    }

    public static function invalidProvider(): iterable
    {
        yield 'not an array' => ['attribute', 'A targeting rule must be an array with a "type", got string'];
        yield 'no type' => [['attribute' => 'country'], '"type" of the "targeting" targeting rule must be a non-empty string'];
        yield 'unknown type' => [['type' => 'regex'], 'Unknown targeting rule type "regex"'];
        yield 'attribute without a name' => [
            ['type' => 'attribute', 'value' => 'DE'],
            '"attribute" of the "attribute" targeting rule must be a non-empty string',
        ];
        yield 'attribute with an empty name' => [
            ['type' => 'attribute', 'attribute' => '', 'value' => 'DE'],
            '"attribute" of the "attribute" targeting rule must be a non-empty string',
        ];
        yield 'attribute without a value' => [
            ['type' => 'attribute', 'attribute' => 'country'],
            'A value of the "attribute" targeting rule must be a scalar, got null',
        ];
        yield 'in without a name' => [
            ['type' => 'in', 'values' => ['DE']],
            '"attribute" of the "in" targeting rule must be a non-empty string',
        ];
        yield 'in with one value' => [
            ['type' => 'in', 'attribute' => 'country', 'values' => 'DE'],
            '"values" of the "in" targeting rule must be a non-empty list',
        ];
        yield 'in with nothing' => [
            ['type' => 'in', 'attribute' => 'country', 'values' => []],
            '"values" of the "in" targeting rule must be a non-empty list',
        ];
        yield 'in with a map' => [
            ['type' => 'in', 'attribute' => 'country', 'values' => ['a' => 'DE']],
            '"values" of the "in" targeting rule must be a non-empty list',
        ];
        yield 'in with a nested list' => [
            ['type' => 'in', 'attribute' => 'country', 'values' => [['DE']]],
            'A value of the "in" targeting rule must be a scalar, got array',
        ];
        yield 'environment with a number' => [
            ['type' => 'environment', 'values' => ['production', 1]],
            'Values of an "environment" targeting rule must be strings, got int',
        ];
        yield 'environment without values' => [
            ['type' => 'environment'],
            '"values" of the "environment" targeting rule must be a non-empty list',
        ];
        yield 'not without a rule' => [['type' => 'not'], 'A targeting rule must be an array with a "type", got null'];
        yield 'and without rules' => [['type' => 'and'], '"rules" of the "and" targeting rule must be a non-empty list'];
        yield 'or without rules' => [['type' => 'or', 'rules' => []], '"rules" of the "or" targeting rule must be a non-empty list'];
        yield 'share without a salt' => [
            ['type' => 'share', 'from' => 0, 'to' => 5000],
            '"salt" of the "share" targeting rule must be a non-empty string',
        ];
        yield 'share without a start' => [
            ['type' => 'share', 'salt' => 'checkout', 'to' => 5000],
            '"from" of the "share" targeting rule must be an integer, got null',
        ];
        yield 'share with a float' => [
            ['type' => 'share', 'salt' => 'checkout', 'from' => 0, 'to' => 0.5],
            '"to" of the "share" targeting rule must be an integer, got float',
        ];
        yield 'share with a text' => [
            ['type' => 'share', 'salt' => 'checkout', 'from' => '0', 'to' => 5000],
            '"from" of the "share" targeting rule must be an integer, got string',
        ];
        yield 'mistake inside' => [
            ['type' => 'or', 'rules' => [self::COUNTRY, ['type' => 'nope']]],
            'Unknown targeting rule type "nope"',
        ];
        yield 'a second condition the rule does not read' => [
            [...self::COUNTRY, 'environment' => ['production']],
            'Unknown key "environment" in the "attribute" targeting rule',
        ];
        yield 'a misspelt key, before the missing one' => [
            ['type' => 'attribute', 'atribute' => 'country', 'value' => 'DE'],
            'Unknown key "atribute" in the "attribute" targeting rule',
        ];
        yield 'the first of two unknown keys' => [
            [...self::COUNTRY, 'negate' => true, 'environment' => ['production']],
            'Unknown key "negate" in the "attribute" targeting rule',
        ];
        yield 'an unknown key inside' => [
            ['type' => 'not', 'rule' => [...self::COUNTRY, 'not' => true]],
            'Unknown key "not" in the "attribute" targeting rule',
        ];
        yield 'a member without a name' => [
            ['type' => 'and', 'rules' => [self::COUNTRY], self::COUNTRY],
            'Unknown key "0" in the "and" targeting rule',
        ];
    }

    #[DataProvider('builtInProvider')]
    public function readsARecordWithExactlyTheKeysOfItsType(array $record): void
    {
        Assert::same((new RuleParser())->parse($record)->toArray(), $record);
    }

    /**
     * A key of another rule is a condition the author believes is applied.
     */
    #[DataProvider('foreignKeyProvider')]
    public function rejectsAKeyTheRuleDoesNotRead(array $record, string $type, string $key): void
    {
        Expect::exception(InvalidArgumentException::class)
            ->withMessage(sprintf('Unknown key "%s" in the "%s" targeting rule', $key, $type));

        (new RuleParser())->parse([...$record, $key => ['production']]);
    }

    public static function builtInProvider(): iterable
    {
        yield 'attribute' => [self::COUNTRY];
        yield 'in' => [['type' => 'in', 'attribute' => 'country', 'values' => ['AT', 'DE']]];
        yield 'not' => [['type' => 'not', 'rule' => self::COUNTRY]];
        yield 'and' => [['type' => 'and', 'rules' => [self::COUNTRY]]];
        yield 'or' => [['type' => 'or', 'rules' => [self::COUNTRY]]];
        yield 'environment' => [['type' => 'environment', 'values' => ['production']]];
        yield 'share' => [['type' => 'share', 'salt' => 'checkout', 'from' => 0, 'to' => 5000]];
    }

    public static function foreignKeyProvider(): iterable
    {
        foreach (self::builtInProvider() as $type => [$record]) {
            foreach (['attribute', 'value', 'values', 'rule', 'rules', 'environment', 'prefix'] as $key) {
                if (!isset($record[$key])) {
                    yield $type . ' with "' . $key . '"' => [$record, $type, $key];
                }
            }
        }
    }

    public function leavesTheKeysOfACustomRuleToItsDecoder(): void
    {
        $rule = (new RuleParser(new PrefixRuleDecoder()))->parse(
            ['type' => 'prefix', 'attribute' => 'page', 'prefix' => '/shop', 'values' => ['unread'], 'anything' => true],
        );

        Assert::true($rule->matches(new AssignmentContext(attributes: ['page' => '/shop/7']), 'user-1'));
    }

    public function usesDecodersForOtherTypes(): void
    {
        $rule = (new RuleParser(new PrefixRuleDecoder()))->parse([
            'type' => 'and',
            'rules' => [['type' => 'prefix', 'attribute' => 'page', 'prefix' => '/shop', 'unless' => self::COUNTRY]],
        ]);

        Assert::true($rule->matches(new AssignmentContext(attributes: ['page' => '/shop/7', 'country' => 'AT']), 'user-1'));
        Assert::false($rule->matches(new AssignmentContext(attributes: ['page' => '/shop/7', 'country' => 'DE']), 'user-1'));
        Assert::false($rule->matches(new AssignmentContext(attributes: ['page' => '/blog']), 'user-1'));
    }

    #[DataProvider('takenTypeProvider')]
    public function rejectsADecoderForATypeThatIsTaken(string $type, PrefixRuleDecoder ...$decoders): void
    {
        Expect::exception(InvalidArgumentException::class)
            ->withMessage(sprintf('Targeting rule type "%s" is already taken', $type));

        new RuleParser(...$decoders);
    }

    public static function takenTypeProvider(): iterable
    {
        foreach (['attribute', 'in', 'not', 'and', 'or', 'environment'] as $type) {
            yield $type => [$type, new PrefixRuleDecoder($type)];
        }

        yield 'two of one type' => ['prefix', new PrefixRuleDecoder(), new PrefixRuleDecoder()];
    }

    public function acceptsThirtyTwoLevels(): void
    {
        Assert::same((new RuleParser())->parse($this->nested(31))->toArray(), $this->nested(31));
    }

    public function rejectsDeeperNesting(): void
    {
        Expect::exception(InvalidArgumentException::class)->withMessage('Targeting rules are nested deeper than 32');

        (new RuleParser())->parse($this->nested(32));
    }

    public function countsTheLevelsInsideACustomRule(): void
    {
        Expect::exception(InvalidArgumentException::class)->withMessage('Targeting rules are nested deeper than 32');

        (new RuleParser(new PrefixRuleDecoder()))->parse(
            ['type' => 'prefix', 'attribute' => 'page', 'prefix' => '/', 'unless' => $this->nested(31)],
        );
    }

    private function nested(int $levels): array
    {
        $record = self::COUNTRY;

        for ($level = 0; $level < $levels; ++$level) {
            $record = ['type' => 'not', 'rule' => $record];
        }

        return $record;
    }
}
