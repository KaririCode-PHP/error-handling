# ADR-003 — The Process Seam, and Exit Status 255

**Status:** Accepted
**Date:** 2026-12-12

## Context

What the net changes belongs to the whole process: the stacks of error and
exception handlers, the shutdown functions, the exit status. A test that
installed the handlers for real would replace PHPUnit's own handlers, could
not remove a shutdown function, and could not throw an uncaught Throwable
without ending the test run.

PHP does not keep the exit status of an uncaught Throwable once a handler
ran. Without a handler, the CLI ends with status 255; with a handler set by
`set_exception_handler()`, it ends with 0 after the handler returns
(measured on PHP 8.3.6, CLI, Linux, on 2026-12-12; a note in the PHP manual
of `set_exception_handler()` reports the same). A cron job or a CI step
whose script died would then look successful.

## Decision

- **A port.** `Contract\Process` holds every call to PHP's process-wide
  error state: pushing and popping the two handlers, registering a shutdown
  function, `error_reporting()`, `error_get_last()`, the PHP error log and
  the end of the process. `Process\PhpProcess` implements it with one call
  each, and no other class of the package makes those calls; a conformance
  test checks it.
- **Tests through the port.** The unit tests give the handler a fake
  process, call the handlers it installed as PHP would, and read what it
  recorded. The behaviour of PHP itself (the exit status, a fatal error at
  shutdown, a memory exhaustion, `@`) is proved by `tests/Process`, which
  runs each scenario in a PHP process of its own, on the PHP versions of CI.
- **Exit status 255.** After it reports and answers an uncaught Throwable,
  the installed exception handler ends the process with 255, the status PHP
  gives an uncaught Throwable when no handler is installed. `handle()` does
  not end the process: a worker loop that calls it decides.

## Consequences

- The handler's logic, the order of its steps and its fallbacks, is tested
  with every branch reachable, and mutation testing reaches it.
- Installing the net changes nothing a supervisor, a shell or a CI step
  sees: a script that died exits with 255, with or without it.
- `PhpProcess` is the only class whose methods the unit suite cannot fully
  run; `tests/Process` covers it.

## Alternatives Considered

- **Call PHP's functions from the handler.** Rejected: the tests would
  replace PHPUnit's handlers, and the uncaught and fatal paths could not run
  in the test process.
- **Inject one closure per PHP function.** Rejected: nine constructor
  arguments, over the §13 budget of four.
- **Exit with 70 (EX_SOFTWARE) or 1.** Rejected: 255 is what the process
  already returns without the net; a sysexits code is the console's choice
  (kariricode/console 4.7, ADR-017), for failures inside a command.

## References

- The PHP manual: `set_exception_handler()` (with its user note on the exit
  status), `exit()`, `register_shutdown_function()`, `error_get_last()`.
- KaririCode Specification 4.6 §13 (parameters) and §19 (tests).
- kariricode/console ADR-017 (exit codes by category).
- ADR-001.

## Amendment — 2.4.0 (2027-01-01): a second port

`PhpProcess` also implements `Contract\WebOutput`, which discards what a web request
printed before its answer (ADR-009). The functions of the output buffers are called there
only, as those of PHP's error state are.
