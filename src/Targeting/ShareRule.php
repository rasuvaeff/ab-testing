<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Targeting;

use InvalidArgumentException;
use Rasuvaeff\AbTesting\AssignmentContext;

/**
 * A share of the subjects: every subject has one of 10 000 slots for a salt, and
 * those from `$from` up to, not including, `$to` take part.
 *
 * Rules with the same salt and ranges that do not overlap never let the same
 * subject id in, so their experiments exclude each other. The slot has nothing to
 * do with the variant, also when the experiment has the same salt.
 *
 * Nobody to remember, no slot: without a subject id the rule does not match.
 *
 * @api
 */
final readonly class ShareRule implements TargetingRule
{
    /** One slot is 0.01% of the subjects. */
    public const int SLOTS = 10_000;

    public function __construct(
        private string $salt,
        private int $from,
        private int $to,
    ) {
        if (preg_match('/^[A-Za-z0-9._-]{1,128}\z/', $salt) !== 1) {
            throw new InvalidArgumentException(
                sprintf('Salt "%s" of a "share" targeting rule must be 1 to 128 characters of A-Z a-z 0-9 . _ -', $salt),
            );
        }

        if ($from < 0 || $to > self::SLOTS || $from >= $to) {
            throw new InvalidArgumentException(sprintf(
                'Slots of a "share" targeting rule must be 0 <= from < to <= %d, got %d and %d',
                self::SLOTS,
                $from,
                $to,
            ));
        }
    }

    #[\Override]
    public function matches(AssignmentContext $context, ?string $subjectId): bool
    {
        if ($subjectId === null) {
            return false;
        }

        // a salt has no "/", so this is never the text a variant is drawn from
        $slot = \intval(substr(hash('sha256', 'share/' . $this->salt . ':' . $subjectId), 0, 15), 16) % self::SLOTS;

        return $slot >= $this->from && $slot < $this->to;
    }

    #[\Override]
    public function toArray(): array
    {
        return ['type' => 'share', 'salt' => $this->salt, 'from' => $this->from, 'to' => $this->to];
    }
}
