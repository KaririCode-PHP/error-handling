# ADR-002 — Report Once, with a Correlation ID

**Status:** Accepted
**Date:** 2026-12-12

## Context

Specification ADR-001 asks the net to report once, and ARFA 1.3
Definition 4.3.1 to handle each error by exactly one handler. A failure
can reach the net more than once: an edge reports a failure it answered and
rethrows it, a worker loop hands over a Throwable the net already saw, a
deprecated call inside a loop raises the same notice on every pass.

Spec §23.6 gives the caller a generic message and a correlation ID, and
the full diagnostics to telemetry only: the ID is what ties the answer the
caller read to the record an operator reads. A correlation ID can come from
the request (a W3C trace ID, an `X-Request-ID`), so it is input, and an ID
with a line break would forge a log line or a header (CWE-117).

A reporter can fail: the log server is down, the disk is full. The net is
the last handler, so the incident must still be written somewhere.

## Decision

- **One incident per Throwable.** `Incident` holds the Throwable, its
  `Failure` (kariricode/exception), its `Disposition` and its correlation
  ID. The handler keeps the incidents in a `WeakMap`: `handle()` and
  `report()` return the same incident however often a Throwable arrives,
  and the first disposition stays.
- **A deprecation once for each place**, its file and line, for the life of
  the handler.
- **Dispositions.** `Uncaught` (nothing caught it), `Fatal` (a fatal error
  at shutdown), `Answered` (an edge answered it), `Deprecated`. Only
  `Uncaught` and `Fatal` are answered through the respond closure.
- **Levels.** `LoggerReporter` uses the levels PSR-3 describes: critical for
  `Uncaught` and `Fatal` ("an unexpected exception"), error for `Answered`
  ("runtime errors that do not require immediate action but should
  typically be logged and monitored"), warning for `Deprecated` ("use of
  deprecated APIs"). The Throwable goes under the `exception` key of the
  context.
- **Correlation IDs.** The correlate closure gives the ID of the current
  request or trace. An ID of 1 to 128 letters, digits, dots, underscores or
  hyphens, the rule kariricode/observability applies to `X-Request-ID`, is
  kept; anything else, including no ID or a closure that throws, is
  replaced by 32 random hexadecimal digits, 128 bits from `random_bytes()`.
- **The PHP error log as fallback.** `ErrorLogReporter` writes an incident
  to the `error_log` ini target, with control characters escaped. It is the
  reporter when none is given. When the given reporter throws, the incident
  and the reporter's own failure, under the same correlation ID, go to it;
  a failure of the error log itself is dropped, as nothing is left to
  report it to. A respond closure that throws has its failure reported as
  `Uncaught` under the incident's correlation ID.

## Consequences

- An edge and the net can both see a failure without two records of it.
- The memory the handler keeps grows with the places that raise
  deprecations, not with the number of notices; a `WeakMap` entry goes with
  its Throwable.
- An operator searches one ID and finds the answer the caller quoted and
  the record behind it.

## Alternatives Considered

- **Deduplicate deprecations by message.** Rejected: a message that carries
  a value (a property name, a class) would defeat it and flood the log.
- **Report every deprecation.** Rejected: one deprecated call in a loop
  writes one record per pass.
- **One level for every incident.** Rejected: a deprecation would page the
  operator as a crash does.
- **Reject an unsafe correlation ID with an exception.** Rejected: the net
  runs when something already failed; it replaces the ID and reports.

## References

- KaririCode Specification ADR-001, decision 6; ARFA 1.3 Definition 4.3.1.
- KaririCode Specification 4.6 §23.6 and §23.7; Spec Aesthetics, error messages
  with a correlation ID.
- PSR-3: the level descriptions of `LoggerInterface`, §1.3 (the
  `exception` key).
- MITRE CWE-117; W3C Trace Context (the trace ID).
- kariricode/observability, the `X-Request-ID` rule of its ASVS V16 map.
