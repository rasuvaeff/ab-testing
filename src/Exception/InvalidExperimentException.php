<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Exception;

/**
 * An experiment definition that cannot be run.
 *
 * @api
 */
final class InvalidExperimentException extends \InvalidArgumentException {}
