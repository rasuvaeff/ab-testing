<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting;

/**
 * Keeps the variant a subject was drawn into, so that a change of weights
 * leaves the subjects who are already in the experiment where they are.
 *
 * A store must return only what was put for this very subject: a cookie or a
 * device shared by two people is not one subject.
 *
 * @api
 */
interface AssignmentStore
{
    public function get(string $experiment, string $subjectId): ?StoredAssignment;

    /**
     * Replaces what is stored for the subject in this experiment.
     */
    public function put(string $experiment, string $subjectId, StoredAssignment $assignment): void;
}
