<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tests\Support;

use Rasuvaeff\AbTesting\AssignmentContext;
use Rasuvaeff\AbTesting\Targeting\TargetingRule;

final readonly class PrefixRule implements TargetingRule
{
    public function __construct(
        private string $attribute,
        private string $prefix,
        private ?TargetingRule $unless = null,
    ) {}

    #[\Override]
    public function matches(AssignmentContext $context, ?string $subjectId): bool
    {
        return str_starts_with((string) $context->getAttribute($this->attribute), $this->prefix)
            && $this->unless?->matches($context, $subjectId) !== true;
    }

    #[\Override]
    public function toArray(): array
    {
        return [
            'type' => 'prefix',
            'attribute' => $this->attribute,
            'prefix' => $this->prefix,
            'unless' => $this->unless?->toArray(),
        ];
    }
}
