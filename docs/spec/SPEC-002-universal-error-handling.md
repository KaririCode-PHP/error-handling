# SPEC-002 — Universal error handling integration

**Status:** Proposed, not admitted
**Baseline:** Specification 4.8.1; ARFA 1.3 level 1; ASVS 5.0 level 1

The terms MUST and MUST NOT describe proposed acceptance requirements, not current implementation claims. Ecosystem Specification takes precedence.

| ID | Requirement |
|---|---|
| UEH-01 | A failure MUST use the existing Exception classification; no parallel taxonomy or transport dependency in ErrorHandling. |
| UEH-02 | A boundary MUST reuse the classified incident where available and encode it according to ecosystem ADR-001. |
| UEH-03 | Reporting MUST deduplicate the same incident within its operation; independent operations MUST NOT suppress one another. Define identity, retention and fallback semantics before changing the current WeakMap. No distributed exactly-once guarantee. |
| UEH-04 | Public output MUST contain only approved safe fields; raw Throwable, traces and secrets MUST NOT reach consumers. Internal diagnostics follow existing logging/redaction policy. |
| UEH-05 | Correlation MUST remain consistent within an operation and isolated across concurrent requests, jobs and streams; preserve existing validation and fallback. |
| UEH-06 | Process installation MUST remain explicit at the lifecycle boundary, idempotent and compatible with existing uninstall and fatal fallback behavior. |
| UEH-07 | Reporting or encoding failures MUST NOT recursively reenter the handler without bound; preserve original failure and use safe best-effort fallback. |
| UEH-08 | Adapters MUST respect committed responses, partial streams and protocol lifecycle; never emit a second terminal response. |
| UEH-09 | Framework integration MUST reuse existing provider, DI, Configurator and context contracts where applicable; named adapters are preferred, legacy closures remain supported. |
| UEH-10 | Queue retry/acknowledgement MUST remain transport-owned, respecting category, idempotency, retry budget and existing policy. |
| UEH-11 | Existing public signatures and behavior MUST remain compatible within the declared major version; additive contract changes require ecosystem approval. |
| UEH-12 | Success-path overhead and failure-path resource retention MUST be measured; instruction lanes must be reassessed under E-078. |

## Scope and non-goals

HTTP, Console, gRPC, GraphQL, WebSocket, SSE, Queue, Runtime and Framework integration. No new transport implementation, logging subsystem, retry engine, exception hierarchy or mandatory dependency on optional transports.

## Contract design gate

Inventory Contract ErrorHandling and Exception interfaces, Failure and Category, context providers and all edge consumers. Compare extending through additive interfaces versus reusing existing ports. Publish exact signatures and compatibility analysis in the ecosystem Specification before implementation. Do not expose raw Throwable through a public response view.

## Acceptance

All requirements must map to executable tests and pinned candidate commits. See [integration and admission plan](../quality/UNIVERSAL-ERROR-HANDLING-PLAN.md) and [ADR-009](../adr/ADR-009-universal-error-handling.md).
