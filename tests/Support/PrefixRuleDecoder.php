<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tests\Support;

use Closure;
use Rasuvaeff\AbTesting\Targeting\RuleDecoder;
use Rasuvaeff\AbTesting\Targeting\TargetingRule;

final readonly class PrefixRuleDecoder implements RuleDecoder
{
    public function __construct(private string $type = 'prefix') {}

    #[\Override]
    public function type(): string
    {
        return $this->type;
    }

    #[\Override]
    public function decode(array $record, Closure $parse): TargetingRule
    {
        return new PrefixRule(
            attribute: $record['attribute'],
            prefix: $record['prefix'],
            unless: isset($record['unless']) ? $parse($record['unless']) : null,
        );
    }
}
