<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Event;

/**
 * Message types of contract v1. The version is part of the type: an event with
 * a new field is a new type with its own route, and the old route stays until
 * the queue has no messages of it.
 *
 * @api
 */
enum EventType: string
{
    case Exposure = 'ab.exposure.v1';
    case Conversion = 'ab.conversion.v1';
    case Refund = 'ab.refund.v1';
}
