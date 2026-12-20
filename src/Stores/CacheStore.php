<?php

namespace Webrek\CircuitBreaker\Stores;

use Closure;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Webrek\CircuitBreaker\Contracts\AtomicStore;
use Webrek\CircuitBreaker\Support\State;

/**
 * Persists circuit state in a Laravel cache store, so the breaker is shared
 * across every process and server pointed at the same cache (e.g. Redis).
 */
class CacheStore implements AtomicStore
{
    public function __construct(
        private readonly Repository $cache,
        private readonly string $prefix,
        private readonly int $ttl,
        private readonly int $lockSeconds = 10,
        private readonly int $lockWaitSeconds = 3,
    ) {
        if ($ttl < 1 || $lockSeconds < 1 || $lockWaitSeconds < 0) {
            throw new InvalidArgumentException('Cache TTL and lock duration must be positive; lock wait must not be negative.');
        }
    }

    public function get(string $name): State
    {
        $raw = $this->cache->get($this->key($name));

        return is_array($raw) ? State::fromArray($raw) : new State;
    }

    public function save(string $name, State $state): void
    {
        if (! $this->cache->put($this->key($name), $state->toArray(), $this->ttl)) {
            throw new RuntimeException('Could not persist circuit state.');
        }
    }

    public function reset(string $name): void
    {
        $this->synchronized($name, fn () => $this->save($name, new State(generation: (string) Str::uuid())));
    }

    public function synchronized(string $name, Closure $operation): mixed
    {
        $store = $this->cache->getStore();

        if (! $store instanceof LockProvider) {
            throw new RuntimeException('The circuit cache driver must support atomic locks.');
        }

        return $store->lock($this->key($name) . ':lock', $this->lockSeconds)
            ->block($this->lockWaitSeconds, $operation);
    }

    private function key(string $name): string
    {
        return $this->prefix . ':' . $name;
    }
}
