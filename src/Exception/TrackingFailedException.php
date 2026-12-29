<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Exception;

use Throwable;

/**
 * One or more trackers of a {@see \Rasuvaeff\AbTesting\Tracking\CompositeTracker}
 * failed. Every tracker was called before this was thrown.
 *
 * @api
 */
final class TrackingFailedException extends \RuntimeException
{
    /**
     * @param non-empty-list<Throwable> $failures in the order of the trackers
     */
    public function __construct(
        public readonly array $failures,
    ) {
        parent::__construct(
            message: sprintf(
                'Tracking failed in %d tracker(s): %s',
                \count($failures),
                implode('; ', array_map(static fn(Throwable $failure): string => $failure->getMessage(), $failures)),
            ),
            previous: $failures[0],
        );
    }
}
