<?php

namespace Webrek\CircuitBreaker\Tests\Feature;

use Illuminate\Support\Carbon;
use InvalidArgumentException;
use RuntimeException;
use Webrek\CircuitBreaker\CircuitState;
use Webrek\CircuitBreaker\Tests\TestCase;

class ConcurrencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-16 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_late_failure_does_not_close_a_circuit_opened_by_newer_calls(): void
    {
        $circuit = $this->circuit('svc');
        $this->swallow(fn () => $circuit->call(function () use ($circuit): void {
            $this->failTimes($circuit, 2);
            $this->assertSame(CircuitState::Open, $circuit->state());
            throw new RuntimeException('late failure');
        }));

        $this->assertSame(CircuitState::Open, $circuit->state());
        $this->assertFalse($circuit->available());
    }

    public function test_old_success_does_not_erase_failures_from_a_new_generation(): void
    {
        $circuit = $this->circuit('svc');
        $circuit->call(function () use ($circuit): void {
            $this->failTimes($circuit, 2);
            Carbon::setTestNow(Carbon::now()->addSeconds(31));
            $circuit->call(fn (): string => 'recovered');
            $this->failTimes($circuit, 1);
        });

        $this->failTimes($circuit, 1);
        $this->assertSame(CircuitState::Open, $circuit->state());
    }

    public function test_reset_invalidates_in_flight_outcomes(): void
    {
        $circuit = $this->circuit('svc', ['failure_threshold' => 1]);
        $this->swallow(fn () => $circuit->call(function () use ($circuit): void {
            $circuit->reset();
            throw new RuntimeException('failure from before reset');
        }));

        $this->assertSame(CircuitState::Closed, $circuit->state());
    }

    public function test_only_one_half_open_probe_is_admitted_at_a_time(): void
    {
        $circuit = $this->circuit('svc', ['success_threshold' => 2]);
        $this->failTimes($circuit, 2);
        Carbon::setTestNow(Carbon::now()->addSeconds(31));
        $nestedCalls = 0;

        $circuit->call(function () use ($circuit, &$nestedCalls): void {
            $this->assertFalse($circuit->available());
            $result = $circuit->call(function () use (&$nestedCalls): void {
                $nestedCalls++;
            }, fn () => 'blocked');
            $this->assertSame('blocked', $result);
        });

        $this->assertSame(0, $nestedCalls);
        $this->assertSame(CircuitState::HalfOpen, $circuit->state());
        $this->assertTrue($circuit->available());
        $circuit->call(fn () => 'second successful probe');
        $this->assertSame(CircuitState::Closed, $circuit->state());
    }

    public function test_expired_probe_cannot_overwrite_its_replacement(): void
    {
        $circuit = $this->circuit('svc', ['success_threshold' => 2, 'probe_timeout_seconds' => 10]);
        $this->failTimes($circuit, 2);
        Carbon::setTestNow(Carbon::now()->addSeconds(31));

        $this->swallow(fn () => $circuit->call(function () use ($circuit): void {
            Carbon::setTestNow(Carbon::now()->addSeconds(11));
            $circuit->call(fn () => 'replacement probe');
            throw new RuntimeException('expired probe failed late');
        }));

        $this->assertSame(CircuitState::HalfOpen, $circuit->state());
        $circuit->call(fn () => 'second successful probe');
        $this->assertSame(CircuitState::Closed, $circuit->state());
    }

    public function test_ignored_probe_exception_releases_the_probe_without_counting_success(): void
    {
        $circuit = $this->circuit('svc', ['ignore' => [InvalidArgumentException::class]]);
        $this->failTimes($circuit, 2);
        Carbon::setTestNow(Carbon::now()->addSeconds(31));

        $this->swallow(fn () => $circuit->call(fn () => throw new InvalidArgumentException('ignored')));

        $this->assertSame(CircuitState::HalfOpen, $circuit->state());
        $this->assertTrue($circuit->available());
        $circuit->call(fn () => 'recovered');
        $this->assertSame(CircuitState::Closed, $circuit->state());
    }
}
