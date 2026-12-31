<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Targeting;

use InvalidArgumentException;
use Rasuvaeff\AbTesting\AssignmentContext;
use Rasuvaeff\AbTesting\Internal\CanonicalJson;

/**
 * The attribute is strictly equal to one of the values.
 *
 * @api
 */
final readonly class InRule implements TargetingRule
{
    /** @var list<string|int|float|bool> */
    private array $values;

    /**
     * @param array<array-key, string|int|float|bool> $values their order has no meaning
     */
    public function __construct(
        private string $attribute,
        array $values,
    ) {
        if ($values === []) {
            throw new InvalidArgumentException('Values of an "in" targeting rule must not be empty');
        }

        $this->values = CanonicalJson::orderless(
            members: $values,
            record: static fn(string|int|float|bool $value): string|int|float|bool => $value,
        );
    }

    #[\Override]
    public function matches(AssignmentContext $context, ?string $subjectId): bool
    {
        return \in_array($context->getAttribute($this->attribute), $this->values, strict: true);
    }

    #[\Override]
    public function toArray(): array
    {
        return ['type' => 'in', 'attribute' => $this->attribute, 'values' => $this->values];
    }
}
