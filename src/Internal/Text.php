<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Internal;

use InvalidArgumentException;

/**
 * Limits of contract v1 for free text: they are checked where a value enters,
 * because a stored or delivered value can no longer be refused.
 *
 * U+0000 is refused although it is valid UTF-8: PostgreSQL cuts a text at it,
 * and two subjects would share one row.
 *
 * @internal
 */
final class Text
{
    public const int MAX_ID_BYTES = 190;

    public const int MAX_NAME_BYTES = 64;

    /**
     * @return non-empty-string
     */
    public static function require(string $value, string $field, int $maxBytes = self::MAX_ID_BYTES): string
    {
        if ($value === '') {
            throw new InvalidArgumentException(sprintf('%s must not be empty', $field));
        }

        if (\strlen($value) > $maxBytes) {
            throw new InvalidArgumentException(
                sprintf('%s must be at most %d bytes, got %d', $field, $maxBytes, \strlen($value)),
            );
        }

        if (preg_match('//u', $value) !== 1) {
            throw new InvalidArgumentException(sprintf('%s must be valid UTF-8', $field));
        }

        if (str_contains($value, "\0")) {
            throw new InvalidArgumentException(sprintf('%s must not contain U+0000', $field));
        }

        return $value;
    }
}
