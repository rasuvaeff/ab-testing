<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tests\Support;

use Rasuvaeff\AbTesting\Experiment;
use Rasuvaeff\AbTesting\ExperimentProvider;

final class MutableProvider implements ExperimentProvider
{
    public int $reads = 0;

    /**
     * @param array<array-key, Experiment> $experiments
     */
    public function __construct(public array $experiments) {}

    #[\Override]
    public function getExperiments(): array
    {
        ++$this->reads;

        return $this->experiments;
    }
}
