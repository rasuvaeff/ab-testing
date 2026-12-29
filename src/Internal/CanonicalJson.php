<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Internal;

use InvalidArgumentException;
use JsonException;

/**
 * Canonical JSON of contract v1, the input of every hash taken of structured
 * data. Not `json_encode()` alone: that one prints floats by the
 * `serialize_precision` of the running process and keeps the key order of the
 * array, so the same definition could get two identities.
 *
 * @internal
 */
final class CanonicalJson
{
    private const int STRING_FLAGS = JSON_THROW_ON_ERROR
        | JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
        | JSON_UNESCAPED_LINE_TERMINATORS;

    /**
     * @return non-empty-string
     */
    public static function encode(mixed $value): string
    {
        if (\is_array($value)) {
            return array_is_list($value) ? self::list($value) : self::object($value);
        }

        if (\is_string($value)) {
            return self::string($value);
        }

        if (\is_float($value)) {
            return self::float($value);
        }

        return match (true) {
            $value === null => 'null',
            $value === true => 'true',
            $value === false => 'false',
            \is_int($value) => (string) $value,
            default => throw new InvalidArgumentException(
                sprintf('Only arrays, scalars and null have a canonical form, got %s', get_debug_type($value)),
            ),
        };
    }

    /**
     * First 16 hex digits of the SHA-256: enough to tell apart the handful of
     * values ever compared with each other, short enough for a cookie.
     *
     * @return non-empty-string
     */
    public static function fingerprint(string $value): string
    {
        return substr(hash('sha256', $value), 0, 16);
    }

    /**
     * Members whose order has no meaning, in the byte order of their canonical
     * form and without duplicates.
     *
     * @template T
     *
     * @param array<array-key, T> $members
     * @param \Closure(T): mixed $record what to encode for a member
     *
     * @return list<T>
     */
    public static function orderless(array $members, \Closure $record): array
    {
        $byForm = [];

        foreach ($members as $member) {
            $byForm[self::encode($record($member))] = $member;
        }

        ksort($byForm, SORT_STRING);

        return array_values($byForm);
    }

    /**
     * @param list<mixed> $value
     *
     * @return non-empty-string
     */
    private static function list(array $value): string
    {
        return '[' . implode(',', array_map(self::encode(...), $value)) . ']';
    }

    /**
     * @param array<array-key, mixed> $value
     *
     * @return non-empty-string
     */
    private static function object(array $value): string
    {
        ksort($value, SORT_STRING);
        $members = [];

        /** @var mixed $member */
        foreach ($value as $key => $member) {
            $members[] = self::string((string) $key) . ':' . self::encode($member);
        }

        return '{' . implode(',', $members) . '}';
    }

    /**
     * @return non-empty-string
     */
    private static function float(float $value): string
    {
        if (!is_finite($value)) {
            throw new InvalidArgumentException('NaN and infinity have no canonical form');
        }

        // -0.0 and 0.0 are equal to every comparison, so they are one value here
        $bits = $value === 0.0 ? str_repeat("\0", 8) : pack('E', $value);

        return '{"$float":"' . bin2hex($bits) . '"}';
    }

    /**
     * @return non-empty-string
     */
    private static function string(string $value): string
    {
        try {
            return json_encode($value, self::STRING_FLAGS);
        } catch (JsonException $failure) {
            throw new InvalidArgumentException('Only valid UTF-8 has a canonical form', previous: $failure);
        }
    }
}
