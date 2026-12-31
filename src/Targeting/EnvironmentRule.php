<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Targeting;

use InvalidArgumentException;
use Rasuvaeff\AbTesting\AssignmentContext;
use Rasuvaeff\AbTesting\Internal\CanonicalJson;

/**
 * The environment of the context is one of the listed ones.
 *
 * @api
 */
final readonly class EnvironmentRule implements TargetingRule
{
    /** @var list<string> */
    private array $environments;

    /**
     * @param array<array-key, string> $environments their order has no meaning
     */
    public function __construct(array $environments)
    {
        if ($environments === []) {
            throw new InvalidArgumentException('Values of an "environment" targeting rule must not be empty');
        }

        $this->environments = CanonicalJson::orderless(
            members: $environments,
            record: static fn(string $environment): string => $environment,
        );
    }

    #[\Override]
    public function matches(AssignmentContext $context, ?string $subjectId): bool
    {
        return \in_array($context->getEnvironment(), $this->environments, strict: true);
    }

    #[\Override]
    public function toArray(): array
    {
        return ['type' => 'environment', 'values' => $this->environments];
    }
}
