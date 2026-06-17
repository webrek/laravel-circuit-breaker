<?php

namespace Webrek\CircuitBreaker;

use Illuminate\Contracts\Events\Dispatcher;
use Webrek\CircuitBreaker\Contracts\Store;

class CircuitBreaker
{
    /** @var array<string, Circuit> */
    private array $circuits = [];

    /**
     * @param  array<string, mixed>  $defaults
     * @param  array<string, array<string, mixed>>  $overrides
     */
    public function __construct(
        private readonly Store $store,
        private readonly Dispatcher $events,
        private readonly array $defaults,
        private readonly array $overrides,
    ) {}

    public function for(string $name): Circuit
    {
        return $this->circuits[$name] ??= new Circuit(
            $name,
            array_merge($this->defaults, $this->overrides[$name] ?? []),
            $this->store,
            $this->events,
        );
    }
}
