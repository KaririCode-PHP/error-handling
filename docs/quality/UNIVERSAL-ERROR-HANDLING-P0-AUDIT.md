# P0 — Universal error handling source audit

**Status:** Partial; implementation blocked pending complete inventory and normative approval.
**Date:** 2026-12-28

## Release coordination

PR #9 (https://github.com/KaririCode-PHP/error-handling/pull/9) was open at observed head 5ae1ccd930a37318893c69999c9fb90a6f1ec6b5, base dae92b376d823971b8f413d02254166b6602d78d. Its description declares Specification 4.11.0, DevKit 1.15.0 and Exception ^3.0. Treat these as candidate declarations, not admission evidence. The initial proposal's 4.8.1 baseline describes the inspected main files, not the intended implementation target. Reconcile with admitted release before coding; do not modify PR #9 or weaken G6.

## Source evidence

Blob SHAs identify inspected content; these are not commit SHAs. Main files were fetched independently, not as a single atomic ecosystem snapshot.

| Repository/path | Blob SHA | Observation |
|---|---|---|
| contract/src/ErrorHandling/ErrorHandler.php | 222407467b5c3d93d45e9e26c0b490fc40a12771 | install and report only; report promises same incident per Throwable and no throw |
| contract/src/ErrorHandling/Incident.php | 660095b0c2aebeab058513c572fc6fbcec551d89 | correlationId only |
| exception/src/Failure.php | 329fb8369c39b2659649af5e6b10f9ef78367f69 | existing category, public message, code, violations, retry delay and internal cause; also handles non-Throwable outcomes |
| error-handling/src/Incident.php | dab1a013b601cac3f5fcecb5313a7038603fcb68 | concrete incident already carries Failure and Throwable |
| error-handling/src/ErrorHandler.php | 292e491be5fcd0f85021b0630530a5983525362f | WeakMap, global reporting guard, process lifecycle, separate report and handle |
| error-handling/src/Provider/ErrorHandlingServiceProvider.php | 281ac63206bdbcd74a90640394eb8d49d76e8feb | existing singleton and PSR-3 binding; constructor closures; boot does not install |
| http/src/Core/Middleware/ProblemDetailsMiddleware.php | aa83ef724d33d1b424c2c6ee6448c99865829650 | classifies independently; optional report and correlate callbacks; no reporter by default |
| grpc/src/Core/Handler/UnaryHandler.php | f56cbfd0ab026504a2edbc97f5be60d631827935 | classifies independently; optional onError defaults to no-op; reporter exceptions swallowed |
| runtime/README.md | 6cf96eed4d81ce3ee9f33858ce2d19552856b324 | documents RequestSandbox and existing error handler integration; source verification pending |
| console/README.md | 90a6ac05265e0288da3dfb95363f1b0a20d9dc29 | documents existing classification, telemetry and opt-in sysexits; source verification pending |

## Findings and minimal direction

F01: HTTP and gRPC already reuse the canonical classifier. Do not replace their encoders. When a callback reports to the process net, the latter constructs another Failure. Verify provider wiring before declaring application-wide missing logging.

F02: HTTP report and correlation are separate callbacks; a common correlation value is not enforced by this middleware. Verify configured integrations and fallback behavior. gRPC unary reporting is optional; inspect other handlers and metadata ownership.

F03: The existing shared incident port cannot expose Failure without a contract decision. Contract must not depend on Exception if that creates a cycle. Prefer reuse or an additive dependency-neutral view only if inventory proves necessary. Do not add mandatory members to existing interfaces.

F04: WeakMap values hold their Throwable keys through Incident and Failure. Retention is a hypothesis requiring a PHP 8.4/8.5 reproduction and worker benchmark, not a measured defect. The existing contract promises identity per Throwable; operation-scoped semantics in SPEC-002 require explicit compatibility review and normative approval.

F05: report deduplication does not imply response deduplication: handle calls answer each time. Distinguish telemetry identity from delivery ownership. Test repeated calls and committed transports before deciding whether changes are needed.

F06: Expected client faults and non-Throwable outcomes need classification but not mandatory incident logging. Preserve edge reporting policy and existing Failure::invalid/rateLimited. No synthetic exception solely to enter the net.

F07: PR #9 documents a Fiber reporting limitation and fixes classification failure fallback; inspect candidate source and tests before duplicating any work.

## Remaining P0

Pin exact repository commits; inspect PR #9 candidate and tests; inspect Console, Runtime, GraphQL, WebSocket, SSE, Queue, Framework, Configurator, Observability and DI source and provider wiring. Check ecosystem Specification 4.11.0 and Contract/Exception release compatibility. Record actual paths, SHAs and test results. No runtime code, contract changes, release or merge authorized by this audit. No tests or DevKit gates executed.
