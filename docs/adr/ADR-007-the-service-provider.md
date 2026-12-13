# ADR-007 — The Service Provider

**Status:** Accepted
**Date:** 2026-12-12

## Context

kariricode/runtime 4.1 takes the net from the application's container,
under the contract's name `ErrorHandling\ErrorHandler`, and installs it in
`run()` (its ADR-009). An application built on kariricode/framework lists
the providers of the components it uses: the framework ships no provider
for another package and requires none (its ADR-003 and ADR-007), and its
kernel installs no handler (its ADR-006 and ADR-013). kariricode/contract
ADR-005 puts each provider in its component. Without a provider here,
every application would write the same binding, and would have to decide
again where the incidents go.

Two other facts bound the design. Installing the net changes PHP's
process-wide handlers, and a test suite boots the application many times,
under PHPUnit's own handlers. And the respond and correlate closures belong
to the application: what a caller reads, and which request ID to quote.

## Decision

- `Provider\ErrorHandlingServiceProvider` implements
  `DI\ServiceProvider` of kariricode/contract. `register()` binds the net
  as a singleton under this package's `ErrorHandler`, and the contract's
  `ErrorHandling\ErrorHandler` to the same instance.
- The reporter is `LoggerReporter` over the container's PSR-3 logger when
  `Psr\Log\LoggerInterface` is bound, and the PHP error log otherwise, the
  default of `ErrorHandler`. An entry of another type under PSR-3's name
  fails with PHP's TypeError when the net is built; the package still
  declares no exception (ADR-001).
- The respond and correlate closures are constructor values, given where
  the entry script builds the provider (kariricode/framework ADR-013).
- `register()` only binds and `boot()` does nothing. kariricode/runtime's
  `run()` installs the net; a console script calls `install()` itself.

## Consequences

- An application gets the net with one entry in its provider list, and
  kariricode/runtime reports each failed request through it, once, under
  a correlation ID, to the logger it already has.
- Booting the application changes no handler, so its tests keep PHPUnit's.
- A process that never calls `run()` or `install()` has no net: the
  provider binds it, and installing stays an explicit step.

## Alternatives Considered

- **Install the net in `boot()`.** Rejected: booting would change global
  state, which kariricode/framework's boot avoids (its ADR-013), and every
  test that boots the application would replace PHPUnit's handlers.
- **A provider in kariricode/framework.** Rejected by its ADR-007: the
  integration of a component is written and tested by that component.
- **The reporter as a constructor value.** Rejected: the logger is built by
  another provider, so the entry script does not have it when it builds
  this one; the container does when the net is resolved.

## References

- kariricode/contract ADR-005 (providers live with the components) and
  ADR-012 (the error-handling port).
- kariricode/runtime ADR-009 (the error handler).
- kariricode/framework ADR-003, ADR-006, ADR-007 and ADR-013.
- ADR-001 (the process-level net), ADR-002 (report once) and ADR-006 (the
  contract's port).
