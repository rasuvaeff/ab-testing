<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tests\Support;

use Rasuvaeff\AbTesting\AssignmentContext;
use Rasuvaeff\AbTesting\Targeting\AndRule;
use Rasuvaeff\AbTesting\Targeting\AttributeRule;
use Rasuvaeff\AbTesting\Targeting\EnvironmentRule;
use Rasuvaeff\AbTesting\Targeting\InRule;
use Rasuvaeff\AbTesting\Targeting\NotRule;
use Rasuvaeff\AbTesting\Targeting\OrRule;
use Rasuvaeff\AbTesting\Targeting\ShareRule;
use Rasuvaeff\AbTesting\Targeting\TargetingRule;
use Rasuvaeff\PropertyTesting\ArbitraryInterface;
use Rasuvaeff\PropertyTesting\Gen;

/**
 * Small domains on purpose: a rule and a context drawn from the whole of
 * `mixed` would almost never meet, and every law would hold for free.
 */
final class Generators
{
    public static function value(): ArbitraryInterface
    {
        return Gen::elements(['DE', 'AT', '1', 1, 1.0, true, false, 0, 0.0, -2.5, '']);
    }

    public static function attribute(): ArbitraryInterface
    {
        return Gen::elements(['country', 'device', 'age']);
    }

    public static function context(): ArbitraryInterface
    {
        return Gen::map(
            Gen::tuple(
                Gen::elements([null, 'production', 'staging']),
                Gen::dictOf(self::attribute(), self::value(), maxSize: 3),
            ),
            static fn(array $drawn): AssignmentContext => new AssignmentContext(environment: $drawn[0], attributes: $drawn[1]),
        );
    }

    public static function rule(): ArbitraryInterface
    {
        return Gen::recursive(
            leaf: Gen::anyOf(
                Gen::map(
                    Gen::tuple(self::attribute(), self::value()),
                    static fn(array $drawn): TargetingRule => new AttributeRule($drawn[0], $drawn[1]),
                ),
                Gen::map(
                    Gen::tuple(self::attribute(), Gen::nonEmptyArrayOf(self::value(), maxSize: 4)),
                    static fn(array $drawn): TargetingRule => new InRule($drawn[0], $drawn[1]),
                ),
                Gen::map(
                    Gen::nonEmptyArrayOf(Gen::elements(['production', 'staging', 'dev']), maxSize: 3),
                    static fn(array $drawn): TargetingRule => new EnvironmentRule($drawn),
                ),
                Gen::map(
                    Gen::tuple(Gen::elements(['checkout', 'pricing']), Gen::intBetween(0, 9_999), Gen::intBetween(1, 10_000)),
                    static fn(array $drawn): TargetingRule => new ShareRule($drawn[0], $drawn[1], min(10_000, $drawn[1] + $drawn[2])),
                ),
            ),
            wrap: static fn(ArbitraryInterface $inner): ArbitraryInterface => Gen::anyOf(
                Gen::map($inner, static fn(TargetingRule $rule): TargetingRule => new NotRule($rule)),
                Gen::map(
                    Gen::nonEmptyArrayOf($inner, maxSize: 3),
                    static fn(array $rules): TargetingRule => new AndRule($rules),
                ),
                Gen::map(
                    Gen::nonEmptyArrayOf($inner, maxSize: 3),
                    static fn(array $rules): TargetingRule => new OrRule($rules),
                ),
            ),
        );
    }

    /**
     * Two to four variants with a sum above zero; some may have no traffic.
     */
    public static function weights(): ArbitraryInterface
    {
        return Gen::map(
            Gen::tuple(
                Gen::intBetween(1, 1000),
                Gen::arrayOf(Gen::intBetween(0, 1000), minSize: 1, maxSize: 3),
            ),
            static function (array $drawn): array {
                $weights = ['a' => $drawn[0]];

                foreach ($drawn[1] as $index => $weight) {
                    $weights['v' . $index] = $weight;
                }

                return $weights;
            },
        );
    }

    public static function subject(): ArbitraryInterface
    {
        return Gen::anyOf(Gen::uuid(), Gen::stringFrom('abc:09-._/я ', minLength: 1, maxLength: 40));
    }
}
