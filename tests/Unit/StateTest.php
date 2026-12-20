<?php

namespace Webrek\CircuitBreaker\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Webrek\CircuitBreaker\CircuitState;
use Webrek\CircuitBreaker\Support\State;

class StateTest extends TestCase
{
    public function test_a_fresh_state_is_closed(): void
    {
        $state = new State;

        $this->assertSame(CircuitState::Closed, $state->state);
        $this->assertSame(0, $state->failures);
        $this->assertSame(0, $state->successes);
        $this->assertNull($state->openedAt);
    }

    public function test_it_round_trips_through_an_array(): void
    {
        $state = new State(CircuitState::Open, failures: 3, successes: 1, openedAt: 1750000000);

        $restored = State::fromArray($state->toArray());

        $this->assertSame(CircuitState::Open, $restored->state);
        $this->assertSame(3, $restored->failures);
        $this->assertSame(1, $restored->successes);
        $this->assertSame(1750000000, $restored->openedAt);
    }

    public function test_it_fills_defaults_from_a_partial_array(): void
    {
        $restored = State::fromArray([]);

        $this->assertSame(CircuitState::Closed, $restored->state);
        $this->assertSame(0, $restored->failures);
        $this->assertSame(0, $restored->successes);
        $this->assertNull($restored->openedAt);
    }

    public function test_generation_and_probe_ownership_round_trip(): void
    {
        $state = new State(CircuitState::HalfOpen, successes: 1, generation: 'generation-2',
            probeToken: 'probe-3', probeExpiresAt: 1750000100);
        $restored = State::fromArray($state->toArray());

        $this->assertSame('generation-2', $restored->generation);
        $this->assertSame('probe-3', $restored->probeToken);
        $this->assertSame(1750000100, $restored->probeExpiresAt);
        $this->assertSame('', State::fromArray(['state' => 'open'])->generation);
    }
}
