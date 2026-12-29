# QD-V4110-COMPLIANCE: kariricode/error-handling

Quality record of version 2.3.0 against KaririCode Specification 4.11.0 (§29.4).
The gates ran on 2026-12-28 on revision [`5ae1ccd93`](https://github.com/KaririCode-PHP/error-handling/commit/5ae1ccd930a37318893c69999c9fb90a6f1ec6b5),
with PHP 8.4.29, the official KaririCode DevKit 1.15.0 (`kcode.phar`, SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`) and the tools locked in `devkit.lock`.
The next commit adds these results and changes nothing else.

- **Status: PASS** (G1, G4 and G5)

**Standards:** Specification 4.11.0; ARFA 1.3 level 1; ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`).

G6, the security gate of §24, runs on the exact commit of the release, so its result cannot be
in this file: the GitHub release carries its evidence.

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Static analysis | `composer phpstan` | level max, no error, no baseline | no error | pass |
| Code style | `composer cs-check` | no file to fix (`@PER-CS3x0`) | 0 of 33 files | pass |
| Complexity | `composer complexity` | budgets of §13, cognitive complexity included | 51 methods within the budgets, 0 accepted | pass |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) | 10 files, 0 findings, 0 accepted | pass |
| Instruction counts | `kcode perf:cachegrind` | required on the request path or with a stated performance number (§13.4) | none declared: the README states no performance number, and the handlers run only when PHP raises an error or an exception escapes (E-078, ADR-008) | not applicable |
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 138 tests, 327 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 99.31% (143 of 144), domain 97.14% (34 of 35); branches: 98.35% (119 of 121), domain 93.10% (27 of 29), with the 20 PHP processes that the tests start; counted on a copy of `src/` in which the 2 unqualified calls of functions such as `substr()` have a leading backslash, because PHP 8.4 compiles each of them to two paths and the second one, a function of that name in the namespace, does not exist | pass |
| Mutation | `composer mutation` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 94%, 177 mutants, 10 not detected | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 26 tests, 65 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 46 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 8 checks passed, 0 warnings | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 14 run, 5 illustrative | pass |

## Reproduction

[CI run 52408487037](https://github.com/KaririCode-PHP/error-handling/actions/runs/52408487037) ran every check above except coverage,
which CI does not repeat. Coverage ran on the same revision in a container without network, with PCOV for lines and Xdebug for branches, PHP 8.4.27: `kcode test --coverage`, and PHPUnit with `--path-coverage`.

## Not automated

An independent reviewer decided these gates on 2026-12-28, on revision
`5ae1ccd930a37318893c69999c9fb90a6f1ec6b5`. The reviewer is an AI agent (Claude) that wrote
none of the changes. Another such agent had reviewed the library in depth before.

| Gate | Decision | What it rests on |
|---|---|---|
| G2, the content: C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6) | Accepted | This review read the README, SECURITY.md, SPEC-001, CONTRIBUTING.md and the 2.3.0 changelog section against the code, and ran what they say about exit codes, HTTP status, the raised memory limit, the fallback log and escaped text. Its text corrections say which respond closure has to change after the update, what install() costs a request, when an incident can stand in two logs, and that the closure receives the exception too and must not write it. |
| G3: a manual review for P0 issues | Accepted, no P0 | No critical defect. Both serious defects that the earlier review found were reproduced with 2.2.1 and are gone at this commit: of 288 runs that filled the memory with strings, arrays or objects, 2.2.1 reported and answered 38 and this commit all; and through PHP-FPM a request that ends on an uncaught exception, answered with status 200 by 2.2.1, gets 500. A status of the application's choice other than 200, a redirect and a closure that sets its own status stay as they were. install() takes about 0.03 ms and 80 KB of a request, handle() costs 3% to 17% more instructions than in 2.2.1 for a short message, depending on the reporter (Callgrind, PHP 8.4.21), and no memory is kept after 200,000 calls. |
| G4: the declared levels have evidence | Accepted | ARFA 1.3 level 1 and ASVS 5.0 level 1 agree in composer.json, README, SPEC-001 and SECURITY.md. Every test that the ASVS map names exists, and its rows on logging, log injection, the message for the caller, the last-resort handler, input validation and returned data agree with the code. |

Two things change for a user of 2.2.1. A respond closure that answers with status 200 on purpose has to set it now; the changelog and the README say so. A reporter that sends an incident and then ends the process leaves a second record in the PHP error log. Not covered: Windows, Apache, FrankenPHP and RoadRunner, a real logger package as the reporter after a memory exhaustion, and the full test suites, the static analysis and the mutation testing, which the reviewer did not repeat.
