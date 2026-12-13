# ADR-001 — The Process-Level Net

**Status:** Accepted
**Date:** 2026-12-12

## Context

[KaririCode Specification ADR-001](https://github.com/KaririCode-PHP/specification/blob/main/adr/ADR-001-protocol-agnostic-error-model.md)
classifies a failure once and lets each protocol package encode it: the
HTTP problem details of kariricode/http, a gRPC status, a GraphQL error
entry, an exit code. Those encoders answer what reaches their edge. Its
decision 6 leaves the rest to this package: "`kariricode/error-handling`
installs the global handlers (uncaught exceptions, PHP errors converted to
`ErrorException`, fatal errors at shutdown). It reports once and is
independent of any protocol." Its context names the gap: no package
installed a global handler, although Spec §23.6 asks for a generic message
with a correlation ID in production.

Without a net, PHP decides. An uncaught Throwable becomes a fatal error
whose message and stack trace PHP prints or logs, as `display_errors` and
`log_errors` say; a warning or a notice is printed or logged and the code
goes on with a `false` or a `null` it did not expect; a fatal error ends
the script the same way. ARFA 1.3 Definition 4.3.1 asks for a
default handler that takes every error no other handler matched, and OWASP
ASVS 5.0 V16.5.4 for a last-resort handler that keeps the details for the
log.

## Decision

- `ErrorHandler::install()` stacks an error handler and an exception
  handler on PHP's, and registers one shutdown function; `uninstall()`
  removes both handlers. A second `install()` does nothing.
- **An uncaught Throwable** is reported as `Uncaught`, answered through the
  respond closure, and ends the process with exit status 255 (ADR-003).
- **A PHP error** that `error_reporting()` lets through is thrown as an
  `ErrorException` where it was raised, so the code that raised it can
  catch it and the code after it does not run on a value it did not expect.
  `@` and the `error_reporting` ini setting keep working: an error they
  silence is left to PHP. A deprecation is not thrown: it is reported once
  for each place that raises it (ADR-002), and the code goes on.
- **A fatal error** (`E_ERROR`, `E_PARSE`, `E_CORE_ERROR`,
  `E_COMPILE_ERROR`), which no handler can catch, is read at shutdown from
  `error_get_last()`, reported as `Fatal` and answered. `install()`
  reserves 32 KiB, freed first at shutdown, so a memory exhaustion leaves
  room to report it.
- **No protocol.** The package writes nothing to a client. The respond
  closure, given by the application, answers in its protocol with the
  failure's text, which kariricode/exception makes generic for a fault of
  the server (Specification ADR-001, decision 3), and the correlation ID.
  The package depends on kariricode/exception and the PSR-3 interface only.
- **No exception of its own.** The only Throwable the package creates is
  PHP's `ErrorException`, so it claims no block of error codes.
- An edge that answered a failure itself calls `report()`, and a worker
  loop that catches around each job or request calls `handle()`; both go
  through the same reporting once.

## Consequences

- A front controller or a console script installs one object, early, and
  every failure that escapes the edges reaches its reporter with a
  correlation ID the caller also saw.
- A warning stops the code that raised it. Code that relies on warnings
  being printed and ignored now fails, visibly; an application that cannot
  afford it narrows `error_reporting` until the code is fixed.
- A fatal error is answered only where the respond closure can still
  write: an HTTP response whose headers were sent keeps its status, and the
  closure must check `headers_sent()`.
- The display settings of production stay the application's job: a fatal
  error is printed by PHP before any shutdown function runs, so
  `display_errors` must be off (Spec §23.9).

## Alternatives Considered

- **Report PHP errors without throwing them.** Rejected: the code after a
  warning goes on with a value it did not expect, which is how a failed
  `fopen()` turns into a corrupt write.
- **Throw deprecations too.** Rejected: a PHP or library upgrade would stop
  applications that only use a deprecated call.
- **One responder per protocol in this package.** Rejected by Specification
  ADR-001 (alternative 1): the package would know every protocol and change
  with each new one.
- **Keep PHP's exit status.** Rejected: see ADR-003.

## References

- KaririCode Specification ADR-001, decisions 3 and 6, and its context.
- KaririCode Specification 4.6 §23.6 and §23.9; ARFA 1.3 Definition 4.3.1 and §12.3.
- OWASP ASVS 5.0, V16.5.1 and V16.5.4.
- The PHP manual: `set_error_handler()`, `set_exception_handler()`,
  `register_shutdown_function()`, `error_get_last()`.
- ADR-002 (reporting once), ADR-003 (the process seam).
