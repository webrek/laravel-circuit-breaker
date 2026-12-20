<?php

namespace Webrek\CircuitBreaker\Support;

/** Identifies the circuit generation and, for a trial, the admitted probe. */
final class Permit
{
    public function __construct(
        public readonly string $generation,
        public readonly ?string $probeToken = null,
    ) {}
}
