<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Exception;

/**
 * A forced variant the experiment does not have.
 *
 * @api
 */
final class UnknownVariantException extends \InvalidArgumentException {}
