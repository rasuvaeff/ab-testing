<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting;

use InvalidArgumentException;

/**
 * Context attributes that may be stored with the events, so a report can be
 * split by them. Empty by default: an attribute reaches analytics only because
 * someone listed it, never because targeting happened to need it.
 *
 * @api
 */
final readonly class DimensionAllowList
{
    /** @var array<array-key, string> */
    private array $attributes;

    public function __construct(string ...$attributes)
    {
        foreach ($attributes as $attribute) {
            if (preg_match('/^[A-Za-z_]\w{0,63}\z/', $attribute) !== 1) {
                throw new InvalidArgumentException(sprintf(
                    'Invalid dimension name "%s": a letter or "_", then letters, digits or "_", 64 at most',
                    $attribute,
                ));
            }
        }

        $this->attributes = $attributes;
    }

    /**
     * @return array<string, string|int|float|bool>
     */
    public function filter(?AssignmentContext $context): array
    {
        return array_intersect_key($context?->getAttributes() ?? [], array_flip($this->attributes));
    }
}
