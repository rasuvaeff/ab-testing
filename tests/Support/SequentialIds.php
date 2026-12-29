<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Tests\Support;

use Rasuvaeff\AbTesting\Event\EventIdGenerator;

final class SequentialIds implements EventIdGenerator
{
    private int $issued = 0;

    #[\Override]
    public function generate(): string
    {
        return 'id-' . ++$this->issued;
    }
}
