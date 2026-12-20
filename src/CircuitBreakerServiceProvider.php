<?php

namespace Webrek\CircuitBreaker;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Webrek\CircuitBreaker\Console\ResetCommand;
use Webrek\CircuitBreaker\Contracts\Store;
use Webrek\CircuitBreaker\Stores\CacheStore;

class CircuitBreakerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/circuit-breaker.php', 'circuit-breaker');

        $this->app->bind(Store::class, function (Application $app): Store {
            $config = $app['config']->get('circuit-breaker.cache');

            return new CacheStore(
                $app['cache']->store($config['store'] ?? null),
                $config['prefix'] ?? 'circuit-breaker',
                (int) ($config['ttl'] ?? 86400),
                (int) ($config['lock_seconds'] ?? 10),
                (int) ($config['lock_wait_seconds'] ?? 3),
            );
        });

        $this->app->singleton('circuit-breaker', function (Application $app): CircuitBreaker {
            $config = $app['config']->get('circuit-breaker');

            return new CircuitBreaker(
                $app->make(Store::class),
                $app['events'],
                $config['defaults'] ?? [],
                $config['circuits'] ?? [],
            );
        });

        $this->app->alias('circuit-breaker', CircuitBreaker::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/circuit-breaker.php' => $this->app->configPath('circuit-breaker.php'),
            ], 'circuit-breaker-config');

            $this->commands([
                ResetCommand::class,
            ]);
        }
    }
}
