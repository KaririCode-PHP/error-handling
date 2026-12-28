# Universal failure proof of concept

From a source checkout, run with PHP 8.4 CLI (ctype and mbstring), Git and network access.

```sh
sh tools/universal/prove.sh
```

For an offline run, set KARIRI_SOURCES to an absolute directory containing clean checkouts named after the repositories in [sources.lock](sources.lock). The script checks each revision. It exits nonzero on a pin mismatch, a policy violation or a failed invariant. No production autoloader, lockfile or global handler is modified. The script uses an isolated source loader because some pins are unreleased. It does not prove Composer solvability.

## What passed on 2026-12-28

ErrorHandling source from PR #9 at 5ae1ccd930a37318893c69999c9fb90a6f1ec6b5, Exception v3.0.1, Contract v2.17.4, HTTP v6.3.0, Console 6268f5c and gRPC 0eaff0d. Expectations follow [ADR-001](https://github.com/KaririCode-PHP/specification/blob/21e853c/adr/ADR-001-protocol-agnostic-error-model.md).

- All twelve categories produced the expected ProblemDetails response, gRPC Status, conventional exit and opt-in sysexit. Runtime changes from 500 to 503 with a known delay. Validation and quota results carry no Throwable.
- Each server failure used one concrete Incident across projections. Repeated reporting returned the same instance. Internal diagnostic sentinels stayed out of public fields. The CLI policy re-evaluates Category from the Throwable. No assertion of single classification across unrelated packages.
- The reporter and correlation provider threw. The original incident survived and two fallback records were captured. A throwing clientMessage produced a generic internal failure.
- In the overlapping Fiber control, both IDs were correct, yet one of two deliveries took the process fallback. The delivery guard is shared. Independent uninstalled handlers yielded zero fallback deliveries. The control is observational so future fixes can change it. The isolated case is mandatory.
- The same Throwable supplied to separate handlers produced two correctly correlated reports. A non-retaining reporter saw 1,000 unique errors. After explicit cycle collection zero keys were alive with the handler still present, and zero after teardown on PHP 8.4.29. This says nothing about peak memory, other PHP releases or reporters retaining incidents.

The experiment compares alternative projections in memory. A real operation chooses one transport. No socket, gRPC trailers, CLI subprocess, middleware integration, provider registration or Framework boot is implied. The proof does not install a second process net. The existing Contract Incident exposes only correlation. Passing a concrete Failure through a generic port remains an open integration decision.

## Validation boundary

Local PHPUnit 11.5.56 ran 140 tests with 337 assertions on PHP 8.4.29. The local runner used a temporary autoload bridge for source checkouts and nikic/php-parser 95d3450 from devkit.lock. The pinned DevKit 1.15.0 matched the workflow SHA-256 and spec:check passed eight checks against Specification 4.11.0 RC. This evidence does not substitute for the complete admission profile on CI.

## Migration check

Run `php tools/universal/policy.php path/to/package path/to/another` to inspect supplied manifests and any present locks. This conservative profile accepts caret constraints on 3.x and stable locked 3.x releases. Unrecognized ranges require review. A missing lock is reported as locked=0. A package without a direct requirement is checked for transitive lock entries. Composer resolution, nested package discovery and enforcement in other repositories remain separate steps.
