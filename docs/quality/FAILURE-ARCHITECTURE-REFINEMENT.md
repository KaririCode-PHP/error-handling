# Failure architecture refinement — Exception 3.x

**Update 2026-12-28.** See the [measured experiment](../../tools/universal/README.md) and [consumer inventory](EXCEPTION-3-BASELINE.md) for superseding evidence. The original agenda below records the hypotheses.

Status: proposed; not normative approval. 2026-12-28.

## Source evidence
Exception main declares 3.x-dev and Specification 4.11.0 (composer blob 8e9a67069b3a796101e44309723026d585022e88). Failure blob 329fb8369c39b2659649af5e6b10f9ef78367f69 and Category blob 8661c1cec05a10ef0172cb429ce7c4cb8e563fc2 expose the existing immutable model and twelve categories. Contract ErrorHandler blob 222407467b5c3d93d45e9e26c0b490fc40a12771 promises same incident per Throwable and no throw; Incident blob 660095b0c2aebeab058513c572fc6fbcec551d89 exposes correlation only. Specification ADR-001 blob d65260608ad552391ce34aa879545c374a642fda is accepted and owns protocol mappings. Framework composer blob f09d8559ed844bad401d037dcf921ee0170be971 still declares Exception ^2.1 and optional protocol composition. Blob hashes are not a pinned atomic snapshot.

## Decisions proposed
1. Preserve Failure, Category, existing result objects and protocol encoders. Outcome, failure, incident, recovery, representation and telemetry are responsibilities, not proposed new types.
2. First integrate the existing report(Throwable): Incident port at edges; use returned correlation for the response. Do not extend Contract merely to avoid a second pure classification. Measure classification cost and verify potentially stateful ClientSafe implementations before considering an additive capability. No Contract dependency on Exception.
3. Failure contains cause; never serialize the complete object as public output. Explicit projection at the protocol boundary. Review client-safe text and validation violation producers; category alone is not proof of safe content.
4. isClientFault is not a severity, security audit, retry or blame policy. Existing ADR-001 retry matrix remains normative; propose a clarification that category is necessary but not sufficient for retry when effects are uncertain. Do not silently change matrix cells.
5. Distinguish operation, attempt, trace and incident identity. Correlation is not a unique incident ID. Do not change same-Throwable identity semantics without normative approval. Test retained keys via WeakReference and non-retaining reporter, and separately test interleaved Fibers and same Throwable across operations.
6. Preserve existing process install/uninstall, fatal handling, exit 255 and CLI opt-in. Protocol boundary owns response commitment; report never emits a response. Existing handle semantics remain unchanged.
7. Prefer named provider wiring using existing container contracts. Optional ErrorHandling must not become mandatory for Framework or protocol libraries. Inspect actual composition root before adding configuration keys.
8. Exception ^3.0 only for this migration; resolve admitted versions and lockfiles with DevKit. Coordinate PR #9 before editing runtime code.

## Acceptance experiments
A01 HTTP internal failure: one operational report, returned incident correlation matches encoded response, no internal cause in body.
A02 expected validation and rate-limit results: no synthetic Throwable, correct protocol response, existing audit policy preserved.
A03 reporter or correlation provider throws: original response semantics survive; fallback bounded. Check classification callback failure separately.
A04 worker: two interleaved operations with distinct contexts; no cross-context reporting suppression. Non-retaining reporter plus WeakReference and GC for retention test; do not assert unmeasured memory thresholds.
A05 repeated Throwable: existing identity contract holds; distinguish repeated report from repeated response.
A06 retry: category, remaining deadline, attempt budget and known safe effect jointly determine eligibility; unknown effect requires reconciliation.
A07 stream commitment: no second headers or terminal response; protocol owns close.
A08 optional package absence: framework boots without ErrorHandling; no new dependency cycle.
A09 cross-protocol: table-driven cases from accepted ADR-001, including GraphQL partial data and CLI legacy exit policy.
A10 performance: compare baseline and candidate success path, failure path and worker retention under same PHP/DevKit configuration; use existing normative thresholds.

## Study agenda
Use RFC 9457 (public HTTP projection), W3C Trace Context (correlation), OpenTelemetry recording errors (recovered attempts), Google SRE cascading failures (retry budgets), and gRPC status guidance (retry level) as research references. These references are a reading agenda, not newly verified literature in this iteration. Reconcile each proposal with central Specification before implementation.

## Sequence
Rebase or coordinate with PR #9 after its admission; pin exact Exception 3 release, Contract and DevKit. Implement minimal HTTP/Runtime vertical slice with existing port and named wiring, then verify A01–A05/A08. Expand to other protocols and recovery only after evidence. No production changes, tests executed or admission claimed in this refinement.
