# SPEC-002 — Universal error handling integration

**Status:** Proposed, not admitted
**Baseline:** Specification 4.11.0 (candidate 21e853c), Exception ^3.0; ARFA 1.3 level 1; ASVS 5.0 level 1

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

## Operational invariants

- UEH-13. All direct runtime and development consumers MUST target Exception 3.x. A later major requires its own admission. Every resolved graph MUST exclude earlier majors, including transitive packages. Packages with no use of Exception MUST NOT add a dependency to satisfy this rule.
- For one handler H and object E, repeated report(H,E) returns the identical incident with its first disposition. The key is object identity. Equal text or equal correlation does not imply equal incidents. A separate diagnostic for a broken classifier is a separate event.
- An operation may share the process handler for distinct errors with operation-local correlation. If operations may reuse one Throwable, each owns an uninstalled H. For overlapping operations A and B, suspending A inside its reporter MUST NOT divert B to fallback. A shared process net remains installed independently. The caller MUST consume the result or transfer ownership before reporting, never both report and hand off for another report.
- The lifecycle of a response is open, committed, then closed. Only the owner may transition from open to committed. At or after commitment a failure may be reported but cannot produce a replacement response. Repeated handle() calls can invoke the responder repeatedly.
- A rejected validation or quota result uses Failure::invalid or Failure::rateLimited with no synthetic Throwable. Production HTTP uses debug disabled. Public text and fields must be reviewed at their source, including violations and client-visible exception text.

## Contract design gate

Inventory Contract ErrorHandling and Exception interfaces, Failure and Category, context providers and all edge consumers. Compare extending through additive interfaces versus reusing existing ports. Publish exact signatures and compatibility analysis in the ecosystem Specification before implementation. Do not expose raw Throwable through a public response view.

## Acceptance

All requirements must map to executable tests and pinned candidate commits. See [integration and admission plan](../quality/UNIVERSAL-ERROR-HANDLING-PLAN.md) and [ADR-009](../adr/ADR-009-universal-error-handling.md).
