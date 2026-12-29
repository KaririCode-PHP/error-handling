# Universal failure proof of concept

From a source checkout, run with PHP 8.4 CLI (ctype and mbstring), Git and network access.

```sh
sh tools/universal/prove.sh
```

For an offline run, set KARIRI_SOURCES to an absolute directory containing clean checkouts named after the repositories in [sources.lock](sources.lock). The script checks each revision. It exits nonzero on a pin mismatch, a policy violation or a failed invariant. No production autoloader, lockfile or global handler is modified. The script uses an isolated source loader because some pins are unreleased. For Composer resolution and real dispatch, use the additional mode below.

## What passed on 2026-12-28

ErrorHandling candidate based on PR #9 at 5ae1ccd930a37318893c69999c9fb90a6f1ec6b5, Exception v3.0.1, Contract v2.17.4, HTTP v6.3.0, Console 6268f5c and gRPC 0eaff0d. Expectations follow [ADR-001](https://github.com/KaririCode-PHP/specification/blob/21e853c/adr/ADR-001-protocol-agnostic-error-model.md).

- All twelve categories produced the expected ProblemDetails response, gRPC Status, conventional exit and opt-in sysexit. Runtime changes from 500 to 503 with a known delay. Validation and quota results carry no Throwable.
- Each server failure used one concrete Incident across projections. Repeated reporting returned the same instance. Internal diagnostic sentinels stayed out of public fields. The CLI policy re-evaluates Category from the Throwable. No assertion of single classification across unrelated packages.
- The reporter and correlation provider threw. The original incident survived and two fallback records were captured. A throwing clientMessage produced a generic internal failure.
- In the overlapping Fiber control, both IDs were correct, yet one of two deliveries took the process fallback. The delivery guard is shared. Independent uninstalled handlers yielded zero fallback deliveries. The candidate now requires zero diversions in both cases. Three tests failed on the original guard and passed after isolating it, including warning conversion and recovery of two suspended deliveries after a fatal error.
- The same Throwable supplied to separate handlers produced two correctly correlated reports. A non-retaining reporter saw 1,000 unique errors. After explicit cycle collection zero keys were alive with the handler still present, and zero after teardown on PHP 8.4.29. This says nothing about peak memory, other PHP releases or reporters retaining incidents.

## Composer and boundary checks

Run from the repository root with the absolute path to a Composer PHAR.

```sh
COMPOSER_PHAR=/absolute/path/composer.phar sh tools/universal/prove.sh
```

The full mode also requires PDO SQLite and ext-tokenizer. Composer 2.11.4 resolved 19 packages in a temporary project using local path repositories and the source pins. Release versions are matched by commit against the gRPC, Console and Runtime locks. ErrorHandling, Console, gRPC, DependencyInjection, Runtime and Idempotency are development candidates. Resolution runs offline after source acquisition. No production manifest changes or Packagist release availability are implied.

- HTTP runs ProblemDetailsMiddleware against a throwing PSR-15 handler. A fresh RequestReport per request forwards the returned port correlation into the 500 body. The middleware and handler still classify independently.
- UnaryHandler dispatches a registered gRPC service. An internal failure yields one report, an empty payload and generic INTERNAL status. Network framing and trailers remain outside the test.
- Two PHP subprocesses execute Console Application with PublicCommandErrors. They assert exit 1 and 70 respectively, empty stdout and an exact stderr line containing the ID seen by the reporter. The middleware handles command execution only. Standard Console diagnostics can include original messages. This experiment does not change Console defaults or cover parsing and startup errors.

## Runtime and DI

The [Runtime candidate](https://github.com/KaririCode-PHP/runtime/commit/62a4c57caa1f18200950ad137c4ea8855cfd4681) passes a generated incident ID to the response factory. The Composer check sends two failures through the same RequestCycle and compares each X-Correlation-ID header with its matching ErrorHandling record. The JSON body remains unchanged.

With the pinned Runtime and DependencyInjection candidates, five PHP CLI subprocesses run the actual PhpFpmDriver through RuntimeFactory. Each checks the failure metric, HTTP status, exact emitted bytes and the number of PSR-3 error records. The driver runs against PHP superglobals. No FPM server or socket is required.

| Case | Required observation |
|---|---|
| optional | Without registering ErrorHandlingServiceProvider, the runtime logs once and emits a generic 500. The package is still installed. |
| failed | The provider binds the Contract port and concrete singleton to the same instance. The log quotes the operation ID. The header carries it outside the generic body. The CLI subprocess checks the body and log, while the PSR-7 check verifies the header. |
| rethrow | A boundary reports and rethrows the same object. The runtime records one failed request and no duplicate incident. |
| buffered | Before commitment the driver discards stray private output and emits a generic 500. |
| committed | After explicitly flushing an event and checking headers_sent(), the status stays 200 and no second body appears. |

## Interrupted batch and reconciliation

Four independent processes share a temporary SQLite claim store and a second SQLite ledger representing a remote provider. The ledger has no uniqueness constraint. The test uses a controlled PSR clock. It exercises KaririCode Idempotency PdoStore, with no broker and no remote payment service.

1. Commit a claim before each effect. Checkpoint the first receipt. Lose the second reply after recording its effect. Report DeadlineExceeded once and exit 75 without releasing the claim.
2. At one second observe Outstanding. Replay the first receipt from its checkpoint.
3. At 61 seconds observe Interrupted. Reconcile the second receipt against the ledger and complete the recovered claim. A stale completion must fail.
4. At 62 seconds replay both receipts. Reject a changed fingerprint. A different scope using the same key gets no payload. Count exactly two effects.

Timeout and expiry alone do not authorize another external call. This proof only covers a confirmed effect. An unavailable or ambiguous provider requires a separate pending reconciliation path. The scope checks cover idempotency keys only. They do not prove log isolation or authorization.

Framework boot remains open. The proof does not install a second process net. The existing Contract Incident exposes only correlation. Passing a concrete Failure through a generic port remains an open integration decision.

## Validation boundary

Local PHPUnit 11.5.56 ran 143 tests with 345 assertions on PHP 8.4.29. The final suite ran via kcode test in a separate clean export using composer.lock and devkit.lock. Style, complexity (51 methods), documentation and PHPStan max passed. Psalm level 1 passed with --threads=1 because the parallel worker IPC socket was unavailable. The pinned DevKit 1.15.0 matched the workflow SHA-256 and spec:check passed eight checks against Specification 4.11.0 RC. This evidence does not substitute for the complete admission profile on CI.

## Migration check

Run `php tools/universal/policy.php path/to/package path/to/another` to inspect supplied manifests and any present locks. This conservative profile accepts caret constraints on 3.x and stable locked 3.x releases. Unrecognized ranges require review. A missing lock is reported as locked=0. A package without a direct requirement is checked for transitive lock entries. Composer resolution, nested package discovery and enforcement in other repositories remain separate steps.
