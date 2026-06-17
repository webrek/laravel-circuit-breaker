<?php

namespace Webrek\CircuitBreaker\Events;

/**
 * Fired when a circuit trips open and starts short-circuiting calls.
 */
class CircuitOpened
{
    public function __construct(
        public readonly string $circuit,
    ) {}
}
