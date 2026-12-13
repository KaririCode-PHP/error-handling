# QD-V460-COMPLIANCE: kariricode/error-handling

Quality record against KaririCode Specification 4.6.0 (§29.4), written from
measured runs: the CI run of pull request #2 at `7e1cee5` (2026-12-12),
[run 49050223729](https://github.com/KaririCode-PHP/error-handling/actions/runs/49050223729), on PHP 8.4.28 with KaririCode Devkit
1.8.0 (`kcode.phar`, SHA-256
`ceb1ad0875cf3ddeea85d073d5339d8b768903a0b3b40a8b9b3ce059338d025d`) and the
tools locked in `devkit.lock`. The component version is 1.0.0, released
from `5f1787f`; this revision changes no file under `src/`. It adds the
assurance profiles of `devkit.php`, the `perf-audit` and `assure` scripts
and ADR-005, and brings the README to the KaririCode README standard. The
commit that records this run adds only documentation: this record, and the
README's installation now that 1.0.0 is on Packagist.

**Status: PASS** — every §29.1 check that applies ran and passed.

**Standards:** Specification 4.6.0; ARFA 1.3 level 1; ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`).

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Code style | `composer cs-check` | 0 files to fix, @PER-CS3x0 | Found 0 of 22 files to fix | pass |
| Static analysis | `composer phpstan` | level max, 0 errors, no baseline | no errors | pass |
| Type coverage | `composer psalm` | error level 1, 0 errors, no baseline | no errors | pass |
| Complexity | `composer complexity` | §13 budgets | 45 methods within the §13 budgets of the Specification 4.6.0; 0 accepted breaches | pass |
| Algorithmic cost | `composer perf-audit` | 0 findings outside the baseline | 8 file(s) in 24 ms, 0 finding(s), 0 accepted by the baseline | pass |
| Unit tests | `composer test` | every suite passes; failOn* set | 92 tests, 212 assertions (unit, conformance, process) | pass |
| Mutation | `composer mutation` | MSI and covered MSI ≥ 80% | covered-code MSI 98%, mutation code coverage 100%, 2 escaped | pass |
| Security | `composer security` | no advisory; secret scan clean | no advisory, secret-scan: 0 finding(s) | pass |
| Specification | `kcode spec:check` | 0 failed | passed (8 passed, 0 warning(s), 0 failed, 0 incomplete) | pass |
| Examples (§17.3) | `kcode docs:examples:run` | 0 failed | 6 examples: 3 passed, 0 failed, 3 illustrative not run. | pass |
| Documentation (§17) | `kcode docs:verify`, `docs:lint`, `docs:references` | exit 0 for each | exit 0 for each | pass |

PHPStan and Psalm run without a baseline, and the `perf:audit` baseline is empty.
`kcode assure --plan` accepts the assurance profiles of `devkit.php`: the
standard profile runs nine controls, eight of them required (style, static
analysis, tests, mutation, complexity, performance, dependencies, secrets),
and `security-scan` is optional.

The suites are `unit`, `conformance` and `process`. The scenarios of
`process` run in PHP processes of their own (ADR-003), so they add no
coverage; `PhpProcess::terminate()` and `atShutdown()` run only there. The
same 92 tests pass on PHP 8.5.13 with the lowest dependencies the
constraints allow (the Tests job of the same run).

The two escaped mutants change nothing a caller can observe: `false`
instead of `true` as the marker of a reported place, which `isset()` reads
the same, and the `finally` that resets the reporting guard, unwrapped
where no Throwable can leave the `catch` before it.

## Reproduction

CI repeats every row above on each push to `main` and on each pull request
([run 49050223729](https://github.com/KaririCode-PHP/error-handling/actions/runs/49050223729)).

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
| Dependency review: the job runs now that the repository is public, and fails until the dependency graph is enabled in the repository settings (ADR-004) | author |
