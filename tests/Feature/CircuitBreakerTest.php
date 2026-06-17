<?php

namespace Webrek\CircuitBreaker\Tests\Feature;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use InvalidArgumentException;
use RuntimeException;
use Webrek\CircuitBreaker\CircuitState;
use Webrek\CircuitBreaker\Events\CircuitClosed;
use Webrek\CircuitBreaker\Events\CircuitHalfOpened;
use Webrek\CircuitBreaker\Events\CircuitOpened;
use Webrek\CircuitBreaker\Exceptions\CircuitOpenException;
use Webrek\CircuitBreaker\Facades\CircuitBreaker;
use Webrek\CircuitBreaker\Tests\TestCase;

class CircuitBreakerTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_a_closed_circuit_returns_the_result(): void
    {
        $this->assertSame('ok', $this->circuit('svc')->call(fn (): string => 'ok'));
    }

    public function test_it_trips_open_after_the_failure_threshold(): void
    {
        Event::fake([CircuitOpened::class]);

        $circuit = $this->circuit('svc'); // threshold 2

        $this->failTimes($circuit, 2);

        $this->assertSame(CircuitState::Open, $circuit->state());
        Event::assertDispatched(CircuitOpened::class);

        // While open the operation is never invoked.
        $called = 0;
        try {
            $circuit->call(function () use (&$called) {
                $called++;
            });
            $this->fail('Expected CircuitOpenException.');
        } catch (CircuitOpenException) {
            // expected
        }

        $this->assertSame(0, $called);
    }

    public function test_an_open_circuit_returns_the_fallback(): void
    {
        $circuit = $this->circuit('svc');
        $this->failTimes($circuit, 2);

        $result = $circuit->call(fn (): string => 'live', fallback: fn (): string => 'fallback');

        $this->assertSame('fallback', $result);
    }

    public function test_the_fallback_receives_the_thrown_exception(): void
    {
        $circuit = $this->circuit('svc', ['failure_threshold' => 5]);

        $captured = null;
        $result = $circuit->call(
            fn () => throw new RuntimeException('boom'),
            fallback: function (\Throwable $e) use (&$captured): string {
                $captured = $e;

                return 'fb';
            },
        );

        $this->assertSame('fb', $result);
        $this->assertInstanceOf(RuntimeException::class, $captured);
    }

    public function test_a_success_resets_the_failure_count(): void
    {
        $circuit = $this->circuit('svc', ['failure_threshold' => 3]);

        $this->swallow(fn () => $circuit->call(fn () => throw new RuntimeException('1')));
        $circuit->call(fn (): string => 'recovered');                  // resets failures
        $this->swallow(fn () => $circuit->call(fn () => throw new RuntimeException('2')));
        $this->swallow(fn () => $circuit->call(fn () => throw new RuntimeException('3')));

        $this->assertSame(CircuitState::Closed, $circuit->state());
    }

    public function test_it_recovers_through_half_open_to_closed(): void
    {
        Carbon::setTestNow('2026-06-16 12:00:00');
        Event::fake([CircuitHalfOpened::class, CircuitClosed::class]);

        $circuit = $this->circuit('svc'); // cooldown 30, success_threshold 1
        $this->failTimes($circuit, 2);

        Carbon::setTestNow(Carbon::now()->addSeconds(31));

        $this->assertSame('back', $circuit->call(fn (): string => 'back'));
        $this->assertSame(CircuitState::Closed, $circuit->state());

        Event::assertDispatched(CircuitHalfOpened::class);
        Event::assertDispatched(CircuitClosed::class);
    }

    public function test_a_failing_trial_reopens_the_circuit(): void
    {
        Carbon::setTestNow('2026-06-16 12:00:00');

        $circuit = $this->circuit('svc');
        $this->failTimes($circuit, 2);

        Carbon::setTestNow(Carbon::now()->addSeconds(31));

        $this->swallow(fn () => $circuit->call(fn () => throw new RuntimeException('still down')));

        $this->assertSame(CircuitState::Open, $circuit->state());
    }

    public function test_it_stays_open_during_the_cooldown(): void
    {
        Carbon::setTestNow('2026-06-16 12:00:00');

        $circuit = $this->circuit('svc');
        $this->failTimes($circuit, 2);

        Carbon::setTestNow(Carbon::now()->addSeconds(10)); // still within cooldown

        $this->assertFalse($circuit->available());

        $called = 0;
        $this->swallow(function () use ($circuit, &$called) {
            $circuit->call(function () use (&$called) {
                $called++;
            });
        });

        $this->assertSame(0, $called);
    }

    public function test_ignored_exceptions_do_not_count_as_failures(): void
    {
        $circuit = $this->circuit('svc', ['ignore' => [InvalidArgumentException::class]]);

        foreach (range(1, 5) as $i) {
            $this->swallow(fn () => $circuit->call(fn () => throw new InvalidArgumentException('caller error')));
        }

        $this->assertSame(CircuitState::Closed, $circuit->state());
    }

    public function test_the_facade_resolves_a_circuit(): void
    {
        $this->assertSame('ok', CircuitBreaker::for('svc')->call(fn (): string => 'ok'));
    }

    public function test_available_reflects_whether_a_call_would_pass(): void
    {
        Carbon::setTestNow('2026-06-16 12:00:00');

        $circuit = $this->circuit('svc');
        $this->assertTrue($circuit->available());           // fresh, closed

        $this->failTimes($circuit, 2);
        $this->assertFalse($circuit->available());          // open, within cooldown

        Carbon::setTestNow(Carbon::now()->addSeconds(30));
        $this->assertTrue($circuit->available());           // cooldown elapsed
    }

    public function test_a_non_ignored_exception_still_trips_with_an_ignore_list(): void
    {
        $circuit = $this->circuit('svc', ['ignore' => [InvalidArgumentException::class]]);

        $this->failTimes($circuit, 2); // RuntimeException, not in the ignore list

        $this->assertSame(CircuitState::Open, $circuit->state());
    }
}
