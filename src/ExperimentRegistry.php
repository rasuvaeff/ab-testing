<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting;

use Closure;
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

    /** @var array<array-key, Closure(): ?Experiment>|null */
    private ?array $definitions = null;

    /** @var array<string, ?Experiment> */
    private array $built = [];

    public function __construct(
        private readonly ExperimentProvider $provider,
    ) {}

    /**
     * @throws UnknownExperimentException
     */
    public function get(string $name): Experiment
    {
        return $this->find($name)
            ?? throw new UnknownExperimentException(sprintf('Unknown experiment "%s"', $name));
    }

    public function has(string $name): bool
    {
        return $this->find($name) instanceof Experiment;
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
        $this->definitions = null;
        $this->built = [];
    }

    private function find(string $name): ?Experiment
    {
        if (!$this->provider instanceof LazyExperimentProvider) {
            return $this->getExperiments()[$name] ?? null;
        }

        if (!\array_key_exists($name, $this->built)) {
            $this->definitions ??= $this->provider->getDefinitions();
            $this->built[$name] = isset($this->definitions[$name]) ? $this->definitions[$name]() : null;
        }

        return $this->built[$name];
    }

    /**
     * @return array<string, Experiment>
     */
    private function load(): array
    {
        $experiments = [];

        if ($this->provider instanceof LazyExperimentProvider) {
            // the same objects and the same moment as find() answers from
            $this->definitions ??= $this->provider->getDefinitions();

            foreach (array_keys($this->definitions) as $name) {
                $experiment = $this->find((string) $name);

                if ($experiment instanceof Experiment) {
                    $experiments[$experiment->name] = $experiment;
                }
            }

            return $experiments;
        }

        foreach ($this->provider->getExperiments() as $experiment) {
            if (isset($experiments[$experiment->name])) {
                throw new InvalidExperimentException(sprintf('Experiment "%s" is defined twice', $experiment->name));
            }

            $experiments[$experiment->name] = $experiment;
        }

        return $experiments;
    }
}
