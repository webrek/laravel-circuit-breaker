<?php

namespace Webrek\CircuitBreaker\Contracts;

use Closure;

/** Serializes the short read/modify/write operations for one circuit name. */
interface AtomicStore extends Store
{
    /**
     * The callback must not execute the protected application operation.
     *
     * @template T
     *
     * @param  Closure(): T  $operation
     * @return T
     */
    public function synchronized(string $name, Closure $operation): mixed;
}
