<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Targeting;

use Closure;

/**
 * Builds a custom rule from its record. Pass decoders to {@see RuleParser}.
 *
 * @api
 */
interface RuleDecoder
{
    /**
     * The `type` this decoder handles; not one of the built-in types.
     *
     * @return non-empty-string
     */
    public function type(): string;

    /**
     * @param array<string, mixed> $record untrusted: comes from a config or a database
     * @param Closure(mixed): TargetingRule $parse for a rule nested in the record
     *
     * @throws \InvalidArgumentException when the record is not a valid rule of this type
     */
    public function decode(array $record, Closure $parse): TargetingRule;
}
