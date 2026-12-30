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
 * Proof of an exposure, small enough for a cookie, a form field or an order
 * row. A conversion in a later request then counts for the variant the subject
 * saw, not for the one they would get now.
 *
 * It is not signed: sign it before it leaves the server (`ab-testing-web` does).
 *
 * @api
 */
final readonly class AssignmentReceipt
{
    /** 9999-12-31 23:59:59.999 UTC: the last moment the time format of an event row can hold. */
    private const int LAST_MILLISECOND = 253_402_300_799_999;

    /** @var non-empty-string */
    public string $exposureEventId;

    public DateTimeImmutable $exposedAt;

    /** @var non-empty-string */
    public string $experiment;

    /** @var non-empty-string */
    public string $variant;

    /** @var non-empty-string */
    public string $subjectId;

    /** @var non-empty-string */
    public string $allocationId;

    public function __construct(
        string $exposureEventId,
        DateTimeImmutable $exposedAt,
        string $experiment,
        string $variant,
        string $subjectId,
        public DecisionReason $reason,
        public AssignmentSource $source,
        string $allocationId,
    ) {
        $this->exposureEventId = Text::require($exposureEventId, 'Exposure event id');
        $this->exposedAt = Moment::normalise($exposedAt);
        $this->experiment = Text::require($experiment, 'Experiment', Text::MAX_NAME_BYTES);
        $this->variant = Text::require($variant, 'Variant', Text::MAX_NAME_BYTES);
        $this->subjectId = Text::require($subjectId, 'Subject id');
        $this->allocationId = Text::require($allocationId, 'Allocation id', Text::MAX_NAME_BYTES);
    }

    /**
     * @return array{a: non-empty-string, at: int, e: non-empty-string, id: non-empty-string, r: string, s: non-empty-string, src: string, v: non-empty-string}
     */
    public function toArray(): array
    {
        return [
            'a' => $this->allocationId,
            'at' => (int) $this->exposedAt->format('Uv'),
            'e' => $this->experiment,
            'id' => $this->exposureEventId,
            'r' => $this->reason->value,
            's' => $this->subjectId,
            'src' => $this->source->value,
            'v' => $this->variant,
        ];
    }

    /**
     * @param array<array-key, mixed> $data untrusted, even when the signature was good
     *
     * @throws InvalidArgumentException when a field is missing or not what a receipt has;
     *     a time is from 1970 to the end of the year 9999
     */
    public static function fromArray(array $data): self
    {
        $milliseconds = $data['at'] ?? null;

        if (!\is_int($milliseconds) || $milliseconds < 0 || $milliseconds > self::LAST_MILLISECOND) {
            throw new InvalidArgumentException('Receipt field "at" must be a time in milliseconds');
        }

        return new self(
            exposureEventId: self::string($data, 'id'),
            exposedAt: (new DateTimeImmutable('@' . intdiv($milliseconds, 1000)))
                ->modify(sprintf('+%d milliseconds', $milliseconds % 1000)),
            experiment: self::string($data, 'e'),
            variant: self::string($data, 'v'),
            subjectId: self::string($data, 's'),
            reason: DecisionReason::tryFrom(self::string($data, 'r'))
                ?? throw new InvalidArgumentException('Receipt field "r" is not a decision reason'),
            source: AssignmentSource::tryFrom(self::string($data, 'src'))
                ?? throw new InvalidArgumentException('Receipt field "src" is not an assignment source'),
            allocationId: self::string($data, 'a'),
        );
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function string(array $data, string $field): string
    {
        return isset($data[$field]) && \is_string($data[$field])
            ? $data[$field]
            : throw new InvalidArgumentException(sprintf('Receipt field "%s" must be a string', $field));
    }
}
