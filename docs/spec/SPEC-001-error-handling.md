# SPEC-001 — kariricode/error-handling

**Version:** 2.3.0 · **Spec:** KaririCode 4.11.0 · **ARFA:** 1.3, level 1 · **ASVS:** 5.0, level 1
**Date:** 2026-12-28

## 1. Scope

kariricode/error-handling is the process-level net of KaririCode
Specification ADR-001, decision 6. Installed once, it takes what no edge
caught: an uncaught Throwable, a PHP error, a fatal error at shutdown. It
reports each failure once, with a correlation ID, and answers it through a
closure the application gives, whatever protocol the process serves. It
encodes no protocol: kariricode/http, grpc, graphql, websocket, sse and
console encode the failures that reach their edges (ADR-001).

Dependencies: `kariricode/contract` ^2.15 (the error-handling port,
ADR-006, and the DI contracts of the provider, ADR-007),
`kariricode/exception` ^3.0 (`Failure`, `Category`) and `psr/log` ^3.0,
imported only by `Core\Reporter\LoggerReporter` and the provider.

## 2. Types

| Type | Kind | Role |
|---|---|---|
| `ErrorHandler` | final class | installs the handlers; `handle()`, `report()`, `reserveMemory()`; implements the contract's `ErrorHandling\ErrorHandler` (ADR-001, ADR-002, ADR-006) |
| `Incident` | final readonly | a Throwable, its `Failure`, its `Disposition`, a correlation ID; implements the contract's `ErrorHandling\Incident` (ADR-002, ADR-006) |
| `Disposition` | enum, string-backed | `uncaught`, `fatal`, `answered`, `deprecated` |
| `Contract\Reporter` | interface | where incidents go |
| `Contract\Process` | interface | PHP's process-wide error state (ADR-003) |
| `Contract\WebOutput` | interface | what a script printed and PHP has not sent (ADR-009) |
| `Core\Reporter\LoggerReporter` | final readonly | a PSR-3 logger, at the level PSR-3 describes |
| `Core\Reporter\ErrorLogReporter` | final readonly | the PHP error log; the default and the fallback |
| `Core\Reporter\EscapesControlCharacters` | trait, `@internal` | how both reporters write a text that must stay on its line |
| `Core\Process\PhpProcess` | final readonly | the only class that calls PHP's error functions |
| `Provider\ErrorHandlingServiceProvider` | final readonly | binds the net in an application's container (ADR-007) |

## 3. The handlers

`install()` pushes an error handler and an exception handler through the
`Process` port, registers one shutdown function on the first call, and sets
aside what a report takes after a memory exhaustion: it builds one incident,
which loads the classes, and reserves 64 KiB, or what `reserveMemory()` asked
for when that is more, and one object for each 2 KiB of it, whose places in
PHP's table of objects the new ones take, since PHP can only double that
table when it is full. A second call does nothing. `uninstall()` pops both
handlers and frees the reserve; the shutdown function stays registered and
does nothing until the next `install()`. An endless recursion often leaves
PHP no room to call the shutdown function: nothing is reported then.

| What happens | What the net does | Disposition | Answered | The process |
|---|---|---|---|---|
| A Throwable nothing caught | gives a web request status 500, reports it, answers it, `terminate(255)` | `uncaught` | yes | ends with 255 |
| A PHP error, not a deprecation, that `error_reporting()` lets through | throws `ErrorException` (code 0, the severity, file and line) where it was raised | — | — | goes on if the code catches it |
| A deprecation that `error_reporting()` lets through | reports it the first time its file and line raise it; returns `true` | `deprecated` | no | goes on |
| An error that `error_reporting()` silences (the ini level, `@`) | returns `false`: PHP handles it | — | — | goes on |
| An error raised while a reporter runs | returns `false`: PHP handles it | — | — | goes on |
| A fatal error: `error_get_last()` holds `E_ERROR`, `E_PARSE`, `E_CORE_ERROR` or `E_COMPILE_ERROR` at shutdown | frees the reserve, reports it as an `ErrorException`, answers it | `fatal` | yes | ends with PHP's status, 255 |

The status 500 is what PHP gives when no handler is installed and
`display_errors` is off. `PhpProcess` sets it before the exception handler
runs when `http_response_code()` is 200, the status nobody chose, and no
header was sent, so another status that the application chose stays, and the
respond closure can still choose one, 200 included. In the CLI there is no
status to set. After a fatal error PHP has set it itself, when `display_errors`
is off.

Before the respond closure answers an uncaught Throwable or a fatal error, the
net has the process discard what the script printed, when it implements
`WebOutput` (ADR-009). `PhpProcess` empties the output buffers of a web request
whose headers are not sent, and leaves the outermost one open. It also takes away
the status line that PHP writes after a fatal error, so the closure can choose
another status with `http_response_code()` there too. Without a closure
nothing is discarded; a buffer that refuses it stays.

`handle(Throwable)` reports a Throwable as `uncaught` and answers it, but
does not end the process, sets no status and discards nothing: a worker loop
calls it.
`report(Throwable)` reports a failure an edge answered, as `answered`,
without answering it. Both return the `Incident`.

`ErrorHandler` implements kariricode/contract's `ErrorHandling\ErrorHandler`
(`install()`, `report()`) and `Incident` its `ErrorHandling\Incident`
(`correlationId`), so a component that may not require this package, such
as kariricode/runtime 4.1, installs the net and reports through it
(ADR-006). `handle()` and `uninstall()` stay outside the port.

