<?php

namespace Webrek\CircuitBreaker\Tests\Feature;

use Illuminate\Support\Carbon;
use Webrek\CircuitBreaker\Circuit;
use Webrek\CircuitBreaker\CircuitState;
use Webrek\CircuitBreaker\Contracts\Store;
use Webrek\CircuitBreaker\Tests\TestCase;

/**
 * Exercises the built-in defaults a Circuit falls back to when its config omits
 * a key (failure_threshold 5, cooldown_seconds 30, success_threshold 1).
 */
class CircuitDefaultsTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_the_default_failure_threshold_is_five(): void
    {
        $circuit = $this->defaultsCircuit();

        $this->failTimes($circuit, 4);
        $this->assertSame(CircuitState::Closed, $circuit->state());

        $this->failTimes($circuit, 1);
        $this->assertSame(CircuitState::Open, $circuit->state());
    }

    public function test_the_default_cooldown_is_thirty_seconds(): void
    {
        Carbon::setTestNow('2026-06-16 12:00:00');

        $circuit = $this->defaultsCircuit();
        $this->failTimes($circuit, 5);

        Carbon::setTestNow(Carbon::now()->addSeconds(29));
        $this->assertFalse($circuit->available());

        Carbon::setTestNow(Carbon::now()->addSecond()); // exactly 30s
        $this->assertTrue($circuit->available());
    }

    private function defaultsCircuit(): Circuit
    {
        return new Circuit('defaults', [], $this->app->make(Store::class), $this->app['events']);
    }
}
