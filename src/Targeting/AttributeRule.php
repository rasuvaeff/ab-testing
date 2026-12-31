<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Targeting;

use Rasuvaeff\AbTesting\AssignmentContext;

/**
 * The attribute is strictly equal to the value, type included.
 *
 * @api
 */
final readonly class AttributeRule implements TargetingRule
{
    public function __construct(
        private string $attribute,
        private string|int|float|bool $value,
    ) {}

    #[\Override]
    public function matches(AssignmentContext $context, ?string $subjectId): bool
    {
        return $context->getAttribute($this->attribute) === $this->value;
    }

    #[\Override]
    public function toArray(): array
    {
        return ['type' => 'attribute', 'attribute' => $this->attribute, 'value' => $this->value];
    }
}
