<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Internal;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Event time as contract v1 stores it: UTC, cut to milliseconds. Normalised
 * once, when the event is created, so the event, its receipt and its row can
 * never disagree about the last digits.
 *
 * @internal
 */
final class Moment
{
    public static function normalise(DateTimeImmutable $time): DateTimeImmutable
    {
        $utc = new DateTimeZone('UTC');

        return new DateTimeImmutable($time->setTimezone($utc)->format('Y-m-d H:i:s.v'), $utc);
    }
}
