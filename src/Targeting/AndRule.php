<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Targeting;

use InvalidArgumentException;
use Rasuvaeff\AbTesting\AssignmentContext;
use Rasuvaeff\AbTesting\Internal\CanonicalJson;

/**
 * Every nested rule matches.
 *
 * @api
 */
final readonly class AndRule implements TargetingRule
{
    /** @var list<TargetingRule> */
    private array $rules;

    /**
     * @param array<array-key, TargetingRule> $rules their order has no meaning
     */
    public function __construct(array $rules)
    {
        if ($rules === []) {
            throw new InvalidArgumentException('Rules of an "and" targeting rule must not be empty');
        }

        $this->rules = CanonicalJson::orderless(
            members: $rules,
            record: static fn(TargetingRule $rule): array => $rule->toArray(),
        );
    }

    #[\Override]
    public function matches(AssignmentContext $context, ?string $subjectId): bool
    {
        foreach ($this->rules as $rule) {
            if (!$rule->matches($context, $subjectId)) {
                return false;
            }
        }

        return true;
    }

    #[\Override]
    public function toArray(): array
    {
        return [
            'type' => 'and',
            'rules' => array_map(static fn(TargetingRule $rule): array => $rule->toArray(), $this->rules),
        ];
    }
}
