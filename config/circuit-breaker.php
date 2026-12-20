<?php

return [

    /*
    |--------------------------------------------------------------------------
    | State storage
    |--------------------------------------------------------------------------
    |
    | Circuit state lives in a cache store so it is shared across every process
    | and server. Use a centralised store (e.g. Redis) in production; the
    | array driver only protects one process; file locks coordinate processes
    | sharing the same filesystem. The driver must support atomic locks.
    |
    */

    'cache' => [
        'store' => env('CIRCUIT_BREAKER_CACHE'),
        'prefix' => 'circuit-breaker',
        'ttl' => 86400,
        'lock_seconds' => 10,
        'lock_wait_seconds' => 3,
    ],

    /*
    |--------------------------------------------------------------------------
    | Defaults
    |--------------------------------------------------------------------------
    |
    | failure_threshold — consecutive failures that trip the circuit open.
    | cooldown_seconds   — how long it stays open before a trial (half-open) call.
    | success_threshold  — successful trial calls needed to close it again.
    | probe_timeout_seconds — lease for one half-open trial; set above the
    |                         protected operation's timeout.
    | ignore             — Throwable classes that do not count as failures
    |                      (e.g. validation / 4xx responses), passed straight
    |                      through without affecting the circuit.
    |
    */

    'defaults' => [
        'failure_threshold' => 5,
        'cooldown_seconds' => 30,
        'success_threshold' => 1,
        'probe_timeout_seconds' => 30,
        'ignore' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Per-circuit overrides
    |--------------------------------------------------------------------------
    |
    | Tune individual circuits by name. Anything omitted falls back to the
    | defaults above.
    |
    |   'payments' => ['failure_threshold' => 3, 'cooldown_seconds' => 60],
    |
    */

    'circuits' => [
        //
    ],

];
