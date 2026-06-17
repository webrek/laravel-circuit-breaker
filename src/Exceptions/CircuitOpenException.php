<?php

namespace Webrek\CircuitBreaker\Exceptions;

use RuntimeException;

class CircuitOpenException extends RuntimeException
{
    public static function for(string $name): self
    {
        return new self("The [{$name}] circuit is open.");
    }
}
