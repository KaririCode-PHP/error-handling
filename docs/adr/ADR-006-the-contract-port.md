# ADR-006 — The Contract's Error-Handling Port

**Status:** Accepted
**Date:** 2026-12-12

## Context

kariricode/runtime answers the failures of every driver and logs them
(kariricode/framework ADR-006 and ADR-013), and it is the place where the
net of ADR-001 belongs: it owns the process that serves. It cannot require
this package, since a component reaches another only through
kariricode/contract and the PSR interfaces (KaririCode Specification §31).
kariricode/contract 2.15.0 adds the port of the net (its ADR-012):
`ErrorHandling\ErrorHandler`, with `install(): void` and
`report(Throwable): Incident`, and `ErrorHandling\Incident`, with the
read-only `string $correlationId`. Those are the signatures `ErrorHandler`
and `Incident` have had since 1.0.0.

## Decision

- `ErrorHandler` implements `KaririCode\Contract\ErrorHandling\ErrorHandler`
  and `Incident` implements `KaririCode\Contract\ErrorHandling\Incident`.
  No signature changes: `report()` still returns this package's `Incident`,
  which is the contract's.
- `composer.json` requires kariricode/contract `^2.15`; the runtime
  requirements stay PHP, the contract, kariricode/exception and PSR-3.
- kariricode/runtime 4.1.0 takes the handler through
  `Runtime::useErrorHandler()`, or from a container under the contract's
  name, installs it in `run()` and reports each failed request through it.
  An application that installed the handler earlier loses nothing:
  `install()` is idempotent.
- `uninstall()` and `handle()` stay outside the port, on this class only.

## Consequences

- An edge that knows only the contract reports a failure once and quotes
  its correlation ID; one that knows this package still reads the failure's
  text and its disposition.
- The 1.x promise of ADR-005 now covers the two `implements` as well:
  within 1.x neither class drops the contract's interface.
- One more runtime dependency, kariricode/contract, which
  kariricode/exception already brought.

## Alternatives Considered

- **An adapter class that implements the port and wraps `ErrorHandler`.**
  Rejected: the signatures already match, and a second object would make
  an application wire two.
- **Leave the port to the runtime's users.** Rejected: each application
  would write the same adapter.

## References

- kariricode/contract ADR-012 (the error-handling port) and its SPEC-001
  §8.9.
- kariricode/runtime ADR-009 (the error handler).
- KaririCode Specification ADR-001, decision 6, and §31.
- ADR-001 (the process-level net), ADR-002 (report once) and ADR-005 (the
  compatibility promise).
