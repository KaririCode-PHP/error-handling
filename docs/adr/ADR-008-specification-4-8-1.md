# ADR-008 — Specification 4.8.1

**Status:** Accepted
**Date:** 2026-12-17

## Context

KaririCode Specification 4.8.1 asks of each component:

- **§8.4 (E-073 … E-076).** One final class per failure, built only by its
  named constructors, with a fixed text, typed data and the family of who
  can fix it.
- **E-077.** Each inline override (`@var`, `@psalm-suppress`,
  `@phpstan-ignore`, `assert()`, a cast that silences a finding) is fixed at
  its source or names beside it the tool limitation it works around.
- **§13.4 (E-078).** A component on the request path, or one that states a
  performance number, declares instruction lanes.
- **§18 (E-089), §19.8 (E-091).** Question names return `bool`; tests carry
  `#[Test]` and no `test` prefix.

2.0.0 raises no failure of its own: `src/` has no `Exception/` folder, and
`ErrorHandler` rethrows what it receives. It held two inline `@var` tags
that gave a reason but not the tool limitation, and one test whose name
did not read as a statement.

## Decision

1. **Inline overrides.** Both stay, with their limitation named beside
   them: `new WeakMap()` cannot carry its type arguments in PHP, and
   `BindableContainer::get()` returns `mixed`, as PSR-11's `get()` does, so
   neither PHPStan nor Psalm can tie the type of the PSR-3 entry to its id.
   `LoggerReporter`'s constructor keeps the check at run time.
2. **The shape of failures.** `ExceptionShapeTest` joins the conformance
   suite: with no exception class in `src/`, it holds that no method outside
   an exception returns one and that no name contradicts its declaration
   (§18).
3. **No instruction lane.** The component is not on the request path:
   `ErrorHandler` is installed once per process and runs only when PHP raises
   an error or an exception escapes, and the documentation states no
   performance number. The quality record says so in its Instruction counts
   row (E-078).
4. **Names.** The one test with a `test` prefix is renamed, and
   `TestNamesTest` keeps the rule (§19.8).

## Consequences

- No public type, behaviour or message changes; 2.1.0 is a minor release
  for the declaration of Specification 4.8.1 and the Devkit 1.9.0 PHAR,
  which CI checks by its SHA-256.

## Alternatives Considered

- **Remove the two `@var` tags.** Rejected: PHPStan and Psalm then report
  the `mixed` that `get()` returns and the `WeakMap<object, mixed>` that
  `new` builds, and no check at run time would add anything the constructor
  and the property type do not already hold.
- **Instruction lanes for the handlers.** Rejected: a lane counts a path
  every request takes, and these handlers run only on an error.

## References

- KaririCode Specification 4.8.1 §8.4, §13.4, §18, §19.8; errata E-073 …
  E-078, E-089, E-091, E-093.
- ADR-004, ADR-005, ADR-006, ADR-007.
