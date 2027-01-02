# Changelog

All notable changes to this package are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the package
follows [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- `ErrorHandler::reserveMemory()` and the value `reservedBytes` of `ErrorHandlingServiceProvider` choose how much
  `install()` reserves for the report of a memory exhaustion. 64 KiB stays the default and the least. The README
  says what the PHP error log, `kariricode/logging` and Monolog take, measured.
- `Contract\WebOutput`, an optional port beside `Process`: what a script printed and PHP has not sent.

### Changed

- The answer of a web request stands alone: before the respond closure answers an uncaught Throwable or a fatal
  error, the net discards what the script left in its output buffers, which stood in front of the answer (ADR-009).
  A closure that calls `ob_end_clean()` itself still works. `handle()`, the command line, a request without a
  closure and one whose headers are sent keep what was printed.
- `kariricode/contract` ^3.0 is required, and 2.x is no longer accepted. This package used none of the types that 3.0
  removes, so nothing else changes with it. While another package of a project asks for 2.x, Composer keeps the release
  before this one.

### Fixed

- A reporter that suspends its Fiber no longer holds the net for the other Fibers: their PHP warnings are thrown, and
  their incidents reach the reporter. What the reporter runs in a Fiber of its own still counts as inside it.
- The respond closure can choose the status after a fatal error with `http_response_code()`. PHP had written the status
  line, so the call changed nothing; on PHP 8.5 it warns, the net threw the warning inside the closure, and the client
  got no answer.
- An incident whose reporter PHP never resumes, because its Fiber is destroyed, goes to the PHP error log; it was lost.
- A child process that a reporter forks and that ends inside it no longer writes the incident a second time.
- `LoggerReporter` calls the logger by position, so a logger that gives the parameters of PSR-3 other names gets
  its incidents.

## [2.3.0] - 2026-12-28

### Security

- `ErrorLogReporter` escapes every control character of Unicode, its line and
  paragraph separators and its bidirectional controls; before, only the control
  characters of ASCII. A message that held one of the others could change how its
  record looked in some log viewers and terminals. The update is all you need.

### Changed

- **`kariricode/exception` ^3.0 is required.** 2.x is no longer accepted, because its support ends.
  Exception 3.0 changes no class, family, code or message of the exceptions of this package. Only code that
  uses `InvalidCodeBlockException`, `InvalidErrorCodeTableException` or `InvalidFailureException` of
  `kariricode/exception` may have to change: 3.0 replaces the last two by six classes, and every one is
  built by a named constructor. See its
  [upgrade guide](https://github.com/KaririCode-PHP/exception/blob/main/UPGRADE.md#upgrading-from-2x-to-30).
- The tests of the security controls under a fault or hostile input are grouped as
  `fail-closed`, and `composer security` runs them.
- Development only: CI runs KaririCode DevKit 1.15.0 with its own rule for cognitive
  complexity (Specification 4.10.3, §13, E-099); the limits stay as they were.
- The package declares KaririCode Specification 4.11.0 (`extra.kariricode.spec`), and its quality
  record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md). CI runs the gates with
  KaririCode DevKit 1.15.0, pinned by version and SHA-256.

### Fixed

- A memory exhaustion is reported and answered also when many small values or many
  objects filled the memory. The net often had no room left to load its own classes:
  the script ended without an incident and without an answer, and the PHP error log
  held only PHP's own line. `install()` now loads them and reserves 64 KiB, before
  32 KiB, and room for 32 objects. That costs a web request about 41 KB and a few
  hundredths of a millisecond more ([README](README.md#what-the-net-does)). A reporter
  that needs more room still has to raise the limit at shutdown; the README shows the
  line, and names in *Limits* what can still be lost.
- A web request that ends on an uncaught exception, also on one that the net made of a
  PHP warning, gets status 500, as PHP alone gives an uncaught exception. When nothing
  had set a status, the client got 200, with an empty page if there was no respond
  closure, which a cache could store and a monitor took for a healthy service. A status
  other than 200 that the application chose before stays, and a closure that sets its
  own needs no change. **A closure that answers with status 200 on purpose, as some
  JSON-RPC and GraphQL services do, now has to call `http_response_code(200)`.**
- An exception whose `clientMessage()` throws no longer ends a worker loop. `handle()`
  and `report()` let the second failure out, and the first was in no log. Both are
  reported now, under one correlation ID, and the caller reads the generic text.
- An incident whose reporter ends the process, by a fatal error or by `exit`, reaches
  the PHP error log at shutdown. It was in no log before, unless the reporter had
  already sent it; it then stands in both.
- `ErrorLogReporter` keeps the whole record of an exception of an anonymous class.
  The PHP error log used to cut it after the class name, without the message, the
  correlation ID and the trace.
- `LoggerReporter` gives the logger the name of an anonymous class without its NUL
  byte, written as an escape. A logger that ends in the PHP error log lost the rest of
  the record there, the correlation ID included.

### Documentation

- The README opens with what the library is for, its use cases and its feature
  families (Specification 4.11.0 §17.2, E-101).
- *Limits* in the README names weaknesses that 2.2.1 has too: an endless recursion can
  leave PHP no room to call the net, a reporter that suspends a Fiber holds the net for
  the other Fibers, a logger that renames the parameters of PSR-3 gets no incident, and
  what the script printed stays in front of the answer.
- The docblock of every public type has an example that runs.
- SECURITY.md sets targets for the correction of a confirmed vulnerability: 7, 30, 90
  or 180 days by severity.

## [2.2.1] - 2026-12-20

### Documentation

- Route private vulnerability reports to security@kariricode.org and clarify the
  support boundaries in `SECURITY.md`. No runtime changes.

## [2.2.0] - 2026-12-18

### Added

- `ErrorHandlingServiceProvider` is declared under `extra.kariricode.providers` of composer.json,
  so kariricode/framework 6.1 boots it when the package is installed
  (framework ADR-021); an application that builds it with its own
  configuration passes that instance, which takes the place of the
  declared class.

## [2.1.0] — 2026-12-17

Conformance with KaririCode Specification 4.8.1 (ADR-008). No behaviour
changes.

### Added

- `ExceptionShapeTest` and `TestNamesTest` in the conformance suite.

### Changed

- `composer.json` declares Specification 4.8.1, and CI runs KaririCode
  Devkit 1.9.0 from its release PHAR, checked by SHA-256.
- The two inline `@var` tags name the tool limitation they work around
  (E-077).
- One test takes a name that reads as a statement (§19.8).

## [2.0.0] — 2026-12-16

The folders of `src/` follow the project structure of the KaririCode
Specification (§31). No behaviour changes: the moved classes keep their
names and their code, and only their namespaces change.

### Changed

- **Breaking:** only the roles of §31 stay at the top of `src/`
  (`Contract`, `ValueObject`, `Core`, `Configuration`, `Exception`,
  `Event`, `Integration`, `Provider`, plus `Enum` and `Attribute`); the
  folders of the domain move under `Core/`. Update the imports:

  | 1.x | 2.0 |
  |---|---|
  | `KaririCode\ErrorHandling\Process\` | `KaririCode\ErrorHandling\Core\Process\` |
  | `KaririCode\ErrorHandling\Reporter\` | `KaririCode\ErrorHandling\Core\Reporter\` |

- The tests mirror the new folders and `tests/` keeps only the three
  suites of §31 with the prelude of the examples and the fixtures and
  support they share (`Process` becomes `Integration/Process`).
- Every method call, static call and `new` with three or more arguments
  in `src/` names them (§30): 8 calls.
- The lock moves to kariricode/contract 2.16.0 and kariricode/exception
  2.1.10.

### Added

- `tests/Conformance/ProjectStructureTest.php` keeps the folders of
  `src/` and `tests/` to §31, and `NamedArgumentsTest.php` keeps the calls
  to §30, on every run.

## [1.2.0] — 2026-12-13

### Added

- `Provider\ErrorHandlingServiceProvider`, the package's provider on
  kariricode/contract's `DI\ServiceProvider`. `register()` binds the net
  as a singleton under `ErrorHandler`, and the contract's
  `ErrorHandling\ErrorHandler` to the same instance, where
  kariricode/runtime 4.1 takes it and installs it in `run()`. The
  incidents go to the container's PSR-3 logger when one is bound, and to
  the PHP error log otherwise; the respond and correlate closures are
  constructor values. `boot()` installs nothing (ADR-007).
- ADR-007; SPEC-001 §1, §2, §3, §7 and §9; the README's *In an
  application* section and a limit.

### Changed

- The compatibility promise covers nine public types.
- QD-V460-COMPLIANCE measured again, on the CI run of pull request #4.

## [1.1.0] — 2026-12-12

### Added

- `ErrorHandler` implements kariricode/contract's
  `ErrorHandling\ErrorHandler` and `Incident` its `ErrorHandling\Incident`,
  without a change of signature: a component that may not require this
  package installs the net and reports through the port. kariricode/runtime
  4.1.0 takes it that way, through `Runtime::useErrorHandler()` or a
  container (ADR-006).
- ADR-006; SPEC-001 §1, §2, §3 and §9; the README's port example and limit;
  the supply chain section of SECURITY.md.

### Changed

- Requires kariricode/contract `^2.1 || ^3.05`, which kariricode/exception already
  brought; `composer.lock` resolves it at 2.15.0.
- The compatibility promise covers the two interfaces of the port (ADR-005,
  ADR-006).
- Docblocks and documents cite Specification 4.6, which 1.0.0 declared
  already, in place of V4.3.3; the sections cited are the same.
- QD-V460-COMPLIANCE measured again, on the CI run of pull request #3; the
  dependency review passes now that the dependency graph is enabled.

## [1.0.0] — 2026-12-12

### Added

- `ErrorHandler`, the process-level net of KaririCode Specification
  ADR-001, decision 6. `install()` takes an uncaught Throwable (reported,
  answered, exit status 255), a PHP error (thrown as an `ErrorException`
  where it was raised, unless `error_reporting()` silences it), a
  deprecation (reported once for each place) and a fatal error at shutdown
  (reported and answered, with 32 KiB reserved for it); `uninstall()`
  removes it (ADR-001, ADR-003).
- `handle()` for a worker loop and `report()` for an edge that answered a
  failure itself; a Throwable is reported once however often it arrives
  (ADR-002).
- `Incident` and `Disposition`: a failure, its classification by
  kariricode/exception, what became of it, and a correlation ID that is
  kept when safe and drawn anew otherwise.
- `Contract\Reporter`, with `Reporter\LoggerReporter` (PSR-3, at the level
  PSR-3 describes) and `Reporter\ErrorLogReporter` (the PHP error log, the
  default and the fallback).
- `Contract\Process` and `Process\PhpProcess`, the only class that calls
  PHP's error functions (ADR-003).
