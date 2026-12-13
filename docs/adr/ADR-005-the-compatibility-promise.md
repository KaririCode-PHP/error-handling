# ADR-005 — The Compatibility Promise

**Status:** Accepted
**Date:** 2026-12-12

## Context

KaririCode Specification 4.6.0 §32.3 says Semantic Versioning promises
nothing until a component says what its public API is: each public type
carries one tier (`@api`, `@experimental`, `@internal`), an `@api`
signature exposes only `@api` types, and the README's Compatibility section
states the promise and links to the decision record that set it, with what
the promise does not cover. kariricode/parser ADR-019 is the model.

The net is read in two ways. Code calls its eight types. Operators read what
it leaves behind: the disposition in a log record, the PSR-3 level an alert
rule matches, the exit status a supervisor checks.

## Decision

- All eight public types are `@api`; none is `@experimental` or
  `@internal`. `Contract\Process` is `@api` because the constructor of
  `ErrorHandler`, an `@api` type, takes one, and `Contract\Reporter`
  because applications implement it.
- Within 1.x a release does not remove or rename a type, a public method, a
  public property, a constant or an enum case, does not change a signature
  in a way that breaks a caller, and does not add a method to an
  interface (§32.3).
- The promise also covers what operators match on: the four values of
  `Disposition`, the PSR-3 level `LoggerReporter` gives each one, and exit
  status 255 after an uncaught Throwable.
- It does not cover the wording of the records `ErrorLogReporter` and
  `LoggerReporter` write, the generic texts of a `Failure` (kariricode/
  exception owns them), the size of the memory reserve, or performance.
- The conformance suite checks that every type carries exactly one tier.

## Consequences

- An alert on `critical` records with `disposition=uncaught` keeps working
  across 1.x.
- A new method on `Reporter` or `Process` waits for 2.0.0; a new
  capability arrives as a new interface or a new class.
- A clearer record text can ship in a minor release.

## Alternatives Considered

- **`@internal` for `Process`.** Rejected: an `@api` signature, the
  constructor of `ErrorHandler`, would expose an `@internal` type, which
  §32.3 forbids; and a host that runs several applications in one process
  may implement it.
- **Leave levels and exit status out of the promise.** Rejected: operators
  build alerts and supervisors on them, so changing them breaks a consumer
  as surely as removing a method.

## References

- KaririCode Specification 4.6.0 §32.3 and §17.2.
- kariricode/parser ADR-019 (the model of the three tiers).
- ADR-002 (dispositions and levels), ADR-003 (exit status 255).
