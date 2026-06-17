<?php

namespace Webrek\CircuitBreaker\Contracts;

use Webrek\CircuitBreaker\Support\State;

interface Store
{
    public function get(string $name): State;

    public function save(string $name, State $state): void;

    public function reset(string $name): void;
}
