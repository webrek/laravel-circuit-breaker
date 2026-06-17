<?php

namespace Webrek\CircuitBreaker\Support;

use Webrek\CircuitBreaker\CircuitState;

/**
 * Immutable snapshot of a circuit's persisted state.
 */
class State
{
    public function __construct(
        public readonly CircuitState $state = CircuitState::Closed,
        public readonly int $failures = 0,
        public readonly int $successes = 0,
        public readonly ?int $openedAt = null,
    ) {}

    /**
     * @return array{state: string, failures: int, successes: int, opened_at: int|null}
     */
    public function toArray(): array
    {
        return [
            'state' => $this->state->value,
            'failures' => $this->failures,
            'successes' => $this->successes,
            'opened_at' => $this->openedAt,
        ];
    }

    /**
     * @param  array{state?: string, failures?: int, successes?: int, opened_at?: int|null}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            CircuitState::from($data['state'] ?? CircuitState::Closed->value),
            (int) ($data['failures'] ?? 0),
            (int) ($data['successes'] ?? 0),
            isset($data['opened_at']) ? (int) $data['opened_at'] : null,
        );
    }
}
