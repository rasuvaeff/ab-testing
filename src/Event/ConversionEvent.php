<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Event;

use DateTimeImmutable;
use InvalidArgumentException;
use Rasuvaeff\AbTesting\AssignmentSource;
use Rasuvaeff\AbTesting\DecisionReason;
use Rasuvaeff\AbTesting\Internal\Moment;
use Rasuvaeff\AbTesting\Internal\Text;

/**
 * The subject reached a goal.
 *
 * @api
 */
final readonly class ConversionEvent
{
    /** @var non-empty-string */
    public string $eventId;

    /** UTC, cut to milliseconds */
    public DateTimeImmutable $occurredAt;

    /** @var non-empty-string */
    public string $subjectId;

    /** @var non-empty-string */
    public string $goal;

    /** @var non-empty-string|null */
    public ?string $key;

    /**
     * @param non-empty-string $experiment
     * @param non-empty-string $variant
     * @param non-empty-string $allocationId
     * @param non-empty-string|null $exposureEventId the exposure it belongs to, when known
     * @param ?string $key the application's id of what happened, such as the order number
     * @param array<string, string|int|float|bool> $dimensions
     */
    public function __construct(
        string $eventId,
        DateTimeImmutable $occurredAt,
        public string $experiment,
        public string $variant,
        string $subjectId,
        string $goal,
        public DecisionReason $reason,
        public AssignmentSource $source,
        public string $allocationId,
        public ?string $exposureEventId = null,
        ?string $key = null,
        public ?ConversionValue $value = null,
        public string $environment = '',
        public array $dimensions = [],
    ) {
        if ($value instanceof ConversionValue && $key === null) {
            throw new InvalidArgumentException(
                'A conversion with an amount needs a key, such as the order number: without it a repeat counts twice and a refund finds nothing',
            );
        }

        $this->eventId = Text::require($eventId, 'Event id');
        $this->occurredAt = Moment::normalise($occurredAt);
        $this->subjectId = Text::require($subjectId, 'Subject id');
        $this->goal = Text::require($goal, 'Goal', Text::MAX_NAME_BYTES);
        $this->key = $key === null ? null : Text::require($key, 'Conversion key');
    }
}
