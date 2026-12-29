<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Exception;

/**
 * No experiment with this name. Use `tryAssign()` where an experiment may
 * have been removed while the page still asks for it.
 *
 * @api
 */
final class UnknownExperimentException extends \InvalidArgumentException {}
