# ADR-009 — Universal error handling integration

**Status:** Proposed — pending ecosystem normative approval
**Date:** 2026-12-28

## Context

Ecosystem Specification ADR-001 decisions 1–6 require classify once, encode per protocol, and a protocol-independent process net. Local SPEC-001 and ADR-006 expose install/report and correlation only; README examples require manual closures. Universal handling means consistent incident processing across boundaries, not a universal wire encoder.

## Decision

1. Preserve the process net and existing public API. Reuse Exception classification and Contract ports; do not introduce a second taxonomy.
2. Investigate an additive, transport-neutral incident view exposing the existing classification and safe public message. Any shared contract change requires a separate approved ecosystem specification/Contract change before implementation.
3. Edges own encoding, response lifecycle and delivery; Queue owns acknowledgement/retry policy. ErrorHandling owns incident reporting and correlation. No dependency on protocol packages.
4. Prefer named, container-resolved adapters and existing configuration/context contracts over application closures. Retain existing closure compatibility.
5. Separate process lifecycle from per-operation state. No request context captured by a singleton. Preserve PHP exit 255 for uncaught process failures and existing opt-in CLI mappings.
6. Admission requires cross-package evidence, not merely local unit tests.

## Alternatives

Central protocol translator: rejected by ecosystem ADR-001. Independent edge classification/reporting: rejected because it permits drift. Replace existing interfaces in place: rejected for compatibility.

## Consequences

No runtime change in this proposal. Inventory consumers before choosing additive ports or versioning. Reassess instruction lanes if successful requests acquire new work. Existing ADRs remain authoritative until approved amendments.

## References

- [Ecosystem ADR-001](https://github.com/KaririCode-PHP/specification/blob/main/adr/ADR-001-protocol-agnostic-error-model.md)
- [SPEC-001](../spec/SPEC-001-error-handling.md)
- [ADR-006](ADR-006-the-contract-port.md)
- [ADR-008](ADR-008-specification-4-8-1.md)
