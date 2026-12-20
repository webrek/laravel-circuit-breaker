# Laravel Circuit Breaker

[![Latest Version on Packagist](https://img.shields.io/packagist/v/webrek/laravel-circuit-breaker.svg?style=flat-square)](https://packagist.org/packages/webrek/laravel-circuit-breaker)
[![Total Downloads](https://img.shields.io/packagist/dt/webrek/laravel-circuit-breaker.svg?style=flat-square)](https://packagist.org/packages/webrek/laravel-circuit-breaker)
[![Tests](https://img.shields.io/github/actions/workflow/status/webrek/laravel-circuit-breaker/tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/webrek/laravel-circuit-breaker/actions/workflows/tests.yml)
[![PHP Version](https://img.shields.io/packagist/php-v/webrek/laravel-circuit-breaker.svg?style=flat-square)](https://php.net)
[![License](https://img.shields.io/packagist/l/webrek/laravel-circuit-breaker.svg?style=flat-square)](LICENSE)

Stop a failing dependency from dragging your app down with it. Wrap calls to an
external service in a *circuit breaker*: after enough failures it **trips open**
and fails fast — so requests stop piling up on a downed endpoint — then probes
for recovery and closes itself once the service is healthy again.

## Why

When a downstream service (a payment gateway, a partner API, a webhook endpoint)
gets slow or goes down, every request to it hangs until it times out. Those
requests pile up, exhaust your workers and connection pool, and **their outage
becomes yours**: a cascading failure. A circuit breaker watches for failures
and, once they cross a threshold, cuts off subsequent calls during a cooldown so
your app keeps responding while the dependency recovers.

```php
use Webrek\CircuitBreaker\Facades\CircuitBreaker;

$response = CircuitBreaker::for('payments')->call(
    fn () => Http::timeout(3)->post($url, $payload)->throw(),
    fallback: fn () => null,   // returned while the circuit is open
);
```

## Installation

```bash
composer require webrek/laravel-circuit-breaker
```

Optionally publish the config:

```bash
php artisan vendor:publish --tag=circuit-breaker-config
```

State is stored in the cache. In production, point it at a centralized store
(Redis) so the breaker is shared across every process and server: the array and
file drivers only protect a single process.

## How it works

A circuit moves between three states:

- **Closed** — calls pass through. Each consecutive failure is counted; once it
  reaches `failure_threshold`, the circuit **trips open**.
- **Open** — calls are cut off immediately (*fallback* or `CircuitOpenException`)
  without touching the dependency. After `cooldown_seconds`, the next call is
  allowed as a trial: **half-open**.
- **Half-open** — trial calls are let through. `success_threshold` consecutive
  successes close the circuit; a single failure trips it open again.

## Usage

### With a fallback

When a fallback is provided, an open circuit (or a failing call) returns it
instead of throwing. The fallback receives the `Throwable`:

```php
$rate = CircuitBreaker::for('fx-api')->call(
    fn () => $this->fetchLiveRate(),
    fallback: fn (\Throwable $e) => $this->lastKnownRate(),
);
```

### Without a fallback

Omit it and the breaker rethrows the underlying exception — or throws
`CircuitOpenException` while open — for you to handle yourself:

```php
use Webrek\CircuitBreaker\Exceptions\CircuitOpenException;

try {
    CircuitBreaker::for('payments')->call(fn () => $gateway->charge($order));
} catch (CircuitOpenException $e) {
    return back()->withErrors('Payments are temporarily unavailable.');
}
```

### Not every exception is a failure

A `422` from a validation error means *your* request was wrong, not that the
service is down: it shouldn't open the breaker. List those exceptions under
`ignore` and they pass through without affecting the circuit:

```php
// config/circuit-breaker.php
'defaults' => [
    'ignore' => [
        Illuminate\Http\Client\RequestException::class, // only if you treat 4xx as a caller error
    ],
],
```

### Pairs with the outbox

The relay in [webrek/laravel-outbox](https://github.com/webrek/laravel-outbox)
can deliver through a breaker so it stops retrying against an already-downed
endpoint, and resumes automatically once it recovers.

## Observability & operations

Lifecycle events let you alert on state changes:

| Event | When |
| --- | --- |
| `CircuitOpened` | A circuit tripped open. |
| `CircuitHalfOpened` | An open circuit started a recovery trial. |
| `CircuitClosed` | A circuit recovered. |

Force a circuit closed by hand:

```bash
php artisan circuit-breaker:reset payments
```

Inspect state in code with `CircuitBreaker::for('payments')->state()` and
`->available()`.

## Configuration

```php
return [
    'cache' => [
        'store' => env('CIRCUIT_BREAKER_CACHE'),   // null = default; use Redis in production
        'prefix' => 'circuit-breaker',
        'ttl' => 86400,
    ],
    'defaults' => [
        'failure_threshold' => 5,    // consecutive failures that open the circuit
        'cooldown_seconds' => 30,    // open → half-open after this
        'success_threshold' => 1,    // trial successes needed to close
        'ignore' => [],              // exceptions that don't count as failures
    ],
    'circuits' => [
        'payments' => ['failure_threshold' => 3, 'cooldown_seconds' => 60],
    ],
];
```

## Requirements

| Component | Version |
| --------- | ------- |
| PHP | 8.2+ |
| Laravel | 12.x / 13.x |
| Cache | A shared store (Redis) in production |

## Concurrency and upgrading

State updates now run under a per-circuit atomic cache lock. The application
operation and event listeners run outside that short critical section. All
workers for a circuit must use the same lock-capable cache and prefix. Redis is
appropriate across servers; a file cache coordinates workers sharing its
filesystem, while an array cache is process-local. A lock timeout propagates
without calling the protected operation.

Each admitted call carries a generation. Opening, closing or resetting the
circuit invalidates results from older generations, so a delayed failure cannot
close a newer open circuit and a delayed success cannot clear newer failures.
Half-open recovery grants one active probe lease. The next probe is admitted
after that lease is released or `probe_timeout_seconds` expires; results from a
replaced probe are ignored. Set this timeout above your operation's timeout.
Expiry permits recovery after a dead worker and cannot cancel an external call
that is still running. `success_threshold` counts successful sequential probes.
Ignored exceptions release a probe without counting it as a success or failure.

**Deployment:** stop/restart all old workers together when upgrading. Existing
cache state is readable, but old workers do not honor generations or state locks
and must not share a circuit with the new implementation. Configure
`cache.lock_seconds` (default 10) above the worst expected duration of the short
cache read/write section and `cache.lock_wait_seconds` (default 3) for contention.
Keep the state TTL longer than cooldown/probe periods and normal operation times.

**Custom stores:** the existing `Store` interface remains available, but a store
passed to `Circuit` must now also implement `Contracts\AtomicStore` and provide
`synchronized(string $name, Closure $operation): mixed`. It must serialize the
callback across every worker sharing the store. Legacy custom stores are rejected
with a clear exception instead of silently running unsafe read/modify/write
operations. The bundled `CacheStore` implements this contract using Laravel's
`LockProvider`. Review this integration change before upgrading custom drivers.

## Testing

```bash
composer install
composer test
```

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md).

## Security

Please review the [security policy](SECURITY.md) before reporting a vulnerability.

## License

Released under the [MIT License](LICENSE).
