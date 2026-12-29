<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting;

use InvalidArgumentException;
use Rasuvaeff\AbTesting\Exception\InvalidExperimentException;
use Rasuvaeff\AbTesting\Targeting\RuleParser;
use Rasuvaeff\AbTesting\Targeting\TargetingRule;

/**
 * Experiments from a PHP array:
 *
 * ```php
 * 'checkout' => [
 *     'variants' => ['control' => 50, 'green' => 50],
 *     'fallbackVariant' => 'control',
 *     'enabled' => true,            // optional
 *     'salt' => 'checkout-2',       // optional, the name by default
 *     'targeting' => ['type' => 'attribute', 'attribute' => 'country', 'value' => 'DE'], // optional
 * ],
 * ```
 *
 * A key outside this list is an error: a misspelt `targeting` would otherwise
 * open the experiment to everyone.
 *
 * @api
 */
final readonly class ConfigExperimentProvider implements ExperimentProvider
{
    private const array KEYS = ['variants', 'fallbackVariant', 'enabled', 'salt', 'targeting'];

    private RuleParser $rules;

    /**
     * @param array<array-key, mixed> $experiments name => definition
     */
    public function __construct(
        private array $experiments,
        ?RuleParser $rules = null,
    ) {
        $this->rules = $rules ?? new RuleParser();
    }

    /**
     * @return list<Experiment>
     *
     * @throws InvalidExperimentException
     */
    #[\Override]
    public function getExperiments(): array
    {
        $experiments = [];

        /** @var mixed $definition */
        foreach ($this->experiments as $name => $definition) {
            $experiments[] = $this->build((string) $name, $definition);
        }

        return $experiments;
    }

    private function build(string $name, mixed $definition): Experiment
    {
        if (!\is_array($definition)) {
            throw $this->invalid($name, 'definition', 'an array', $definition);
        }

        $unknown = array_diff(array_keys($definition), self::KEYS);

        if ($unknown !== []) {
            throw new InvalidExperimentException(
                sprintf('Unknown key "%s" in experiment "%s"', (string) reset($unknown), $name),
            );
        }

        return new Experiment(
            name: $name,
            variants: $this->map($name, 'variants', $definition['variants'] ?? null),
            fallbackVariant: $this->string($name, 'fallbackVariant', $definition['fallbackVariant'] ?? null),
            enabled: $this->bool($name, 'enabled', $definition['enabled'] ?? true),
            salt: isset($definition['salt']) ? $this->string($name, 'salt', $definition['salt']) : null,
            targeting: isset($definition['targeting']) ? $this->targeting($name, $definition['targeting']) : null,
        );
    }

    /**
     * @return array<array-key, mixed>
     */
    private function map(string $name, string $key, mixed $value): array
    {
        return \is_array($value) ? $value : throw $this->invalid($name, $key, 'an array', $value);
    }

    private function string(string $name, string $key, mixed $value): string
    {
        return \is_string($value) ? $value : throw $this->invalid($name, $key, 'a string', $value);
    }

    /**
     * Not a truthiness check: 'false' from an environment variable is truthy.
     */
    private function bool(string $name, string $key, mixed $value): bool
    {
        return \is_bool($value) ? $value : throw $this->invalid($name, $key, 'a boolean', $value);
    }

    private function targeting(string $name, mixed $record): TargetingRule
    {
        try {
            return $this->rules->parse($record);
        } catch (InvalidArgumentException $failure) {
            throw new InvalidExperimentException(
                message: sprintf('Invalid targeting in experiment "%s": %s', $name, $failure->getMessage()),
                previous: $failure,
            );
        }
    }

    private function invalid(string $name, string $key, string $expected, mixed $actual): InvalidExperimentException
    {
        return new InvalidExperimentException(
            sprintf('"%s" of experiment "%s" must be %s, got %s', $key, $name, $expected, get_debug_type($actual)),
        );
    }
}
