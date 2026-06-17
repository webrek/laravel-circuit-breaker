<?php

namespace Webrek\CircuitBreaker\Tests;

use Closure;
use Orchestra\Testbench\TestCase as Orchestra;
use RuntimeException;
use Throwable;
use Webrek\CircuitBreaker\Circuit;
use Webrek\CircuitBreaker\CircuitBreakerServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [
            CircuitBreakerServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('cache.default', 'array');
        $app['config']->set('circuit-breaker.defaults', [
            'failure_threshold' => 2,
            'cooldown_seconds' => 30,
            'success_threshold' => 1,
            'ignore' => [],
        ]);
    }

    /**
     * Resolve a circuit, optionally overriding its config. Rebuilds the manager
     * so the latest config (and the active event dispatcher) is picked up.
     *
     * @param  array<string, mixed>  $config
     */
    protected function circuit(string $name, array $config = []): Circuit
    {
        if ($config !== []) {
            $this->app['config']->set("circuit-breaker.circuits.{$name}", $config);
        }

        $this->app->forgetInstance('circuit-breaker');

        return $this->app->make('circuit-breaker')->for($name);
    }

    protected function failTimes(Circuit $circuit, int $times): void
    {
        foreach (range(1, $times) as $i) {
            $this->swallow(fn () => $circuit->call(fn () => throw new RuntimeException("fail {$i}")));
        }
    }

    protected function swallow(Closure $callback): void
    {
        try {
            $callback();
        } catch (Throwable) {
            // intentionally ignored
        }
    }
}
