<?php

namespace Webrek\CircuitBreaker\Stores;

use Illuminate\Contracts\Cache\Repository;
use Webrek\CircuitBreaker\Contracts\Store;
use Webrek\CircuitBreaker\Support\State;

/**
 * Persists circuit state in a Laravel cache store, so the breaker is shared
 * across every process and server pointed at the same cache (e.g. Redis).
 */
class CacheStore implements Store
{
    public function __construct(
        private readonly Repository $cache,
        private readonly string $prefix,
        private readonly int $ttl,
    ) {}

    public function get(string $name): State
    {
        $raw = $this->cache->get($this->key($name));

        return is_array($raw) ? State::fromArray($raw) : new State;
    }

    public function save(string $name, State $state): void
    {
        $this->cache->put($this->key($name), $state->toArray(), $this->ttl);
    }

    public function reset(string $name): void
    {
        $this->cache->forget($this->key($name));
    }

    private function key(string $name): string
    {
        return $this->prefix . ':' . $name;
    }
}