`Provider\ErrorHandlingServiceProvider` implements kariricode/contract's
`DI\ServiceProvider` (ADR-007). `register()` binds the net as a singleton
under `ErrorHandler`, and the contract's `ErrorHandling\ErrorHandler` to
the same instance, where kariricode/runtime's `RuntimeFactory` takes it.
The reporter is `LoggerReporter` over the container's
`Psr\Log\LoggerInterface` when one is bound, and the PHP error log
otherwise; another type under that name fails with PHP's TypeError when
the net is built. The respond and correlate closures and the bytes of the
reserve are the provider's constructor values. `boot()` does nothing: the runtime's `run()`, or a
console script, installs the net.

## 4. Reporting once

- The handler keeps each Throwable's incident in a `WeakMap`. A Throwable
  that arrives again, through `handle()`, `report()` or a handler, gets the
  same incident and is not reported again; its first disposition stays.
- A deprecation is reported once for each `file:line`.
- The reporter is called inside a guard. A Throwable the reporter throws
  sends the incident and that failure, under the same correlation ID, to
  `ErrorLogReporter`; a failure of the error log itself is dropped. An
  incident created while the reporter runs goes to the error log directly.
  A reporter that suspends its Fiber holds the guard for the code it called, and
  not for the other Fibers; what runs in a Fiber that the reporter started is
  inside the reporter.
- A reporter that ends the process, by a fatal error or by `exit`, never
  comes back from the guard. The shutdown check finds its incident there and
  sends it to `ErrorLogReporter`, after it reported and answered the fatal
  error. It cannot know whether the reporter had sent the incident, so a second
  record is possible. The same holds for a reporter whose Fiber is suspended when
  the script ends, or when PHP destroys the Fiber. A child process that the
  reporter forked leaves the incident to its parent.
- A Throwable the respond closure throws is reported as `uncaught` under
  the incident's correlation ID, and not answered.
- A Throwable whose classification throws, because of its `clientMessage()`,
  keeps its incident, with the failure of a fault of the server and its
  generic text. What was thrown is reported as `uncaught` under the same
  correlation ID, as the previous exception of an `ErrorException`.

## 5. Reporters

| Disposition | `LoggerReporter` level | PSR-3 description |
|---|---|---|
| `uncaught`, `fatal` | critical | an unexpected exception |
| `answered` | error | runtime errors that should be logged and monitored |
| `deprecated` | warning | use of deprecated APIs |

`LoggerReporter` logs `{class} ({disposition}), correlation ID
{correlation_id}` with the context keys `exception` (the Throwable),
`class`, `disposition`, `category` and `correlation_id`. It calls the method of
the level (`critical()`, `error()`, `warning()`) by position, so a logger may
name its parameters as it likes. The class name is
escaped as below: that of an anonymous class holds a NUL byte, at which the
PHP error log ends a record. The constructor loads `Psr\Log\LogLevel`, so
that a report at shutdown loads no class.

`ErrorLogReporter` writes one record to the PHP error log:
`<disposition> <class> [<category>] <correlation ID>: <message> in
<file>:<line>`, then `Stack trace:` and the trace, then `Caused by <class>:
<message> in <file>:<line>` for each previous exception. In the messages,
class names and file names, the control characters (U+0000 to U+001F, U+007F
to U+009F), the line and paragraph separators (U+2028, U+2029) and the
bidirectional controls (U+061C, U+200E, U+200F, U+202A to U+202E, U+2066 to
U+2069) are written as the escapes of their bytes that `addcslashes()` gives;
in a text that is not UTF-8, so is every byte outside printable ASCII. The
paths in the stack trace are written as PHP gives them.

## 6. Correlation IDs

The correlate closure returns the ID of the current request or trace. The
ID is kept when it matches `[A-Za-z0-9._-]{1,128}`; otherwise, and when the
closure returns no string or throws, `Incident::of()` draws a new one: 32
lowercase hexadecimal digits from `random_bytes(16)`.

## 7. Error model

The package declares no exception and claims no block of error codes. The
only Throwable it creates is PHP's `ErrorException`, from a PHP error or
around what the classification of a Throwable threw. Nothing it calls is
allowed to escape a handler, `handle()` or `report()`: failures of the
reporter, of the respond closure and of the classification are reported
(§4), and a failure of the PHP error log is dropped. Outside them, a
container entry under `Psr\Log\LoggerInterface` that is not a logger fails
with PHP's own TypeError when the provider builds the net (§3).

## 8. ARFA 1.3

| Principle | Here |
|---|---|
| Definition 4.3.1, the default handler | the net takes every error no edge handled, and handles each one once |
| §12.3, error information disclosure | `Incident::$failure` holds the text for the caller, generic for a fault of the server; the Throwable, in `Incident::$error`, is for the reporter, and the respond closure must not write it |
| §7.2, protocol adapters | none here: the edges encode their own protocol |

## 9. References

- KaririCode Specification ADR-001, decisions 3 and 6.
- KaririCode Specification 4.6 §13, §23.6, §23.7, §23.9, §32.3.
- ARFA 1.3 Definition 4.3.1, §7.2, §12.3.
- kariricode/contract ADR-005 (providers live with the components),
  ADR-012 and SPEC-001 §8.9 (the error-handling port); kariricode/runtime
  ADR-009 (the error handler); kariricode/framework ADR-003, ADR-007 and
  ADR-013.
- PSR-3; OWASP ASVS 5.0 V16; MITRE CWE-117 and CWE-209.
- ADR-001 to ADR-007.
