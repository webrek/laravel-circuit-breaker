<?php

namespace Webrek\CircuitBreaker\Tests\Feature;

use RuntimeException;
use Webrek\CircuitBreaker\CircuitState;
use Webrek\CircuitBreaker\Tests\TestCase;

class ResetCommandTest extends TestCase
{
    public function test_it_forces_a_circuit_back_to_closed(): void
    {
        $circuit = $this->circuit('payments');

        foreach (range(1, 2) as $i) {
            try {
                $circuit->call(fn () => throw new RuntimeException('down'));
            } catch (RuntimeException) {
                // expected
            }
        }

        $this->assertSame(CircuitState::Open, $circuit->state());

        $this->artisan('circuit-breaker:reset', ['name' => 'payments'])
            ->expectsOutputToContain('Reset the [payments] circuit.')
            ->assertExitCode(0);

        $this->assertSame(CircuitState::Closed, $this->circuit('payments')->state());
    }
}
