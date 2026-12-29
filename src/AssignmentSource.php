<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting;

/**
 * Where the variant came from. A report needs the difference between the last
 * two: a subject carried over from an earlier allocation was not drawn with
 * the current weights and does not take part in the current comparison.
 *
 * @api
 */
enum AssignmentSource: string
{
    /** Drawn during this request. */
    case Computed = 'computed';

    /** Read from an {@see AssignmentStore}; drawn in the current allocation. */
    case Store = 'store';

    /** Read from an {@see AssignmentStore}; drawn in an earlier allocation and kept. */
    case CarriedOver = 'carried_over';
}
