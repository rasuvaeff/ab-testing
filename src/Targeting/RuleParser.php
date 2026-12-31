<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Targeting;

use InvalidArgumentException;

/**
 * Turns the record of a rule — from a PHP config or a JSON column — into the
 * rule. The format is the same for both.
 *
 * A built-in rule takes exactly its own keys. Any other key is an error: a
 * condition written under a key the rule does not read would otherwise be
 * dropped, and the experiment would be open wider than its author meant. A
 * {@see RuleDecoder} decides about the keys of its own type.
 *
 * @api
 */
final readonly class RuleParser
{
    /** Built-in types and the keys of their records. */
    private const array KEYS = [
        'attribute' => ['type', 'attribute', 'value'],
        'in' => ['type', 'attribute', 'values'],
        'not' => ['type', 'rule'],
        'and' => ['type', 'rules'],
        'or' => ['type', 'rules'],
        'environment' => ['type', 'values'],
        'share' => ['type', 'salt', 'from', 'to'],
    ];

    private const int MAX_DEPTH = 32;

    /** @var array<string, RuleDecoder> */
    private array $decoders;

    public function __construct(RuleDecoder ...$decoders)
    {
        $byType = [];

        foreach ($decoders as $decoder) {
            $type = $decoder->type();

            if (isset(self::KEYS[$type]) || isset($byType[$type])) {
                throw new InvalidArgumentException(sprintf('Targeting rule type "%s" is already taken', $type));
            }

            $byType[$type] = $decoder;
        }

        $this->decoders = $byType;
    }

    /**
     * @throws InvalidArgumentException when the record is not a valid rule
     */
    public function parse(mixed $record): TargetingRule
    {
        return $this->parseAt($record, depth: 1);
    }

    private function parseAt(mixed $record, int $depth): TargetingRule
    {
        if ($depth > self::MAX_DEPTH) {
            throw new InvalidArgumentException(sprintf('Targeting rules are nested deeper than %d', self::MAX_DEPTH));
        }

        if (!\is_array($record)) {
            throw new InvalidArgumentException(
                sprintf('A targeting rule must be an array with a "type", got %s', get_debug_type($record)),
            );
        }

        /** @var array<string, mixed> $record */
        $type = $this->text($record, 'type', 'targeting');
        $unknown = array_diff(array_keys($record), self::KEYS[$type] ?? array_keys($record));

        if ($unknown !== []) {
            throw new InvalidArgumentException(
                sprintf('Unknown key "%s" in the "%s" targeting rule', reset($unknown), $type),
            );
        }

        $parse = fn(mixed $nested): TargetingRule => $this->parseAt($nested, $depth + 1);

        return match ($type) {
            'attribute' => new AttributeRule(
                attribute: $this->text($record, 'attribute', $type),
                value: $this->scalar($record['value'] ?? null, $type),
            ),
            'in' => new InRule(
                attribute: $this->text($record, 'attribute', $type),
                values: array_map(
                    fn(mixed $value): string|int|float|bool => $this->scalar($value, $type),
                    $this->members($record, 'values', $type),
                ),
            ),
            'environment' => new EnvironmentRule(
                environments: array_map(
                    static fn(mixed $value): string => \is_string($value)
                        ? $value
                        : throw new InvalidArgumentException(
                            sprintf('Values of an "environment" targeting rule must be strings, got %s', get_debug_type($value)),
                        ),
                    $this->members($record, 'values', $type),
                ),
            ),
            'share' => new ShareRule(
                salt: $this->text($record, 'salt', $type),
                from: $this->slot($record['from'] ?? null, 'from'),
                to: $this->slot($record['to'] ?? null, 'to'),
            ),
            'not' => new NotRule(rule: $parse($record['rule'] ?? null)),
            'and' => new AndRule(rules: array_map($parse, $this->members($record, 'rules', $type))),
            'or' => new OrRule(rules: array_map($parse, $this->members($record, 'rules', $type))),
            default => ($this->decoders[$type] ?? throw new InvalidArgumentException(
                sprintf('Unknown targeting rule type "%s"', $type),
            ))->decode($record, $parse),
        };
    }

    /**
     * @param array<string, mixed> $record
     *
     * @return non-empty-string
     */
    private function text(array $record, string $field, string $type): string
    {
        $value = $record[$field] ?? null;

        if (!\is_string($value) || $value === '') {
            throw new InvalidArgumentException(
                sprintf('"%s" of the "%s" targeting rule must be a non-empty string', $field, $type),
            );
        }

        return $value;
    }

    private function slot(mixed $value, string $field): int
    {
        return \is_int($value) ? $value : throw new InvalidArgumentException(
            sprintf('"%s" of the "share" targeting rule must be an integer, got %s', $field, get_debug_type($value)),
        );
    }

    private function scalar(mixed $value, string $type): string|int|float|bool
    {
        if (!\is_scalar($value)) {
            throw new InvalidArgumentException(
                sprintf('A value of the "%s" targeting rule must be a scalar, got %s', $type, get_debug_type($value)),
            );
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $record
     *
     * @return non-empty-list<mixed>
     */
    private function members(array $record, string $field, string $type): array
    {
        $members = $record[$field] ?? null;

        if (!\is_array($members) || !array_is_list($members) || $members === []) {
            throw new InvalidArgumentException(
                sprintf('"%s" of the "%s" targeting rule must be a non-empty list', $field, $type),
            );
        }

        return $members;
    }
}
