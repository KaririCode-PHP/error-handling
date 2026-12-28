# Ecosystem failure architecture — research and evolution

Status: proposed research, not normative approval or implementation evidence.
Date: 2026-12-28.

## Evidence and scope

Organization repository listing inspected; archived repositories excluded from proposed work. Composer manifests inspected for async-primitives, eventloop, async, dataflow, processor-pipeline, circuit-breaker, service-client, idempotency, observability, queue, logging, framework, configurator, mcp, ai-platform, ai-agent, webhook, orm and database. protocol-gateway composer.json returned 404. These are manifest observations, not a full source audit. See P0 audit for source-level evidence. Mixed Exception ^2.x/^3.0 and Specification 4.8.1/4.9.0/4.11.0 require a resolved compatibility graph. ai-agent declares draft specs only.

## Research hypotheses and ownership

| ID | Opportunity | Existing owners | Acceptance experiment |
|---|---|---|---|
| R01 | Separate expected outcomes, incidents, cancellation and terminal failure | Contract, Exception, Validation, Framework | identical canonical semantics without logging expected outcomes |
| R02 | Bound nested retry amplification and deadlines | Async Primitives, Service Client, Queue, Circuit Breaker, Rate Limiter | nested retry budget and deadline tests; no duplicate effects |
| R03 | Async failure ownership and context isolation | Async, EventLoop, Runtime, Observability | rejected promises, task cancellation, interleaved Fibers, bounded memory |
| R04 | Unknown effect outcomes and transaction consistency | Database, ORM, Queue, Idempotency, Service Client, Redis | lost acknowledgement, rollback, outbox replay, reconciliation; HTTP idempotency is not a generic guarantee |
| R05 | Safe localized public errors | I18n, Exception, HTTP, Console | stable codes, safe parameters, locale fallback |
| R06 | Telemetry semantics and cardinality | Logging, Observability, ErrorHandling | single exception record, correlated spans, recovered operation not marked failed, bounded labels, exporter failure isolation |
| R07 | Security and tenant isolation | Security, Authenticator, Authorization, Tenancy, Sanitizer, Logging | no secret or cross-tenant disclosure; audit event independent of operational log policy |
| R08 | Partial delivery and batch outcomes | DataFlow, Processor Pipeline, Queue, SSE, WebSocket, gRPC | checkpoints, partial success, no duplicate terminal response |
| R09 | AI and MCP failure integration | MCP, AI Platform, AI Agent, AI Knowledge | budget exhaustion, denied tool, invalid output, uncertain effect; preserve protocol and epistemic invariants |
| R10 | Developer experience and contract enforcement | Framework, Configurator, DI, CLI, Examples, DevKit, Specification | default wiring without application callbacks, optional package absence, cross-package tests |
| R11 | Remote failure translation | Service Client, Webhook, protocol packages | untrusted remote messages never promoted to trusted local diagnostics or public text |
| R12 | Bootstrap and degraded operation | Dotenv, Configurator, DI, Class Discovery, Runtime, ErrorHandling | invalid configuration, unavailable logger, startup failure, graceful shutdown |

## Constraints

No new package, universal exception superclass, central protocol encoder, global mutable context or retry engine without evidence and approved ADR. Keep dependency direction toward Contract; avoid cycles. Distinguish operation, attempt, incident and trace identity; no distributed exactly-once claim. Preserve public API and admitted normative requirements. Reuse existing ports before proposing new ones. Never retry unknown side effects merely because a category is transient.

## Research basis

- OpenTelemetry recording errors: https://opentelemetry.io/docs/specs/semconv/general/recording-errors/ (development guidance; distinguish recovered operations and avoid duplicate exception records).
- OpenTelemetry error handling: https://github.com/open-telemetry/opentelemetry-specification/blob/main/specification/error-handling.md (telemetry failure isolation).
- Existing ecosystem Specification ADR-001 remains authoritative. Further literature review planned: RFC 9457, W3C Trace Context, Google SRE cascading failures, structured concurrency, transactional outbox and idempotency semantics. No claim that these additional references were reviewed in this iteration.

## Execution order

P0-A: inventory all active packages and classify producer, boundary, recovery, telemetry, composition or tooling roles. Pin commit and manifest hashes, resolve dependency compatibility and coordinate PR #9.
P0-B: inspect actual source for R01–R12; map existing contracts and tests; record gaps separately from hypotheses.
P1: approve only minimal normative amendments and cross-package compatibility decisions.
P2: deliver HTTP/Console/Runtime vertical slice with existing Framework, then gRPC and other boundaries.
P3: async isolation, recovery coordination, transaction semantics and telemetry conformance.
P4: optional integrations including AI/MCP, I18n and security; add executable Examples.
P5: admitted DevKit, cross-package CI, fault-injection and performance evidence, exact candidate SHA and independent review. No merge or release with mandatory gate blocked.

No runtime code or tests changed; no gates executed.
