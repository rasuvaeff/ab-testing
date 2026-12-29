<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting;

/**
 * Why the subject got this variant.
 *
 * @api
 */
enum DecisionReason: string
{
    /** The experiment is on, targeting matches, the variant was drawn. The only reason a report counts. */
    case Assigned = 'assigned';

    /** An explicit override, such as QA. */
    case Forced = 'forced';

    /** The experiment is switched off. */
    case FallbackDisabled = 'fallback_disabled';

    /** Targeting does not match the context. */
    case FallbackTargetingMismatch = 'fallback_targeting_mismatch';

    /** There is nobody to remember, such as a visitor who did not allow cookies. Never recorded. */
    case FallbackNoSubject = 'fallback_no_subject';

    public function isFallback(): bool
    {
        return $this !== self::Assigned && $this !== self::Forced;
    }
}
