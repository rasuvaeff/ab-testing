<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting;

/**
 * The variant a subject got, and why.
 *
 * @api
 */
final readonly class Assignment
{
    /**
     * @param non-empty-string $experiment
     * @param non-empty-string $variant
     * @param non-empty-string|null $subjectId null when there is nobody to remember; such an
     *     assignment is never recorded
     * @param non-empty-string $allocationId {@see Experiment::$allocationId}
     * @param int<0, max> $variantWeight weight of the variant when the decision was made
     * @param positive-int $totalWeight sum of the weights at that moment
     */
    public function __construct(
        public string $experiment,
        public string $variant,
        public ?string $subjectId,
        public DecisionReason $reason,
        public AssignmentSource $source,
        public string $allocationId,
        public int $variantWeight,
        public int $totalWeight,
        public ?AssignmentContext $context = null,
    ) {}

    public function is(string $variant): bool
    {
        return $this->variant === $variant;
    }

    /**
     * The subject takes no part: the experiment is off, targeting does not match,
     * or there is no subject.
     */
    public function isFallback(): bool
    {
        return $this->reason->isFallback();
    }
}
