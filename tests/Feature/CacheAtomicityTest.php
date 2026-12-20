<?php

namespace Webrek\CircuitBreaker\Tests\Feature;

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\FileStore;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Filesystem\Filesystem;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use Webrek\CircuitBreaker\Circuit;
use Webrek\CircuitBreaker\CircuitState;
use Webrek\CircuitBreaker\Contracts\Store;
use Webrek\CircuitBreaker\Stores\CacheStore;
use Webrek\CircuitBreaker\Support\State;
use Webrek\CircuitBreaker\Tests\TestCase;

class CacheAtomicityTest extends TestCase
{
    private string $cacheDirectory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cacheDirectory = sys_get_temp_dir() . '/circuit-test-' . uniqid('', true);
        (new Filesystem)->makeDirectory($this->cacheDirectory, 0755, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->cacheDirectory);
        parent::tearDown();
    }

    private function cacheStore(int $wait = 3): CacheStore
    {
        return new CacheStore(new Repository(new FileStore(new Filesystem, $this->cacheDirectory)), 'test', 86400, 10, $wait);
    }

    public function test_lock_contention_never_runs_an_unprotected_operation(): void
    {
        $backend = new FileStore(new Filesystem, $this->cacheDirectory);
        $lock = $backend->lock('test:svc:lock', 10);
        $this->assertTrue($lock->get());
        $called = false;

        try {
            $circuit = new Circuit('svc', [], $this->cacheStore(wait: 0), $this->app['events']);
            $circuit->call(function () use (&$called): void {
                $called = true;
            });
            $this->fail('Expected the state lock to time out.');
        } catch (LockTimeoutException) {
            $this->assertFalse($called);
        } finally {
            $lock->release();
        }
    }

    public function test_cache_write_failure_does_not_admit_the_protected_operation(): void
    {
        $backend = new class extends ArrayStore
        {
            public function put($key, $value, $seconds): bool
            {
                return false;
            }
        };
        $store = new CacheStore(new Repository($backend), 'test', 86400);
        $circuit = new Circuit('svc', ['failure_threshold' => 1], $store, $this->app['events']);
        $called = false;

        try {
            $circuit->call(function () use (&$called): void {
                $called = true;
            });
            $this->fail('Expected persistence failure.');
        } catch (RuntimeException $e) {
            $this->assertSame('Could not persist circuit state.', $e->getMessage());
            $this->assertFalse($called);
        }
    }

    public function test_parallel_file_cache_workers_do_not_lose_failure_increments(): void
    {
        if (! function_exists('pcntl_fork')) {
            $this->markTestSkipped('This integration test needs pcntl on a Unix runner.');
        }

        $children = [];
        $workers = 4;
        $calls = 8;

        for ($worker = 0; $worker < $workers; $worker++) {
            $pid = pcntl_fork();

            if ($pid === -1) {
                throw new RuntimeException('Could not start the concurrency test worker.');
            }

            if ($pid === 0) {
                try {
                    $circuit = new Circuit('svc', ['failure_threshold' => $workers * $calls], $this->cacheStore(), $this->app['events']);

                    for ($attempt = 0; $attempt < $calls; $attempt++) {
                        try {
                            $circuit->call(function (): void {
                                usleep(1000);
                                throw new RuntimeException('dependency unavailable');
                            });
                        } catch (RuntimeException $e) {
                            if ($e->getMessage() !== 'dependency unavailable') {
                                throw $e;
                            }
                        }
                    }

                    exit(0);
                } catch (Throwable $e) {
                    file_put_contents($this->cacheDirectory . '/worker-error-' . getmypid(), $e->getMessage());
                    exit(1);
                }
            }

            $children[] = $pid;
        }

        foreach ($children as $pid) {
            pcntl_waitpid($pid, $status);
            $this->assertTrue(pcntl_wifexited($status));
            $this->assertSame(0, pcntl_wexitstatus($status));
        }

        $this->assertSame(CircuitState::Open, $this->cacheStore()->get('svc')->state);
    }

    public function test_legacy_custom_stores_fail_closed_until_they_implement_atomic_operations(): void
    {
        $store = new class implements Store
        {
            public function get(string $name): State
            {
                return new State;
            }

            public function save(string $name, State $state): void {}

            public function reset(string $name): void {}
        };

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('AtomicStore');

        new Circuit('svc', [], $store, $this->app['events']);
    }
}
