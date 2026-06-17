<?php

namespace Webrek\CircuitBreaker;

enum CircuitState: string
{
    /** Calls pass through; failures are counted. */
    case Closed = 'closed';

    /** Calls are short-circuited until the cooldown elapses. */
    case Open = 'open';

    /** A trial window: a few calls are let through to test recovery. */
    case HalfOpen = 'half_open';
}
