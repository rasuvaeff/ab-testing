<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting;

use InvalidArgumentException;

/**
 * What targeting rules look at: the environment and named attributes of the
 * request, such as country or device. The library does not detect them; the
 * application fills them in.
 *
 * @api
 */
final readonly class AssignmentContext
{
    /**
     * @param array<string, string|int|float|bool> $attributes
     */
    public function __construct(
        private ?string $environment = null,
        private array $attributes = [],
    ) {
        foreach ($attributes as $name => $value) {
            if (\is_float($value) && !is_finite($value)) {
                throw new InvalidArgumentException(sprintf('Context attribute "%s" must be a finite number', $name));
            }
        }
    }

    public function getEnvironment(): ?string
    {
        return $this->environment;
    }

    /**
     * @return array<string, string|int|float|bool>
     */
    public function getAttributes(): array
    {
        return $this->attributes;
    }

    /**
     * Null when the attribute is unknown.
     */
    public function getAttribute(string $name): string|int|float|bool|null
    {
        return $this->attributes[$name] ?? null;
    }

    public function withAttribute(string $name, string|int|float|bool $value): self
    {
        // not a spread: it would number a name like '2026' anew
        return new self(environment: $this->environment, attributes: array_replace($this->attributes, [$name => $value]));
    }
}
