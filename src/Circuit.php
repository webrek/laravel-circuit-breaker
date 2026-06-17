<?php

namespace Webrek\CircuitBreaker;

use Closure;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Carbon;
use Throwable;
use Webrek\CircuitBreaker\Contracts\Store;
use Webrek\CircuitBreaker\Events\CircuitClosed;
use Webrek\CircuitBreaker\Events\CircuitHalfOpened;
use Webrek\CircuitBreaker\Events\CircuitOpened;
use Webrek\CircuitBreaker\Exceptions\CircuitOpenException;
use Webrek\CircuitBreaker\Support\State;

class Circuit
{
    private readonly int $failureThreshold;

    private readonly int $cooldownSeconds;

    private readonly int $successThreshold;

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
            CircuitState::Closed, CircuitState::HalfOpen => true,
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
        if (! $this->allowsRequest()) {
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
                throw $exception;
            }

            $this->recordFailure();

            if ($fallback !== null) {
                return $fallback($exception);
            }

            throw $exception;
        }

        $this->recordSuccess();

        return $result;
    }

    public function reset(): void
    {
        $this->store->reset($this->name);
    }

    private function allowsRequest(): bool
    {
        $state = $this->store->get($this->name);

        if ($state->state !== CircuitState::Open) {
            return true;
        }

        if (! $this->cooldownElapsed($state)) {
            return false;
        }

        $this->store->save($this->name, new State(CircuitState::HalfOpen));
        $this->events->dispatch(new CircuitHalfOpened($this->name));

        return true;
    }

    private function recordFailure(): void
    {
        $state = $this->store->get($this->name);

        if ($state->state === CircuitState::HalfOpen) {
            $this->trip();

            return;
        }

        $failures = $state->failures + 1;

        if ($failures >= $this->failureThreshold) {
            $this->trip();

            return;
        }

        $this->store->save($this->name, new State(CircuitState::Closed, $failures));
    }

    private function recordSuccess(): void
    {
        $state = $this->store->get($this->name);

        if ($state->state === CircuitState::HalfOpen) {
            $successes = $state->successes + 1;

            if ($successes >= $this->successThreshold) {
                $this->store->save($this->name, new State(CircuitState::Closed));
                $this->events->dispatch(new CircuitClosed($this->name));

                return;
            }

            $this->store->save($this->name, new State(CircuitState::HalfOpen, 0, $successes, $state->openedAt));

            return;
        }

        if ($state->failures !== 0) {
            $this->store->save($this->name, new State(CircuitState::Closed));
        }
    }

    private function trip(): void
    {
        $this->store->save($this->name, new State(CircuitState::Open, 0, 0, Carbon::now()->getTimestamp()));
        $this->events->dispatch(new CircuitOpened($this->name));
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
