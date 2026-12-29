<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Event;

use DateTimeImmutable;
use InvalidArgumentException;
use Rasuvaeff\AbTesting\Internal\Moment;
use Rasuvaeff\AbTesting\Internal\Text;

/**
 * Money given back for a conversion, all of it or a part. It names the
 * conversion only: an order may have taken part in several experiments, and a
 * report finds them by the key.
 *
 * @api
 */
final readonly class RefundEvent
{
    /** @var non-empty-string */
    public string $eventId;

    /** UTC, cut to milliseconds */
    public DateTimeImmutable $occurredAt;

    /** @var non-empty-string */
    public string $conversionKey;

    public function __construct(
        string $eventId,
        DateTimeImmutable $occurredAt,
        string $conversionKey,
        public ConversionValue $value,
    ) {
        if ($value->minor === 0) {
            throw new InvalidArgumentException('Refund amount must be above zero');
        }

        $this->eventId = Text::require($eventId, 'Event id');
        $this->occurredAt = Moment::normalise($occurredAt);
        $this->conversionKey = Text::require($conversionKey, 'Conversion key');
    }
}
