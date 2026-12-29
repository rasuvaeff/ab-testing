<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Event;

/**
 * Ids of events that have no key of their own. Any unique string up to 190
 * bytes will do; an id is made once and never again for the same event.
 *
 * @api
 */
interface EventIdGenerator
{
    /**
     * @return non-empty-string
     */
    public function generate(): string;
}
