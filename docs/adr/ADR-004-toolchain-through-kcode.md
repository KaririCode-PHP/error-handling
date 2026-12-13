# ADR-004 — Quality Gates through KaririCode Devkit, with the Root Configs

**Status:** Accepted
**Date:** 2026-12-12

## Context

KaririCode Specification 4.6.0 §29.1 asks for style, PHPStan at level max,
Psalm at level 1, complexity budgets, tests, a mutation score of at least
80, a security check, the configuration check of `kcode spec:check`, the
algorithmic cost of §13.3 and the examples of §17.3 that run; §32 asks for
a committed lock, an SBOM and CI actions pinned by commit SHA. The
ecosystem installs its toolchain with KaririCode Devkit, whose kcode runs a
component's committed configs when `devkit.php` sets
`'root_configs' => true`.

## Decision

- No `require-dev`. `devkit.php` pins PHPUnit 11.5.56, PHPStan 2.3.7 with
  tomasvotruba/cognitive-complexity 1.2.0, Psalm 6.19.1, PHP-CS-Fixer
  3.95.27 and Infection 0.35.5; kcode installs them into `.kcode/`, and
  `devkit.lock` pins what it installs.
- The configs live at the root (`phpstan.neon`, `psalm.xml`,
  `phpunit.xml.dist`, `infection.json5`, `.php-cs-fixer.dist.php`) and point
  into `.kcode/vendor/`. `kcode complexity` checks the §13 budgets,
  `kcode secret:scan` the tracked files, `kcode sbom` writes a CycloneDX 1.5
  SBOM.
- `composer check` runs every gate in CI order; `composer security` audits
  the runtime lock and the toolchain lock.
- `composer.lock` is committed with the runtime only.
- CI installs kcode 1.8.0 by version and SHA-256, runs the gates on PHP 8.4
  and the suites on PHP 8.5 with the lowest dependencies the constraints
  allow. Dependency review runs on pull requests once the repository is
  public and its dependency graph is on, in the repository settings: GitHub
  offers it to a private repository only with GitHub Code Security or
  Advanced Security.
- PHPUnit has three suites: `unit`, `conformance`, and `process`, whose
  scenarios run in a PHP process of their own (ADR-003).
- Each check of Spec §29.1 keeps its Composer script name, `perf-audit`
  included, so CI and a local run call the same thing; `devkit.php` names
  the `kariricode` quality profile, which Devkit since 1.4.0 picks from the
  package name only as a compatibility bridge.
- `kcode assure` runs the gates of `composer check` as one decision: the
  `fast` profile adds complexity and the loop audit to style and static
  analysis, and `standard` adds complexity, the loop audit, mutation and the
  secret scan to its style, analysis, tests and dependency audit. CI checks
  the profiles with `kcode assure --plan`, and the documentation with
  `kcode docs:verify`, `docs:lint` and `docs:references`.

## Consequences

- The same gates and commands as kariricode/exception, http, sse and the
  rest of the ecosystem.
- `composer install` alone does not bring the tools; contributors install
  kcode once (README, CONTRIBUTING).

## Alternatives Considered

- **Tools in `require-dev`.** Rejected: their dependencies would enter the
  component's lock and audit surface, and versions would drift between
  components.
- **kcode's generated configs.** Rejected: the committed configs are what
  the Specification and the conformance tests read.

## References

- KaririCode Specification 4.6.0 §13, §17.3, §29.1, §32.
- kariricode/sse ADR-004 (the same setup).
- https://cyclonedx.org/specification/overview/
