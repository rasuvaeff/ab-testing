<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting;

use Rasuvaeff\AbTesting\Exception\InvalidExperimentException;
use Rasuvaeff\AbTesting\Exception\UnknownExperimentException;

/**
 * Experiments by name, read from the provider on first use and then kept.
 *
 * A long-running worker calls {@see reset()} between requests: otherwise an
 * experiment switched off in the source stays on until the worker restarts.
 *
 * @api
 */
final class ExperimentRegistry implements ExperimentProvider
{
    /** @var array<string, Experiment>|null */
    private ?array $experiments = null;

    public function __construct(
        private readonly ExperimentProvider $provider,
    ) {}

    /**
     * @throws UnknownExperimentException
     */
    public function get(string $name): Experiment
    {
        return $this->getExperiments()[$name]
            ?? throw new UnknownExperimentException(sprintf('Unknown experiment "%s"', $name));
    }

    public function has(string $name): bool
    {
        return isset($this->getExperiments()[$name]);
    }

    /**
     * @return array<string, Experiment> by name
     */
    #[\Override]
    public function getExperiments(): array
    {
        return $this->experiments ??= $this->load();
    }

    public function reset(): void
    {
        $this->experiments = null;
    }

    /**
     * @return array<string, Experiment>
     */
    private function load(): array
    {
        $experiments = [];

        foreach ($this->provider->getExperiments() as $experiment) {
            if (isset($experiments[$experiment->name])) {
                throw new InvalidExperimentException(sprintf('Experiment "%s" is defined twice', $experiment->name));
            }

            $experiments[$experiment->name] = $experiment;
        }

        return $experiments;
    }
}
