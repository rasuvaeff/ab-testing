<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Event;

use Psr\Clock\ClockInterface;

/**
 * UUIDv7 (RFC 9562): 48 bits of the time in milliseconds, then random bits.
 * Ids of different milliseconds sort by time; within one millisecond the order
 * is not defined, and nothing here relies on it.
 *
 * @api
 */
final readonly class Uuid7EventIdGenerator implements EventIdGenerator
{
    public function __construct(
        private ClockInterface $clock,
    ) {}

    #[\Override]
    public function generate(): string
    {
        $time = str_pad(dechex((int) $this->clock->now()->format('Uv')), 12, '0', STR_PAD_LEFT);

        return sprintf(
            '%s-%s-7%s-%x%s-%s',
            substr($time, 0, 8),
            substr($time, 8),
            self::threeDigits(),
            random_int(0x8, 0xB),
            self::threeDigits(),
            bin2hex(random_bytes(6)),
        );
    }

    private static function threeDigits(): string
    {
        return substr(bin2hex(random_bytes(2)), 1);
    }
}
