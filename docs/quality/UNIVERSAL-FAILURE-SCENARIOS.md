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

## Evidence on the Exception 3 candidate

S01–S02 passed in the unit suite. [The executable experiment](../../tools/universal/README.md) covers S03–S04 at the HTTP encoder, S05 through Console subprocesses and S06 at unary dispatch. The Composer mode also executes S04 through HTTP middleware. S07 checks overlapping Fibers, warning conversion and fatal shutdown. S08 exercises a throwing reporter. Wire metadata, Framework boot and end-to-end worker integration remain open. S09–S14 have no implementation claim.

See [the migration inventory](EXCEPTION-3-BASELINE.md) for package constraints. Admission still requires the complete DevKit profile.
