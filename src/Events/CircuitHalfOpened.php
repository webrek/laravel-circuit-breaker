<?php

namespace Webrek\CircuitBreaker\Events;

/**
 * Fired when an open circuit's cooldown elapses and it lets a trial call through.
 */
class CircuitHalfOpened
{
    public function __construct(
        public readonly string $circuit,
    ) {}
}
