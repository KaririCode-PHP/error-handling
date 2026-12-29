# QD-V480-COMPLIANCE: kariricode/error-handling

Quality record against KaririCode Specification 4.8.1 (§29.4), written from
measured runs: the CI run of `main` at `579f14c26e6b05ec409dd61e3bf87195468ed89a`
(2026-12-18), [run 50269878725](https://github.com/KaririCode-PHP/error-handling/actions/runs/50269878725), on PHP 8.4.29 with
KaririCode Devkit 1.9.0 (`kcode.phar`, SHA-256
`a60e91f4e53086d371afae19967cfca9de83092665de304c2cfe7f8d24176d4b`) and the
tools locked in `devkit.lock`. The component version is 2.2.0, released from this revision.

**Status: PASS** — every §29.1 check that applies ran and passed.

**Standards:** Specification 4.8.1; ARFA 1.3 level 1; ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`).

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Code style | `composer cs-check` | 0 files to fix, @PER-CS3x0 | Found 0 of 29 files to fix | pass |
| Static analysis | `composer phpstan` | level max, 0 errors, no baseline | no errors | pass |
| Type coverage | `composer psalm` | error level 1, 0 errors, no baseline | no errors | pass |
| Complexity | `composer complexity` | §13 budgets | 49 methods within the §13 budgets of the Specification 4.8.0; 0 accepted breaches | pass |
| Algorithmic cost | `composer perf-audit` | 0 findings outside the baseline | 9 file(s) in 18 ms, 0 finding(s), 0 accepted by the baseline | pass |
| Instruction counts | `composer perf-cachegrind` | required on the request path or with a stated performance number (§13.4) | not required: the handlers run only when PHP raises an error or an exception escapes, and no performance number is stated (ADR-008) | n/a |
| Unit tests | `composer test` | every suite passes; failOn* set | 109 tests, 251 assertions | pass |
| Mutation | `composer mutation` | MSI and covered MSI ≥ 80% | covered-code MSI 98%, mutation code coverage 100%, 2 escaped | pass |
| Security | `composer security` | no advisory; secret scan clean | no advisory, secret-scan: 0 finding(s) | pass |
| Specification | `kcode spec:check` | 0 failed | passed (7 passed, 1 warning(s), 0 failed, 0 incomplete) | pass |
| Examples (§17.3) | `kcode docs:examples:run` | 0 failed | 8 examples: 4 passed, 0 failed, 4 illustrative not run. | pass |
| Documentation (§17) | `kcode docs:verify`, `docs:lint`, `docs:references` | exit 0 for each | exit 0 for each | pass |

PHPStan and Psalm run without a baseline, and the `perf:audit` baseline is empty.
The warning of `kcode spec:check` says that kcode 1.9.0 checks against the
4.8.0 manifest it bundles while the component declares 4.8.1, a patch that
changes no rule (E-093).
`kcode assure --plan` accepts the assurance profiles of `devkit.php`: the
standard profile runs nine controls, eight of them required (style, static
analysis, tests, mutation, complexity, performance, dependencies, secrets),
and `security-scan` is optional.

The suites are `unit`, `integration` and `conformance`. The scenarios of
`tests/Integration/Process` run in PHP processes of their own (ADR-003), so they add no
coverage; `PhpProcess::terminate()` and `atShutdown()` run only there. The
Tests job of the same CI run passes them on PHP 8.5 with the lowest
dependencies the constraints allow.

The two escaped mutants change nothing a caller can observe: `false`
instead of `true` as the marker of a reported place, which `isset()` reads
the same, and the `finally` that resets the reporting guard, unwrapped
where no Throwable can leave the `catch` before it.

## Reproduction

CI repeats every row above on each push to `main` and on each pull request
([run 50269878725](https://github.com/KaririCode-PHP/error-handling/actions/runs/50269878725)).

## Not automated

Open, not scored (E-006):

- G2: the content criteria C1–C5 of the documentation, beyond the examples
  that run.
- G3: a manual review for P0 issues.
- The coverage floors of §19.5: CI does not publish a coverage report.

## Open items

| Item | Owner |
|---|---|
| Signed tag for the release (§32.2) | author |

## Dependency verification on 2026-12-28

PHP 8.4.28 and DevKit 1.14.2. The project lock still held Exception 2.x then;
2.3.0 requires `^3.0` only.
The locked suite passed 109 tests.
An isolated Composer resolution with Exception 3.0.0 and Contract 2.17.3 passed the same 109 tests.

Reproduce in a disposable checkout with `composer update kariricode/exception:3.0.0 kariricode/contract:2.17.3 -W` followed by `kcode test`.

This check does not establish release admission or change the declared conformance level.
