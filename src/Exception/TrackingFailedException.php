<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Exception;

use Rasuvaeff\AbTesting\Event\ExposureEvent;
use Throwable;

/**
 * One or more trackers of a {@see \Rasuvaeff\AbTesting\Tracking\CompositeTracker}
 * failed. Every tracker was called before this was thrown, so some of them may
 * have recorded the event.
 *
 * @api
 */
final class TrackingFailedException extends \RuntimeException
{
    /**
     * @param non-empty-list<Throwable> $failures in the order of the trackers
     * @param ?ExposureEvent $recorded the exposure as the first tracker that
     *     recorded it has it: there is an exposure a receipt can name. Null
     *     when no tracker recorded it, and for conversions and refunds
     */
    public function __construct(
        public readonly array $failures,
        public readonly ?ExposureEvent $recorded = null,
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
