<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tests\Support;

use Rasuvaeff\AbTesting\Experiment;
use Rasuvaeff\AbTesting\LazyExperimentProvider;

final class LazyProvider implements LazyExperimentProvider
{
    public int $reads = 0;

    /** @var list<string> names of the definitions that were built */
    public array $built = [];

    /**
     * @param array<string, ?Experiment> $experiments
     */
    public function __construct(public array $experiments) {}

    #[\Override]
    public function getExperiments(): array
    {
        throw new \LogicException('The registry reads the definitions');
    }

    #[\Override]
    public function getDefinitions(): array
    {
        ++$this->reads;
        $definitions = [];

        foreach ($this->experiments as $name => $experiment) {
            $definitions[$name] = function () use ($name, $experiment): ?Experiment {
                $this->built[] = $name;

                return $experiment;
            };
        }

        return $definitions;
    }
}
