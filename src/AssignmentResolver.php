<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting;

use Rasuvaeff\AbTesting\Exception\UnknownExperimentException;
use Rasuvaeff\AbTesting\Exception\UnknownVariantException;
use Rasuvaeff\AbTesting\Internal\Text;

/**
 * Decides which variant a subject gets. Records no event.
 *
 * The order of the checks is the contract (docs/contract-v1.md, section 6):
 * an unknown experiment and a subject id outside the limits are errors in
 * every case; then the switch, so that switching off reaches everyone; then a
 * forced variant; then targeting; then the subject; only then the store, so
 * that a stored variant never brings back a subject targeting has excluded.
 *
 * @api
 */
final readonly class AssignmentResolver
{
    /**
     * @param ?AssignmentStore $store null draws on every call: the variant is
     *     stable while the weights are, and changes for some subjects with them
     */
    public function __construct(
        private ExperimentRegistry $experiments,
        private ?AssignmentStore $store = null,
    ) {}

    /**
     * @param ?string $subjectId null when there is nobody to remember: the fallback variant.
     *     Not a random id: it would be a new participant on every request
     *
     * @throws UnknownExperimentException
     * @throws UnknownVariantException when the forced variant does not exist
     * @throws \InvalidArgumentException when the subject id is empty, too long, not UTF-8
     *     or has U+0000 in it, also when the experiment is switched off
     */
    public function assign(
        string $experiment,
        ?string $subjectId,
        ?AssignmentContext $context = null,
        ?string $forcedVariant = null,
    ): Assignment {
        $definition = $this->experiments->get($experiment);
        $subjectId = $subjectId === null ? null : Text::require($subjectId, 'Subject id');

        if (!$definition->enabled) {
            return $this->build($definition, $definition->fallbackVariant, $subjectId, DecisionReason::FallbackDisabled, $context);
        }

        if ($forcedVariant !== null) {
            if ($forcedVariant === '' || !isset($definition->variants[$forcedVariant])) {
                throw new UnknownVariantException(
                    sprintf('Unknown variant "%s" in experiment "%s"', $forcedVariant, $experiment),
                );
            }

            return $this->build($definition, $forcedVariant, $subjectId, DecisionReason::Forced, $context);
        }

        if ($definition->targeting?->matches($context ?? new AssignmentContext(), $subjectId) === false) {
            return $this->build($definition, $definition->fallbackVariant, $subjectId, DecisionReason::FallbackTargetingMismatch, $context);
        }

        if ($subjectId === null) {
            return $this->build($definition, $definition->fallbackVariant, null, DecisionReason::FallbackNoSubject, $context);
        }

        $stored = $this->store?->get($experiment, $subjectId);

        if ($stored instanceof StoredAssignment
            && $stored->variant !== ''
            && $definition->weightOf($stored->variant) > 0
            && $stored->saltFingerprint === $definition->saltFingerprint()) {
            return $this->build(
                $definition,
                $stored->variant,
                $subjectId,
                DecisionReason::Assigned,
                $context,
                $stored->allocationId === $definition->allocationId ? AssignmentSource::Store : AssignmentSource::CarriedOver,
            );
        }

        $variant = $definition->draw($subjectId);

        $this->store?->put($experiment, $subjectId, new StoredAssignment(
            variant: $variant,
            saltFingerprint: $definition->saltFingerprint(),
            allocationId: $definition->allocationId,
        ));

        return $this->build($definition, $variant, $subjectId, DecisionReason::Assigned, $context);
    }

    /**
     * @param non-empty-string $variant
     * @param non-empty-string|null $subjectId
     */
    private function build(
        Experiment $definition,
        string $variant,
        ?string $subjectId,
        DecisionReason $reason,
        ?AssignmentContext $context,
        AssignmentSource $source = AssignmentSource::Computed,
    ): Assignment {
        return new Assignment(
            experiment: $definition->name,
            variant: $variant,
            subjectId: $subjectId,
            reason: $reason,
            source: $source,
            allocationId: $definition->allocationId,
            variantWeight: $definition->weightOf($variant),
            totalWeight: $definition->totalWeight,
            context: $context,
        );
    }
}
