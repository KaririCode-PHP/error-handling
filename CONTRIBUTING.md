# Contributing

## Gates

```bash
composer install     # from composer.lock: kariricode/exception, contract, psr/log
kcode init           # install the toolchain pinned in devkit.php into .kcode/
composer check       # cs-check, phpstan (max), psalm (1), complexity, perf-audit, the suites, mutation
composer security    # audit of the runtime and the toolchain, secret scan, fail-closed tests
kcode test --group=fail-closed   # hostile input and faults that must end in a refusal
composer sbom        # CycloneDX 1.5 SBOM
kcode assure --profile=fast   # while working: style, analysis, complexity, loop audit
```

[KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`) installs the tools and runs this repository's configs (ADR-004). Install once, on PHP 8.4, the release that `.github/workflows/ci.yml` pins by version and SHA-256. Mutation testing needs pcov or Xdebug. `kcode assure --plan` prints the controls `devkit.php` selects for `kcode assure`.

## Code rules (KaririCode Specification 4.11.0)

- **Files.** `declare(strict_types=1)`, one type per file, PSR-4, PER Coding Style.
- **Type docblocks.** Each states the domain role, its preconditions, thread-safety and side effects, a usage example, references and an `@see` link (§17), and one tier of §32.3. The conformance suite checks the markers.
- **Prohibited.** Zero-argument getters, setters, `toArray()`/`fromArray()`, magic methods, static state, inheritance between the package's classes, error suppression with `@`.
- **The process.** Only `Core\Process\PhpProcess` calls PHP's process-wide error functions (`set_error_handler()`, `error_get_last()`, `error_log()`, `exit` and the rest); everything else goes through the `Process` port (ADR-003). The conformance suite checks it.
- **No protocol.** Imports stay within the package and kariricode/exception; PSR-3 only in `Core\Reporter\LoggerReporter` (ADR-001).
- **No exception of its own.** The package creates no Throwable but PHP's `ErrorException` (ADR-001).
- **Complexity.** Cyclomatic ≤ 10, cognitive ≤ 15, nesting ≤ 3, parameters ≤ 4 (§13). `tools/complexity-baseline.json` lists accepted breaches with their reasons; it may only shrink.
- **Tests.** Every bug fix ships with a test that fails without it. `tests/Support/FakeProcess` drives the handlers as PHP would; what only a real process shows goes to `tests/Integration/Process`.

## Decisions and releases

- **ADRs** go in `docs/adr/` with Status, Date, and the sections Context, Decision, Consequences, Alternatives Considered and References, in that order.
- **Commits** follow Conventional Commits.
- **Releases** follow Semantic Versioning. Tags should be signed (`git tag -s`).
