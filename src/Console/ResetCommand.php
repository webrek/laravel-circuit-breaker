<?php

namespace Webrek\CircuitBreaker\Console;

use Illuminate\Console\Command;
use Webrek\CircuitBreaker\CircuitBreaker;

class ResetCommand extends Command
{
    protected $signature = 'circuit-breaker:reset {name : The circuit to close and clear}';

    protected $description = 'Force a circuit back to closed and clear its counters';

    public function handle(CircuitBreaker $breaker): int
    {
        $name = (string) $this->argument('name');

        $breaker->for($name)->reset();

        $this->info("Reset the [{$name}] circuit.");

        return self::SUCCESS;
    }
}
