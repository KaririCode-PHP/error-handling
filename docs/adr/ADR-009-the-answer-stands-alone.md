# ADR-009 — The Answer Stands Alone

**Status:** Accepted
**Date:** 2027-01-01

## Context

A script that fails has often printed something: half a page, or the start of a
JSON document. With `output_buffering` at 4096 bytes, as in the `php.ini` that PHP
ships for production, or inside `ob_start()`, that text is still in a buffer, and
PHP sends it in front of what the respond closure writes. The client then reads
`{"items":[` and a second document after it. Until 2.3.0 each closure had to call
`ob_end_clean()` itself, and the README said so under its limits.

After a memory exhaustion PHP empties the buffers on its own (measured on PHP
8.4.29). After another fatal error, and after an uncaught Throwable, it does not.

## Decision

- **The net discards what was printed** before it calls the respond closure, for a
  failure that ended a web request: an uncaught Throwable and a fatal error.
- **Only what can be replaced.** Once the headers are sent, nothing is discarded: the
  client already reads the first answer. On the command line nothing is discarded
  either: what a script printed there is its output.
- **Only with a closure.** Without one the net has no answer to give, and PHP sends
  what was printed with the status 500, as it does without a net.
- **`handle()` discards nothing.** It serves code that caught the failure, a worker
  loop for instance, and that code knows what its output is worth.
- **The outermost buffer stays open**, empty. A closure written for 2.3.0 that calls
  `ob_end_clean()` still finds a buffer to end; without one PHP raises a notice, which
  the net would throw inside the closure, and the client would get no answer.
- **The status stays open too.** After a fatal error, with `display_errors` off, PHP writes
  the status line `500` itself. `http_response_code()` does not change such a line, and PHP
  8.5 warns about the attempt, a warning that the net throws inside the closure. The line is
  taken away, and the status 500 kept, before the closure runs.
- **A port of its own.** `Contract\WebOutput` has the one method, and `PhpProcess`
  implements it beside `Process`. A `Process` of an application, which the
  compatibility promise covers (ADR-005), stays valid and keeps what was printed.

## Consequences

- A respond closure writes its document and nothing else; the line that empties the
  buffers can go.
- An application that wants the text in front of its answer catches the Throwable
  itself and calls `handle()`.
- In development, with `display_errors` on and a buffer open, the text of a PHP fatal
  error is discarded with the rest. The incident holds the same message.

## Alternatives Considered

- **Leave it to each closure.** Rejected: each application finds the broken document in
  production, on the first failure after some output.
- **Discard without a closure too.** Rejected: the net would take something away and put
  nothing in its place.
- **Add the method to `Process`.** Rejected: it would break each implementation of that
  interface in a minor release.
- **End every buffer.** Rejected: a closure that ends one itself would fail, and the
  handler of `zlib.output_compression` would not see the answer.

## References

- The PHP manual: output control, `ob_end_clean()`, `headers_sent()`.
- ADR-002, ADR-003, ADR-005.
