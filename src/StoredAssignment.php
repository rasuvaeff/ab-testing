<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting;

/**
 * What an {@see AssignmentStore} keeps for a subject in an experiment. A store
 * only keeps it; whether it still applies is decided by the core.
 *
 * @api
 */
final readonly class StoredAssignment
{
    /**
     * @param string $saltFingerprint {@see Experiment::saltFingerprint()} at the draw
     * @param string $allocationId {@see Experiment::$allocationId} at the draw
     */
    public function __construct(
        public string $variant,
        public string $saltFingerprint,
        public string $allocationId,
    ) {}
}
