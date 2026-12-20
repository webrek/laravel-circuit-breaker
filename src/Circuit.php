<?php

namespace Webrek\CircuitBreaker;

use Closure;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;
use Webrek\CircuitBreaker\Contracts\AtomicStore;
use Webrek\CircuitBreaker\Contracts\Store;
use Webrek\CircuitBreaker\Events\CircuitClosed;
use Webrek\CircuitBreaker\Events\CircuitHalfOpened;
use Webrek\CircuitBreaker\Events\CircuitOpened;
use Webrek\CircuitBreaker\Exceptions\CircuitOpenException;
use Webrek\CircuitBreaker\Support\Permit;
use Webrek\CircuitBreaker\Support\State;

class Circuit
{
    private readonly int $failureThreshold;

    private readonly int $cooldownSeconds;

    private readonly int $successThreshold;

    private readonly int $probeTimeoutSeconds;

    private readonly AtomicStore $atomicStore;

    /** @var list<class-string<Throwable>> */
    private readonly array $ignore;

    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        private readonly string $name,
        array $config,
        private readonly Store $store,
        private readonly Dispatcher $events,
    ) {
        $this->failureThreshold = (int) ($config['failure_threshold'] ?? 5);
        $this->cooldownSeconds = (int) ($config['cooldown_seconds'] ?? 30);
        $this->successThreshold = (int) ($config['success_threshold'] ?? 1);
        $this->ignore = $config['ignore'] ?? [];
        $this->probeTimeoutSeconds = (int) ($config['probe_timeout_seconds'] ?? 30);

        if (! $store instanceof AtomicStore) {
            throw new InvalidArgumentException('Circuit stores must implement AtomicStore to serialize state changes.');
        }

        if ($this->failureThreshold < 1 || $this->successThreshold < 1 || $this->cooldownSeconds < 0 || $this->probeTimeoutSeconds < 1) {
            throw new InvalidArgumentException('Thresholds and probe timeout must be positive; cooldown must not be negative.');
        }

        $this->atomicStore = $store;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function state(): CircuitState
    {
        return $this->store->get($this->name)->state;
    }

    /**
     * Whether a call would be let through right now, without mutating state.
     */
    public function available(): bool
    {
        $state = $this->store->get($this->name);

        return match ($state->state) {
            CircuitState::Closed => true,
            CircuitState::HalfOpen => $this->probeAvailable($state),
            CircuitState::Open => $this->cooldownElapsed($state),
        };
    }

    /**
     * Run $operation through the circuit. When the circuit is open the call is
     * short-circuited: $fallback is returned if given, otherwise a
     * CircuitOpenException is thrown.
     *
     * @template TValue
     *
     * @param  Closure(): TValue  $operation
     * @param  (Closure(Throwable): TValue)|null  $fallback
     * @return TValue
     */
    public function call(Closure $operation, ?Closure $fallback = null): mixed
    {
        $permit = $this->acquirePermit();

        if ($permit === null) {
            $exception = CircuitOpenException::for($this->name);

            if ($fallback !== null) {
                return $fallback($exception);
            }

            throw $exception;
        }

        try {
            $result = $operation();
        } catch (Throwable $exception) {
            if ($this->shouldIgnore($exception)) {
                $this->releaseProbe($permit);

                throw $exception;
            }

            $this->recordFailure($permit);

            if ($fallback !== null) {
                return $fallback($exception);
            }

            throw $exception;
        }

        $this->recordSuccess($permit);

        return $result;
    }

    public function reset(): void
    {
        $this->atomicStore->synchronized($this->name, fn () => $this->store->save(
            $this->name, new State(generation: (string) Str::uuid()),
        ));
    }

    private function acquirePermit(): ?Permit
    {
        [$permit, $event] = $this->atomicStore->synchronized($this->name, function (): array {
            $state = $this->store->get($this->name);
            $generation = $state->generation !== '' ? $state->generation : (string) Str::uuid();

            if ($state->state === CircuitState::Closed) {
                if ($state->generation === '') {
                    $this->store->save($this->name, new State(CircuitState::Closed, $state->failures, generation: $generation));
                }

                return [new Permit($generation), null];
            }

            if ($state->state === CircuitState::Open && ! $this->cooldownElapsed($state)) {
                return [null, null];
            }

            if ($state->state === CircuitState::HalfOpen && ! $this->probeAvailable($state)) {
                return [null, null];
            }

            $probeToken = (string) Str::uuid();
            $this->store->save($this->name, new State(
                CircuitState::HalfOpen, 0, $state->successes, $state->openedAt,
                $generation, $probeToken, Carbon::now()->getTimestamp() + $this->probeTimeoutSeconds,
            ));

            return [new Permit($generation, $probeToken),
                $state->state === CircuitState::Open ? new CircuitHalfOpened($this->name) : null];
        });

        if ($event !== null) {
            $this->events->dispatch($event);
        }

        return $permit;
    }

    private function recordFailure(Permit $permit): void
    {
        $event = $this->atomicStore->synchronized($this->name, function () use ($permit): ?CircuitOpened {
            $state = $this->store->get($this->name);

            if (! $this->owns($state, $permit)) {
                return null;
            }

            if ($state->state === CircuitState::HalfOpen || $state->failures + 1 >= $this->failureThreshold) {
                $this->store->save($this->name, new State(
                    CircuitState::Open, openedAt: Carbon::now()->getTimestamp(), generation: (string) Str::uuid(),
                ));

                return new CircuitOpened($this->name);
            }

            $this->store->save($this->name, new State(CircuitState::Closed, $state->failures + 1, generation: $state->generation));

            return null;
        });

        if ($event !== null) {
            $this->events->dispatch($event);
        }
    }

    private function recordSuccess(Permit $permit): void
    {
        $event = $this->atomicStore->synchronized($this->name, function () use ($permit): ?CircuitClosed {
            $state = $this->store->get($this->name);

            if (! $this->owns($state, $permit)) {
                return null;
            }

            if ($state->state === CircuitState::HalfOpen) {
                $successes = $state->successes + 1;

                if ($successes >= $this->successThreshold) {
                    $this->store->save($this->name, new State(generation: (string) Str::uuid()));

                    return new CircuitClosed($this->name);
                }

                $this->store->save($this->name, new State(
                    CircuitState::HalfOpen, 0, $successes, $state->openedAt, $state->generation,
                ));
            } elseif ($state->failures !== 0) {
                $this->store->save($this->name, new State(generation: $state->generation));
            }

            return null;
        });

        if ($event !== null) {
            $this->events->dispatch($event);
        }
    }

    private function releaseProbe(Permit $permit): void
    {
        if ($permit->probeToken === null) {
            return;
        }

        $this->atomicStore->synchronized($this->name, function () use ($permit): void {
            $state = $this->store->get($this->name);

            if ($this->owns($state, $permit)) {
                $this->store->save($this->name, new State(
                    CircuitState::HalfOpen, 0, $state->successes, $state->openedAt, $state->generation,
                ));
            }
        });
    }

    private function owns(State $state, Permit $permit): bool
    {
        return $state->generation === $permit->generation
            && (($state->state === CircuitState::Closed && $permit->probeToken === null)
                || ($state->state === CircuitState::HalfOpen && $permit->probeToken !== null
                    && $state->probeToken === $permit->probeToken));
    }

    private function probeAvailable(State $state): bool
    {
        return $state->probeToken === null || $state->probeExpiresAt === null
            || $state->probeExpiresAt <= Carbon::now()->getTimestamp();
    }

    private function cooldownElapsed(State $state): bool
    {
        return $state->openedAt === null
            || (Carbon::now()->getTimestamp() - $state->openedAt) >= $this->cooldownSeconds;
    }

    private function shouldIgnore(Throwable $exception): bool
    {
        foreach ($this->ignore as $class) {
            if ($exception instanceof $class) {
                return true;
            }
        }

        return false;
    }
}
