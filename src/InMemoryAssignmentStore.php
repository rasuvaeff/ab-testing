<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting;

/**
 * Keeps assignments for the lifetime of the object: tests, console scripts.
 *
 * @api
 */
final class InMemoryAssignmentStore implements TransferableAssignmentStore
{
    /** @var array<string, array<string, StoredAssignment>> */
    private array $assignments = [];

    #[\Override]
    public function get(string $experiment, string $subjectId): ?StoredAssignment
    {
        return $this->assignments[$experiment][$subjectId] ?? null;
    }

    #[\Override]
    public function put(string $experiment, string $subjectId, StoredAssignment $assignment): void
    {
        $this->assignments[$experiment][$subjectId] = $assignment;
    }

    #[\Override]
    public function transfer(string $from, string $to): void
    {
        foreach ($this->assignments as $experiment => $subjects) {
            if (isset($subjects[$from])) {
                $this->assignments[$experiment][$to] ??= $subjects[$from];
            }
        }
    }
}
