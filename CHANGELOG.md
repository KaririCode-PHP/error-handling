# Changelog

All notable changes to this package are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the package
follows [Semantic Versioning](https://semver.org/).

## [Unreleased]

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
