<?php

namespace Webrek\CircuitBreaker\Events;

/**
 * Fired when a circuit recovers and resumes letting calls through.
 */
class CircuitClosed
{
    public function __construct(
        public readonly string $circuit,
    ) {}
}
