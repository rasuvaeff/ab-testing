<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting;

/**
 * A store that can hand the assignments of one subject to another: a visitor
 * signs in and keeps the variants they have already seen.
 *
 * @api
 */
interface TransferableAssignmentStore extends AssignmentStore
{
    /**
     * Gives `$to` the assignments of `$from` in the experiments where `$to` has
     * none yet. What `$to` already has is never replaced, so a repeated or a
     * concurrent call changes nothing. Whether `$from` keeps its own is up to
     * the store.
     */
    public function transfer(string $from, string $to): void;
}
