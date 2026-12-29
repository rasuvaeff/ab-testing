<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting;

/**
 * Where experiment definitions come from. Bind one: a config, a database.
 *
 * @api
 */
interface ExperimentProvider
{
    /**
     * @return array<array-key, Experiment> keys are not used
     */
    public function getExperiments(): array;
}
