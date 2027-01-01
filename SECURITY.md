# Security Policy

## Policy boundaries

This policy covers official KaririCode releases and this repository's
published material. An upstream flaw is in scope even if first found in a
downstream application. Use synthetic data in reports; do not send credentials,
customer data, or production dumps.

Application teams review their integrations and operate their own deployments.
This policy does not offer incident response for third-party systems, a fixed
service level, or any additional warranty. It does not change the applicable
license, separate written agreements, or rights and obligations under
applicable law. This policy is not permission to test any system.

## Supported versions

| Version | Supported |
|---|---|
| 2.x | yes |
| < 2.0 | no |

## Reporting a vulnerability

Report it privately through GitHub's
[security advisories](https://github.com/KaririCode-PHP/error-handling/security/advisories/new),
or by e-mail to [security@kariricode.org](mailto:security@kariricode.org). Please do not open a public
issue.

## Risk-based remediation targets

For supported releases, a confirmed vulnerability in this package, in a runtime
dependency or in the tools that build a release is corrected within these
calendar days, counted from the day its severity is confirmed (ASVS 5.0 V15.1.1):

| Priority | Remediation target |
|---|---|
| Critical or actively exploited | Immediate triage; within 7 days |
| High | Within 30 days |
| Medium | Within 90 days |
| Low | Within 180 days |

They are targets, not guarantees. Specification §24.6 applies as well: a report is
acknowledged within 7 days and triaged within 14, in private, and disclosure is
coordinated. A stricter deadline of another policy comes first. An exception
records its reason, the mitigation, an owner and an expiry date.

## Threat model

The net runs when something already failed, and decides what the caller
reads and what the log keeps. It defends four things:

| Threat | Defence |
|---|---|
| The caller reads internals: a message with a path, a query or a secret, a stack trace (CWE-209) | the net writes nothing itself; the respond closure gets `Incident::$failure`, whose message is generic for a fault of the server (kariricode/exception, Specification ADR-001 decision 3) and for an exception whose own `clientMessage()` throws; the Throwable, in `Incident::$error`, is for the reporter, and the closure must not write it |
| A failure is lost: a reporter, a responder or the exception itself fails, memory runs out | the reporter's failure and the incident go to the PHP error log under one correlation ID; the responder's failure and that of a `clientMessage()` are reported; an incident whose reporter ends the process goes to the PHP error log at shutdown; `install()` loads the classes a report takes and reserves 64 KiB, or what `reserveMemory()` asks for, freed first at shutdown; what a memory exhaustion can still lose is in the README, *Limits* |
| A value forges a log line or a header (CWE-117) | a correlation ID that is not `[A-Za-z0-9._-]{1,128}` is replaced; `ErrorLogReporter` writes control characters, line separators and bidirectional controls as escapes in messages, class names and file names; the paths of the stack trace are written as PHP gives them |
| A script that died looks successful to a supervisor, a cache or a client | after an uncaught Throwable the installed handler exits with 255 (ADR-003), and a web request gets status 500 unless the application chose another than 200 |

Out of scope, by design:

- The display settings: PHP prints a fatal error before any shutdown
  function runs, so production keeps `display_errors` off (Spec §23.9).
- Redaction of what the logger stores: the logger's processors redact it
  (Spec §23.7); the Throwable reaches `LoggerReporter` as written.
- What the respond closure writes: the application writes it, and keeps
  to the failure's message and the correlation ID.

## ASVS 5.0 requirement map

The target is level 1; the rows above it are listed because the package
exists for them. ASVS verifies applications, so each row names what the
package does and what stays with the application. The requirement texts
are summarized here; the authoritative wording is in
[OWASP ASVS 5.0.0](https://github.com/OWASP/ASVS/tree/v5.0.0), chapters V2, V15
and V16.

| Requirement | Level | What the package does | Left to the application | Evidence |
|---|---|---|---|---|
| V16.3.4 unexpected errors are logged | 2 | every uncaught Throwable, fatal error and deprecation reaches the reporter, once, unless an endless recursion leaves PHP no room to call the net | give a reporter that reaches the log and fits in the 64 KiB reserved, or reserve more with `reserveMemory()` (README, *What the net does*) | `ErrorHandlerTest::anUncaughtThrowableIsReportedAnsweredAndEndsTheProcessWithStatus255`, `aFatalErrorIsReportedAndAnsweredAtShutdown`, `anEdgeThatKnowsOnlyTheContractsPortReportsOnceAndQuotesTheCorrelationId`; `InstalledNetTest`, among them `aMemoryExhaustionIsReportedAsFatalAtShutdownAndAnswered` |
| V16.4.1 log injection | 2 | correlation IDs restricted to `[A-Za-z0-9._-]{1,128}`; `ErrorLogReporter` escapes control characters, line separators and bidirectional controls in messages, class names and file names | a PSR-3 logger that encodes its fields | `IncidentTest::anUnsafeOrMissingIdIsReplacedByANewOne`, `ErrorLogReporterTest::aControlCharacterCannotForgeALine`, `aCharacterOutsideAsciiCannotForgeOrReorderALine` |
| V16.5.1 generic message to the consumer | 2 | `Incident::$failure` holds the text for the caller, generic for a fault of the server, apart from the Throwable in `Incident::$error` | write only `$incident->failure->message` and the correlation ID | `IncidentTest::theIncidentKeepsTheThrowableWhatBecameOfItAndItsClassification`, `InstalledNetTest::anUncaughtThrowableIsReportedOnceAnsweredWithoutItsMessageAndEndsWithStatus255` |
| V16.5.4 a last-resort handler | 3 | `install()` takes every unhandled Throwable and fatal error and keeps its details for the log; a worker loop calls `handle()` and goes on | install it before anything else runs | `InstalledNetTest`, `HttpStatusTest` |
| V2.2.1 input is validated against an expected structure | 1 | a correlation ID from a request is kept only when it matches `[A-Za-z0-9._-]{1,128}`; anything else is replaced | validate the rest of the request | `IncidentTest::anUnsafeOrMissingIdIsReplacedByANewOne`, `ErrorHandlerTest::withoutAUsableIdTheIncidentGetsANewOne` |
| V15.3.1 only the needed data is returned | 1 | the caller's text and the correlation ID are kept apart from the Throwable, which goes to the reporter | write only `$incident->failure->message` and the correlation ID | `InstalledNetTest::anUncaughtThrowableIsReportedOnceAnsweredWithoutItsMessageAndEndsWithStatus255` |

## Supply chain

- Runtime dependencies: `kariricode/contract`, the error-handling port that
  `ErrorHandler` and `Incident` implement (ADR-006); `kariricode/exception`,
  the classification of a failure, which builds on the contract alone;
  `psr/log`, the interface `LoggerReporter` writes to.
- `composer.lock` is committed. `composer security` validates the manifest,
  audits the runtime lock and the toolchain lock (`.kcode/composer.lock`)
  for advisories, scans the tree for secrets and runs the fail-closed tests
  (`kcode test --group=fail-closed`).
- `composer sbom` writes a CycloneDX document; CI keeps it as a build
  artifact.
- CI installs kcode with a verified checksum, pins every action by its full
  commit SHA and runs the dependency review on pull requests.
- Release tags are created and signed by the maintainer (Specification 4.11.0
  §32.2).
