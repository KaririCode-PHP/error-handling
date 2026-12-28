# Universal failure scenarios

Status: executable core scenarios added; cross-package scenarios pending implementation and admission.

| ID | Scenario | Expected result | Owners |
|---|---|---|---|
| S01 | Two operations reuse a handler with distinct failures | distinct incidents and correlation, generic public message | ErrorHandling |
| S02 | Two boundaries report the same Throwable | one report and shared correlation | Contract, ErrorHandling |
| S03 | HTTP expected validation failure | RFC 9457 client response, no operational incident | HTTP, Exception |
| S04 | HTTP internal failure | 500, safe body, incident correlation matches response | HTTP, ErrorHandling |
| S05 | Console failure | safe stderr, existing exit policy | Console |
| S06 | gRPC failure | canonical status and safe metadata | gRPC |
| S07 | Worker interleaving | no cross-operation correlation or suppression | Runtime, Async, Observability |
| S08 | Reporter unavailable | fallback preserves original incident | ErrorHandling, Logging |
| S09 | Nested retries | bounded attempts and deadline | Queue, Service Client, Async Primitives |
| S10 | Unknown external effect | reconcile rather than blindly retry | ORM, Service Client, Idempotency |
| S11 | Partial batch | checkpoint and individual outcomes | DataFlow, Queue |
| S12 | Stream already committed | no second terminal response | SSE, gRPC, WebSocket |
| S13 | Tenant isolation | no cross-tenant diagnostics or public data | Tenancy, Logging |
| S14 | AI tool denied or budget exhausted | controlled outcome without unauthorized effect | MCP, AI Platform |

S01 and S02 are implemented in tests/Unit/UniversalFailureScenarioTest.php using existing fixtures and ports. They have not been executed. S03–S14 are acceptance scenarios, not implemented tests in this commit.

## Compatibility blocker

Observed HTTP main requires Exception ^3.0, ErrorHandling main requires ^2.1, and PR #9 is the coordinated upgrade candidate. Framework main was previously observed requiring ^2.1. Do not fake a Composer resolution or alter lockfiles without the admitted DevKit. Complete the dependency upgrade and approved contract design before production cross-package wiring. Preserve existing APIs and PR #9.

## Validation

Run the repository's admitted checksum-pinned DevKit with composer test-unit, composer check and composer security; execute all mandatory admission gates on the exact candidate. No results claimed here.
