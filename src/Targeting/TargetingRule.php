<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Targeting;

use Rasuvaeff\AbTesting\AssignmentContext;

/**
 * Decides who takes part in an experiment, not which variant they get.
 *
 * @api
 */
interface TargetingRule
{
    /**
     * @param ?string $subjectId null when there is nobody to remember; whatever the rule
     *     answers then, no such visitor takes part
     */
    public function matches(AssignmentContext $context, ?string $subjectId): bool;

    /**
     * The rule as data: arrays, scalars and null, with the rule's `type`.
     * A {@see RuleDecoder} of that type turns it back into the same rule.
     *
     * It is part of the experiment's allocation id, so two rules that decide
     * the same way must return the same record: sort what has no order.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array;
}
