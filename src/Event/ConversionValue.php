<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Event;

use InvalidArgumentException;

/**
 * An amount of money: an integer in the minor units of the currency (cents,
 * kopecks). Take it from the order on the server, never from the browser.
 *
 * @api
 */
final readonly class ConversionValue
{
    /** The largest integer every JSON reader keeps exact (2^53 - 1). */
    public const int MAX_MINOR = 9_007_199_254_740_991;

    /** @var non-empty-string */
    public string $currency;

    /**
     * @param int $minor not negative; money given back is a refund, not a negative conversion
     * @param string $currency ISO 4217, upper-case
     */
    public function __construct(
        public int $minor,
        string $currency,
    ) {
        if ($minor < 0 || $minor > self::MAX_MINOR) {
            throw new InvalidArgumentException(
                sprintf('Amount must be 0 to %d minor units, got %d', self::MAX_MINOR, $minor),
            );
        }

        if (preg_match('/^[A-Z]{3}\z/', $currency) !== 1 || $currency === '') {
            throw new InvalidArgumentException(
                sprintf('Currency must be a three-letter ISO 4217 code, got "%s"', $currency),
            );
        }

        $this->currency = $currency;
    }
}
