<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting;

use InvalidArgumentException;
use Rasuvaeff\AbTesting\Exception\InvalidExperimentException;
use Rasuvaeff\AbTesting\Internal\CanonicalJson;
use Rasuvaeff\AbTesting\Targeting\TargetingRule;

/**
 * An experiment definition, and the draw itself: which variant a subject gets
 * is a pure function of the salt, the subject and the weights
 * (docs/contract-v1.md, section 2).
 *
 * @api
 */
final readonly class Experiment
{
    /** Small enough that the draw stays even and any sum of weights is exact. */
    public const int MAX_TOTAL_WEIGHT = 1_000_000;

    private const string NAME_PATTERN = '/^[a-z][a-z0-9_-]{0,63}\z/';

    private const string SALT_PATTERN = '/^[A-Za-z0-9._-]{1,128}\z/';

    /** @var non-empty-string */
    public string $name;

    /** @var non-empty-string */
    public string $salt;

    /** @var non-empty-string */
    public string $fallbackVariant;

    /** @var non-empty-array<non-empty-string, int<0, max>> in the byte order of the names */
    public array $variants;

    /** @var positive-int */
    public int $totalWeight;

    /**
     * Identity of this way of splitting the traffic. The switch, the fallback
     * and the name are not part of it: off and on again is the same allocation.
     *
     * @var non-empty-string
     */
    public string $allocationId;

    /**
     * @param array<array-key, mixed> $variants name => weight. `mixed` because
     *     definitions come from configs and databases, where a docblock stops
     *     nothing: a negative or fractional weight would silently change the split
     * @param ?string $salt null uses the name. A new salt draws every subject again
     *
     * @throws InvalidExperimentException
     */
    public function __construct(
        string $name,
        array $variants,
        string $fallbackVariant,
        public bool $enabled = true,
        ?string $salt = null,
        public ?TargetingRule $targeting = null,
    ) {
        $this->name = self::requireName($name, 'experiment', $name);
        $salt ??= $name;

        if (preg_match(self::SALT_PATTERN, $salt) !== 1 || $salt === '') {
            throw new InvalidExperimentException(sprintf(
                'Salt "%s" of experiment "%s" must be 1 to 128 characters of A-Z a-z 0-9 . _ -',
                $salt,
                $name,
            ));
        }

        $weights = [];

        /** @var mixed $weight */
        foreach ($variants as $variant => $weight) {
            $variant = self::requireName((string) $variant, 'variant', $name);

            if (!\is_int($weight) || $weight < 0) {
                throw new InvalidExperimentException(sprintf(
                    'Weight of variant "%s" in experiment "%s" must be a non-negative integer, got %s',
                    $variant,
                    $name,
                    \is_int($weight) ? $weight : get_debug_type($weight),
                ));
            }

            $weights[$variant] = $weight;
        }

        if (!isset($weights[$fallbackVariant]) || $fallbackVariant === '') {
            throw new InvalidExperimentException(
                sprintf('Fallback variant "%s" does not exist in experiment "%s"', $fallbackVariant, $name),
            );
        }

        /** @var int|float $total a sum above PHP_INT_MAX is a float */
        $total = array_sum($weights);

        if (!\is_int($total) || $total < 1 || $total > self::MAX_TOTAL_WEIGHT) {
            throw new InvalidExperimentException(sprintf(
                'Weights of experiment "%s" must add up to 1 to %d, got %s',
                $name,
                self::MAX_TOTAL_WEIGHT,
                (string) $total,
            ));
        }

        ksort($weights, SORT_STRING);

        $this->salt = $salt;
        $this->fallbackVariant = $fallbackVariant;
        $this->variants = $weights;
        $this->totalWeight = $total;

        try {
            $allocation = CanonicalJson::encode([
                'v' => 1,
                'salt' => $salt,
                'variants' => $weights,
                'targeting' => $targeting?->toArray(),
            ]);
        } catch (InvalidArgumentException $failure) {
            // the salt and the weights are checked above: only the record of a rule can fail
            throw new InvalidExperimentException(
                message: sprintf('Invalid targeting in experiment "%s": %s', $name, $failure->getMessage()),
                previous: $failure,
            );
        }

        $this->allocationId = CanonicalJson::fingerprint($allocation);
    }

    /**
     * The variant this subject is drawn into, whatever the switch, targeting
     * and stores say.
     *
     * @return non-empty-string
     */
    public function draw(string $subjectId): string
    {
        // 15 hex digits are 60 bits: they fit a 64-bit integer, and the
        // remainder by at most a million is even far beyond any sample size
        $bucket = \intval(substr(hash('sha256', $this->salt . ':' . $subjectId), 0, 15), 16) % $this->totalWeight;

        // always stops at a variant: the bucket is below the sum of the weights
        foreach ($this->variants as $variant => $weight) {
            if ($bucket < $weight) {
                break;
            }

            $bucket -= $weight;
        }

        return $variant;
    }

    /**
     * Zero for a variant the experiment does not have.
     *
     * @return int<0, max>
     */
    public function weightOf(string $variant): int
    {
        return $this->variants[$variant] ?? 0;
    }

    /**
     * What a stored assignment keeps to notice that the salt has changed.
     *
     * @return non-empty-string
     */
    public function saltFingerprint(): string
    {
        return CanonicalJson::fingerprint($this->salt);
    }

    /**
     * @return non-empty-string
     */
    private static function requireName(string $name, string $kind, string $experiment): string
    {
        if (preg_match(self::NAME_PATTERN, $name) !== 1 || $name === '') {
            throw new InvalidExperimentException(sprintf(
                'Invalid %s name "%s" in experiment "%s": a lower-case letter, then letters, digits, "_" or "-", 64 at most',
                $kind,
                $name,
                $experiment,
            ));
        }

        return $name;
    }
}
