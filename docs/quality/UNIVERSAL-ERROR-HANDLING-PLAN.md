# Universal error handling — integration and admission plan

**Status:** Proposed. See [candidate evidence](../../tools/universal/README.md) and [UEH-13 inventory](EXCEPTION-3-BASELINE.md). Admission pending.

## Integration inventory

The following is a target responsibility matrix, not a verified implementation inventory.

| Component | Target | Evidence required |
|---|---|---|
| Contract / Exception | Shared port and classification | API inventory and compatibility tests |
| HTTP | RFC 9457, ADR-001 status matrix | NotFound 404, validation 422, safe 500, committed response |
| Console | Existing exit contract; opt-in sysexits | NotFound 66 when opted in, STDERR, uncaught process 255 |
| gRPC | Canonical status and metadata | NOT_FOUND, INVALID_ARGUMENT, INTERNAL and safe details |
| GraphQL | errors/extensions.code | partial data and safe error output |
| WebSocket | application message vs connection close | no unnecessary close; ADR-001 close codes |
| SSE | HTTP before stream; error event after start | no second HTTP response |
| Queue | category-aware disposition | retry limits, idempotency, permanent failure |
| Runtime | process net and operation lifecycle | worker reuse, fatal fallback |
| Framework / DI / Configurator | automatic wiring of available adapters | boot without global handler installation; optional packages absent |
| Logging / context | existing PSR-3 and correlation facilities | redaction, fallback, isolation |

## Traceability and acceptance scenarios

| Test ID | Requirements | Scenario |
|---|---|---|
| T01 | UEH-01,02 | same canonical failure across all installed edges; compare ADR-001 matrix |
| T02 | UEH-03,05 | same Throwable reported twice in one operation; reused across independent operations; concurrent fibers; bounded retention |
| T03 | UEH-04,07 | sensitive internal exception, reporter throws, fallback throws, malformed correlation |
| T04 | UEH-06 | install twice, uninstall, PHP subprocess fatal and uncaught exit |
| T05 | UEH-08 | committed HTTP, partial SSE/gRPC stream, WebSocket application error |
| T06 | UEH-09,11 | legacy closures, optional adapters, DI singleton identity, old consumer compatibility |
| T07 | UEH-10 | permanent/transient failures, exhausted budget, non-idempotent operation |
| T08 | UEH-12 | success baseline, failure throughput, memory under repeated jobs and deprecations |

## Ordered work

P0: pin main and open PR heads; inspect actual source, contracts, providers, consumers, tests and existing normative decisions. Record findings with paths and SHAs. Identify duplication and gaps; stop if existing behavior already satisfies a requirement.

P1: submit ecosystem normative amendment only where necessary; obtain approval. Agree API and versioning before coding.

P2: implement minimal core changes and named adapters in owning repositories; coordinate active branches. Integrate Framework and Skeleton without mandatory optional dependencies.

P3: execute cross-transport conformance, worker isolation, security, compatibility and benchmarks. Add complete Examples using actual Framework and ecosystem libraries.

P4: run admitted checksum-verified DevKit and repository-pinned tools; inspect actual CI profiles and required gates. Run documentation verification, composer check, security, assurance and applicable ARFA checks. Preserve all mandatory admission controls. Record candidate SHA, tool hashes, CI links, results and unresolved deviations. No merge or release while mandatory gates are blocked.

## References

[Ecosystem ADR-001](https://github.com/KaririCode-PHP/specification/blob/main/adr/ADR-001-protocol-agnostic-error-model.md); [SPEC-002](../spec/SPEC-002-universal-error-handling.md); [ADR-009](../adr/ADR-009-universal-error-handling.md).
