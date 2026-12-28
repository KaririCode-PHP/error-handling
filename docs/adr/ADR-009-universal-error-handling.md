# ADR-009 — Universal error handling integration

**Status:** Proposed — pending ecosystem normative approval
**Date:** 2026-12-28

## Context

Ecosystem Specification ADR-001 decisions 1–6 require classify once, encode per protocol, and a protocol-independent process net. Local SPEC-001 and ADR-006 expose install/report and correlation only; README examples require manual closures. Universal handling means consistent incident processing across boundaries, not a universal wire encoder.

## Decision

1. Preserve the process net and existing public API. Reuse Exception classification and Contract ports; do not introduce a second taxonomy.
2. Use the concrete Incident only at a composition root that already knows ErrorHandling. The Contract port guarantees correlation only. A portable edge MUST NOT assume an additional property. Defer an additive port until an independent adapter needs it.
3. A process installs one net. A concurrent operation with a suspending reporter owns a separate, uninstalled handler. All boundaries of that operation share it. Release it when the operation ends. The process net remains the last resort. This is a proposed composition rule, not a change to the provider.
4. Preserve reporting identity within a handler. The edge owns terminal output and response commitment. The queue owns retry and acknowledgement. Retain conventional CLI exits, opt-in sysexits and uncaught process status 255.
5. Apply the [Exception baseline](../quality/EXCEPTION-3-BASELINE.md) to every consumer. Use the candidate from PR #9 for this experiment.

## Consequences

A reporter suspending on one Fiber can divert an unrelated report to fallback on a shared handler. The [experiment](../../tools/universal/README.md) isolates delivery without changing the process hooks or adding a runtime dependency. It costs a handler per active operation that needs reporting. A shared downstream reporter must itself tolerate concurrency. If a supervisor re-reports an already answered failure via a different handler, object identity cannot prevent duplication. The supervisor must respect ownership.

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
