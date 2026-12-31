<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tests;

use Rasuvaeff\AbTesting\AssignmentContext;
use Rasuvaeff\AbTesting\ConfigExperimentProvider;
use Rasuvaeff\AbTesting\Exception\InvalidExperimentException;
use Rasuvaeff\AbTesting\Targeting\InRule;
use Rasuvaeff\AbTesting\Targeting\RuleParser;
use Rasuvaeff\AbTesting\Tests\Support\PrefixRuleDecoder;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Test;

#[Test]
#[Covers(ConfigExperimentProvider::class)]
final class ConfigExperimentProviderTest
{
    public function buildsExperiments(): void
    {
        $experiments = (new ConfigExperimentProvider([
            'checkout' => ['variants' => ['control' => 1, 'green' => 3], 'fallbackVariant' => 'control'],
            'pricing' => [
                'variants' => ['old' => 1, 'new' => 1],
                'fallbackVariant' => 'old',
                'enabled' => false,
                'salt' => 'pricing.2',
                'targeting' => ['type' => 'in', 'attribute' => 'country', 'values' => ['DE', 'AT']],
            ],
        ]))->getExperiments();

        Assert::count($experiments, 2);
        Assert::same($experiments[0]->name, 'checkout');
        Assert::same($experiments[0]->variants, ['control' => 1, 'green' => 3]);
        Assert::true($experiments[0]->enabled);
        Assert::same($experiments[0]->salt, 'checkout');
        Assert::null($experiments[0]->targeting);

        Assert::same($experiments[1]->name, 'pricing');
        Assert::same($experiments[1]->fallbackVariant, 'old');
        Assert::false($experiments[1]->enabled);
        Assert::same($experiments[1]->salt, 'pricing.2');
        Assert::instanceOf($experiments[1]->targeting, InRule::class);
    }

    public function treatsNullAsNotSet(): void
    {
        $experiment = (new ConfigExperimentProvider([
            'checkout' => ['variants' => ['a' => 1], 'fallbackVariant' => 'a', 'enabled' => null, 'salt' => null, 'targeting' => null],
        ]))->getExperiments()[0];

        Assert::true($experiment->enabled);
        Assert::same($experiment->salt, 'checkout');
        Assert::null($experiment->targeting);
    }

    public function usesCustomRules(): void
    {
        $experiment = (new ConfigExperimentProvider(
            experiments: [
                'checkout' => [
                    'variants' => ['a' => 1],
                    'fallbackVariant' => 'a',
                    'targeting' => ['type' => 'prefix', 'attribute' => 'page', 'prefix' => '/shop'],
                ],
            ],
            rules: new RuleParser(new PrefixRuleDecoder()),
        ))->getExperiments()[0];

        Assert::same($experiment->targeting?->matches(new AssignmentContext(attributes: ['page' => '/shop/7']), 'user-1'), expected: true);
    }

    #[DataProvider('invalidDefinitionProvider')]
    public function rejectsADefinition(mixed $definition, string $message): void
    {
        Expect::exception(InvalidExperimentException::class)->withMessage($message);

        (new ConfigExperimentProvider(['checkout' => $definition]))->getExperiments();
    }

    public static function invalidDefinitionProvider(): iterable
    {
        $valid = ['variants' => ['a' => 1], 'fallbackVariant' => 'a'];

        yield 'not an array' => ['on', '"definition" of experiment "checkout" must be an array, got string'];
        yield 'misspelt key' => [[...$valid, 'targetting' => []], 'Unknown key "targetting" in experiment "checkout"'];
        yield 'no variants' => [['fallbackVariant' => 'a'], '"variants" of experiment "checkout" must be an array, got null'];
        yield 'no fallback' => [['variants' => ['a' => 1]], '"fallbackVariant" of experiment "checkout" must be a string, got null'];
        yield 'switch as a string' => [[...$valid, 'enabled' => 'false'], '"enabled" of experiment "checkout" must be a boolean, got string'];
        yield 'salt as a number' => [[...$valid, 'salt' => 1], '"salt" of experiment "checkout" must be a string, got int'];
        yield 'targeting' => [
            [...$valid, 'targeting' => ['type' => 'nope']],
            'Invalid targeting in experiment "checkout": Unknown targeting rule type "nope"',
        ];
        yield 'targeting as false' => [
            [...$valid, 'targeting' => false],
            'Invalid targeting in experiment "checkout": A targeting rule must be an array with a "type", got bool',
        ];
        yield 'targeting with a key the rule does not read' => [
            [...$valid, 'targeting' => ['type' => 'attribute', 'attribute' => 'country', 'value' => 'DE', 'environment' => ['production']]],
            'Invalid targeting in experiment "checkout": Unknown key "environment" in the "attribute" targeting rule',
        ];
        yield 'attribute value without a canonical form' => [
            [...$valid, 'targeting' => ['type' => 'attribute', 'attribute' => 'country', 'value' => NAN]],
            'Invalid targeting in experiment "checkout": NaN and infinity have no canonical form',
        ];
        yield 'attribute value in broken UTF-8' => [
            [...$valid, 'targeting' => ['type' => 'attribute', 'attribute' => 'country', 'value' => "\xFF"]],
            'Invalid targeting in experiment "checkout": Only valid UTF-8 has a canonical form',
        ];
        yield 'one of the values without a canonical form' => [
            [...$valid, 'targeting' => ['type' => 'in', 'attribute' => 'country', 'values' => [NAN]]],
            'Invalid targeting in experiment "checkout": NaN and infinity have no canonical form',
        ];
        yield 'attribute name in broken UTF-8' => [
            [...$valid, 'targeting' => ['type' => 'in', 'attribute' => "\xFF", 'values' => ['DE']]],
            'Invalid targeting in experiment "checkout": Only valid UTF-8 has a canonical form',
        ];
    }

    public function rejectsAListOfExperiments(): void
    {
        Expect::exception(InvalidExperimentException::class);

        (new ConfigExperimentProvider([['variants' => ['a' => 1], 'fallbackVariant' => 'a']]))->getExperiments();
    }
}
