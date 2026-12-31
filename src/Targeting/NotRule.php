<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Targeting;

use Rasuvaeff\AbTesting\AssignmentContext;

/**
 * The nested rule does not match. A missing attribute matches no value, so
 * `not` over an attribute rule also matches when the attribute is unknown.
 *
 * @api
 */
final readonly class NotRule implements TargetingRule
{
    public function __construct(
        private TargetingRule $rule,
    ) {}

    #[\Override]
    public function matches(AssignmentContext $context, ?string $subjectId): bool
    {
        return !$this->rule->matches($context, $subjectId);
    }

    #[\Override]
    public function toArray(): array
    {
        return ['type' => 'not', 'rule' => $this->rule->toArray()];
    }
}
