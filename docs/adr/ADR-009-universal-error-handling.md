# ADR-009 — Universal error handling integration

**Status:** Proposed — pending ecosystem normative approval
**Date:** 2026-12-28

## Context

Ecosystem Specification ADR-001 decisions 1–6 require classify once, encode per protocol, and a protocol-independent process net. Local SPEC-001 and ADR-006 expose install/report and correlation only; README examples require manual closures. Universal handling means consistent incident processing across boundaries, not a universal wire encoder.

## Decision

1. Preserve the process net and existing public API. Reuse Exception classification and Contract ports; do not introduce a second taxonomy.
2. Use the concrete Incident only at a composition root that already knows ErrorHandling. The Contract port guarantees correlation only. A portable edge MUST NOT assume an additional property. Defer an additive port until an independent adapter needs it.
3. A process installs one net. Guard recursive reporting and PHP error handling on the current Fiber or main stack. Keep the incident cache per handler. Use distinct operations with their own uninstalled handlers when the same Throwable may cross operation boundaries. All edges of one operation share its handler. No provider change.
4. Preserve reporting identity within a handler. The edge owns terminal output and response commitment. The queue owns retry and acknowledgement. Retain conventional CLI exits, opt-in sysexits and uncaught process status 255.
5. Apply the [Exception baseline](../quality/EXCEPTION-3-BASELINE.md) to every consumer. Use the candidate from PR #9 for this experiment.

## Consequences

The [experiment](../../tools/universal/README.md) reproduced fallback diversion on the previous process-wide guard. The proposed next-major change permits overlapping calls and stores one entry per active stack. This alters observable reporter scheduling. Do not backport it silently. Shutdown reports a fatal failure first and then attempts every unfinished record. A record already delivered before suspension may appear twice. A shared downstream reporter must itself tolerate concurrency. If a supervisor re-reports an already answered failure via a different handler, object identity cannot prevent duplication. The supervisor must respect ownership.

## Alternatives Considered

- A global protocol switch duplicates the existing encoders and violates ecosystem ADR-001.
- A single mutable current correlation cannot model overlapping operations. Fiber-local IDs alone do not isolate the delivery guard.
- Replacing the WeakMap is unsupported by the measured collection result and could break incident identity.
- Extending Contract now would couple the experiment to a cross-package API migration before the composition rule is tested.

## References

- [Ecosystem ADR-001](https://github.com/KaririCode-PHP/specification/blob/main/adr/ADR-001-protocol-agnostic-error-model.md)
- [SPEC-001](../spec/SPEC-001-error-handling.md)
- [ADR-006](ADR-006-the-contract-port.md)
- [ADR-008](ADR-008-specification-4-8-1.md)
