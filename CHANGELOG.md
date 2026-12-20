# Changelog

All notable changes to `webrek/laravel-circuit-breaker` are documented here. The
format follows [Keep a Changelog](https://keepachangelog.com/en/1.0.0/), and the
project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Fixed

- Serialize circuit state changes with real cache locks and carry generations
  through admitted calls so late outcomes cannot overwrite newer state.
- Reserve one half-open probe lease, fence expired probes, and release ignored
  trials without changing success/failure counts.
- Require custom stores to implement `AtomicStore`; unsupported cache drivers
  and lock timeouts fail before invoking the protected operation.
- Add regression tests for late results, reset, half-open recovery and actual
  multiprocess file-cache contention. See deployment/custom-store upgrade notes.

## [1.0.0] - 2026-06-16

### Added

- `CircuitBreaker::for($name)->call($operation, $fallback)` wrapping any
  operation in a three-state circuit (closed → open → half-open).
- Consecutive-failure tripping, a cooldown before a half-open trial, and a
  configurable number of trial successes before the circuit closes again.
- Distributed state via any Laravel cache store, so the breaker is shared across
  processes and servers.
- Per-circuit configuration overrides and an `ignore` list for exceptions that
  should not count as failures (e.g. 4xx responses).
- `CircuitOpened`, `CircuitClosed` and `CircuitHalfOpened` events, and a
  `circuit-breaker:reset` command.
- Supports Laravel 12 and 13 on PHP 8.2+.

[Unreleased]: https://github.com/webrek/laravel-circuit-breaker/compare/v1.0.0...HEAD
[1.0.0]: https://github.com/webrek/laravel-circuit-breaker/releases/tag/v1.0.0
