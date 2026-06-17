<?php

namespace Webrek\CircuitBreaker\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \Webrek\CircuitBreaker\Circuit for(string $name)
 *
 * @see \Webrek\CircuitBreaker\CircuitBreaker
 */
class CircuitBreaker extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'circuit-breaker';
    }
}
