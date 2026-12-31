<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting;

use Closure;

/**
 * A provider that can name its experiments without building them. A request that
 * asks for one experiment then does not pay for the others.
 *
 * @api
 */
interface LazyExperimentProvider extends ExperimentProvider
{
    /**
     * All of them as they are at this moment: the registry keeps the answer until it
     * is reset, and calls a definition once at most.
     *
     * @return array<array-key, Closure(): ?Experiment> by the name of the experiment; null
     *     from a definition is "there is no such experiment"
     */
    public function getDefinitions(): array;
}
