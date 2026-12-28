# KaririCode Error Handling

[![CI](https://github.com/KaririCode-PHP/error-handling/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/error-handling/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/error-handling)](https://packagist.org/packages/kariricode/error-handling)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%201-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.8.1-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.8.1)

The process-level net: uncaught exceptions, PHP errors and fatal errors, each reported once with a correlation ID.

Installed once, at the top of the front controller or the console script,
it takes what no edge caught. It reports each failure to a PSR-3 logger or
to the PHP error log, and answers it through a closure you give, with the
generic text a caller may read and the correlation ID. It encodes no
protocol: the HTTP, gRPC, GraphQL, WebSocket, SSE and console packages of
KaririCode answer the failures that reach their edges, and this package
takes the rest
([KaririCode Specification ADR-001](https://github.com/KaririCode-PHP/specification/blob/main/adr/ADR-001-protocol-agnostic-error-model.md),
decision 6).

## Contents

- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [What the net does](#what-the-net-does)
- [Reporting once](#reporting-once)
- [Correlation IDs](#correlation-ids)
- [Edges and worker loops](#edges-and-worker-loops)
- [In an application](#in-an-application)
- [Limits](#limits)
- [Conformance](#conformance)
- [Compatibility](#compatibility)
- [Development](#development)
- [Documentation](#documentation)
- [Security](#security)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [License](#license)

## Requirements

- PHP ^8.4
- `kariricode/contract` ^2.15, for the error-handling port that
  `ErrorHandler` and `Incident` implement (ADR-006)
- `kariricode/exception` ^2.1 || ^3.0, for the classification of a failure
- `psr/log` ^3.0, the interface only; `LoggerReporter` uses it

## Installation

```bash
composer require kariricode/error-handling
```

## Usage

Install the net, and a PHP warning becomes an exception; a failure handed
over is reported once and answered with the text a caller may read:

```php
use KaririCode\ErrorHandling\Contract\Reporter;
use KaririCode\ErrorHandling\ErrorHandler;
use KaririCode\ErrorHandling\Incident;

$log = new ArrayObject();     // what a PSR-3 logger receives through LoggerReporter
$answers = new ArrayObject(); // what the caller reads: stderr, an HTTP body
$errors = new ErrorHandler(
    reporter: new class ($log) implements Reporter {
        public function __construct(private ArrayObject $log) {}

        public function report(Incident $incident): void
        {
            $this->log[] = "{$incident->disposition->value}: {$incident->error->getMessage()}";
        }
    },
    respond: static function (Incident $incident) use ($answers): void {
        $answers[] = "{$incident->failure->message} Correlation ID: {$incident->correlationId}";
    },
    correlate: static fn(): string => 'req-42',
);
$errors->install();

try {
    file_get_contents('/nonexistent/settings.json');
} catch (ErrorException $warning) {
    assert($warning->getSeverity() === E_WARNING); // thrown where it happened
}

$errors->handle(new LogicException('Ledger 7 has no owner.')); // what a worker loop hands over

assert($log->getArrayCopy() === ['uncaught: Ledger 7 has no owner.']);
assert($answers->getArrayCopy() === ['The server could not complete the request. Correlation ID: req-42']);

$errors->uninstall();
```

In a console script, report to a PSR-3 logger and answer on stderr:

```php
// illustrative — the first lines of a console script
use KaririCode\ErrorHandling\Core\Reporter\LoggerReporter;
use KaririCode\ErrorHandling\ErrorHandler;
use KaririCode\ErrorHandling\Incident;

require __DIR__ . '/../vendor/autoload.php';

$errors = new ErrorHandler(
    reporter: new LoggerReporter($logger),
    respond: static function (Incident $incident): void {
        fwrite(STDERR, "{$incident->failure->message} Correlation ID: {$incident->correlationId}\n");
    },
);
$errors->install();

// An uncaught LogicException now writes, on stderr:
//   The server could not complete the request. Correlation ID: 4bf92f3577b34da6a3ce929d0e0e4736
// logs it as critical with the Throwable, and exits with status 255.
```

Without a reporter, incidents go to the PHP error log, the target of the
`error_log` ini setting. Without a respond closure, nothing is answered.

The respond closure writes what the caller may read: `$incident->failure`
is the classification of kariricode/exception, whose message is generic
for a fault of the server (a Runtime or uncategorised failure) and the
exception's own text only for a failure the caller can act on (Validation,
NotFound and the like). The Throwable itself, with its message and trace,
goes to the reporter only (Spec §23.6).

## What the net does

| What happens | The net | The process |
|---|---|---|
| A Throwable nothing caught | reports it as `uncaught`, answers it | ends with status 255 |
| A warning, a notice, a user error | throws an `ErrorException` where it was raised | goes on if that code catches it |
| A deprecation | reports it as `deprecated`, once for each file and line | goes on |
| An error silenced by `@` or by `error_reporting` | leaves it to PHP | goes on |
| A fatal error (`E_ERROR`, `E_PARSE`, `E_CORE_ERROR`, `E_COMPILE_ERROR`) | reports it as `fatal` at shutdown, answers it | ends with PHP's status, 255 |

Once a handler has run, PHP ends the CLI with status 0; the net exits with
255, the status PHP gives an uncaught Throwable without a handler, so a
script that died still looks failed to a shell, cron or CI (ADR-003).
`install()` reserves 32 KiB that the shutdown check frees first, so a
memory exhaustion leaves room to report it.

The package declares no exception of its own. The only Throwable it
creates is PHP's `ErrorException`, from a PHP error: code 0, the error's
severity, message, file and line.

`LoggerReporter` logs at the levels PSR-3 describes: critical for
`uncaught` and `fatal`, error for `answered`, warning for `deprecated`,
with the Throwable under the `exception` key (ADR-002).

## Reporting once

A Throwable is reported once, however often it reaches the net: through
the handlers, `handle()` or `report()`. The same incident comes back each
time:

```php
use KaririCode\ErrorHandling\Contract\Reporter;
use KaririCode\ErrorHandling\ErrorHandler;
use KaririCode\ErrorHandling\Incident;

$reported = new ArrayObject();
$errors = new ErrorHandler(
    reporter: new class ($reported) implements Reporter {
        public function __construct(private ArrayObject $reported) {}

        public function report(Incident $incident): void
        {
            $this->reported[] = "{$incident->disposition->value} {$incident->correlationId}";
        }
    },
    correlate: static fn(): string => 'req-42',
);

$error = new LogicException('Ledger 7 has no owner.');
$incident = $errors->report($error); // an edge answered it
$again = $errors->report($error);    // the same failure again

assert($again === $incident);
assert($reported->getArrayCopy() === ['answered req-42']);
assert($incident->failure->message === 'The server could not complete the request.');
```

When the reporter throws, the incident and the reporter's failure go to the
PHP error log under the same correlation ID; when the respond closure
throws, its failure is reported under the incident's ID.

## Correlation IDs

The `correlate` closure gives the ID of the current request or trace, the
one the caller will quote. An ID of 1 to 128 letters, digits, dots,
underscores or hyphens is kept; anything else, or no ID, is replaced by 32
random hexadecimal digits, so an ID taken from a request header can split
neither a log line nor a header (CWE-117):

```php
use KaririCode\ErrorHandling\Disposition;
use KaririCode\ErrorHandling\Incident;

$error = new RuntimeException('Connection refused.');
$kept = Incident::of($error, Disposition::Uncaught, '4bf92f3577b34da6a3ce929d0e0e4736');
$replaced = Incident::of($error, Disposition::Uncaught, "req-1\nuncaught Forged");

assert($kept->correlationId === '4bf92f3577b34da6a3ce929d0e0e4736');
assert(preg_match('/\A[0-9a-f]{32}\z/', $replaced->correlationId) === 1);
```

## Edges and worker loops

An edge that answers a failure in its own protocol reports it with
`report()`, so the net does not report it again if it escapes later. With
kariricode/http, give the problem-details middleware the net's report, and
let both read the same trace context:

```php
// illustrative — the HTTP edge answers, the net reports
use KaririCode\Http\Core\Middleware\ProblemDetailsMiddleware;

$errors = new ErrorHandler(reporter: $reporter, correlate: static fn(): ?string => $trace->traceId());

$app->pipe(new ProblemDetailsMiddleware(
    report: static function (\Throwable $error) use ($errors): void {
        $errors->report($error);
    },
    correlate: static fn(): ?string => $trace->traceId(),
));
```

A worker loop (a queue consumer, a RoadRunner or Swoole worker) hands each
failure to `handle()`, which reports and answers it but leaves the process
running:

```php
// illustrative — the loop goes on after a failed job
while (($job = $queue->next()) !== null) {
    try {
        $job->run();
    } catch (\Throwable $failure) {
        $errors->handle($failure);
    }
}
```

`ErrorHandler` and `Incident` implement kariricode/contract's
`ErrorHandling\ErrorHandler` and `ErrorHandling\Incident`, so a package
that may not require this one reaches the net through the contract
(ADR-006). kariricode/runtime 4.1 takes it that way,
`Runtime::boot()->useErrorHandler($errors)->run($kernel)`: `run()`
installs it, and each failed request is reported through it once. An edge
that knows only the port reports a failure and quotes its correlation ID:

```php
use KaririCode\Contract\ErrorHandling\ErrorHandler as ErrorHandlerContract;
use KaririCode\ErrorHandling\Contract\Reporter;
use KaririCode\ErrorHandling\ErrorHandler;
use KaririCode\ErrorHandling\Incident;

$reported = new ArrayObject();
$errors = new ErrorHandler(
    reporter: new class ($reported) implements Reporter {
        public function __construct(private ArrayObject $reported) {}

        public function report(Incident $incident): void
        {
            $this->reported[] = "{$incident->disposition->value} {$incident->correlationId}";
        }
    },
    correlate: static fn(): string => 'req-42',
);

// the edge holds the contract's type, not this package's
$edge = static fn(ErrorHandlerContract $net, Throwable $failure): string => $net->report($failure)->correlationId;

assert($edge($errors, new RuntimeException('Connection to db.internal refused.')) === 'req-42');
assert($reported->getArrayCopy() === ['answered req-42']);
```

## In an application

`Provider\ErrorHandlingServiceProvider` puts the net in a container of
kariricode/contract, such as kariricode/dependency-injection's, under the
contract's name and under this package's class, as one instance (ADR-007).
kariricode/runtime 4.1 takes it from there and installs it in `run()`. The
incidents go to the container's PSR-3 logger when `Psr\Log\LoggerInterface`
is bound, and to the PHP error log otherwise; the respond and correlate
closures are the provider's:

```php
// illustrative — needs kariricode/framework, kariricode/runtime and kariricode/dependency-injection
use KaririCode\ErrorHandling\Incident;
use KaririCode\ErrorHandling\Provider\ErrorHandlingServiceProvider;
use KaririCode\Framework\Core\Application\Application;
use KaririCode\Runtime\Provider\RuntimeServiceProvider;
use KaririCode\Runtime\Runtime;

$application = Application::create(
    basePath: dirname(__DIR__),
    environment: $environment,
    container: $container,
    providers: [
        new ErrorHandlingServiceProvider(
            respond: static function (Incident $incident): void {
                if (!headers_sent()) {
                    http_response_code(500);
                    header('Content-Type: application/json');
                }

                echo json_encode(['error' => $incident->failure->message, 'correlation_id' => $incident->correlationId]);
            },
            correlate: static fn(): ?string => $_SERVER['HTTP_X_REQUEST_ID'] ?? null,
        ),
        new RuntimeServiceProvider(),
        new AppServiceProvider(), // your routes, handlers and bindings
    ],
);
$application->boot();

$container->get(Runtime::class)->run($kernel); // installs the net, then serves
```

PHP-FPM and FrankenPHP fill `$_SERVER` for each request; under RoadRunner
and Swoole the closure above finds no header, and each incident gets a new
ID. The provider installs nothing: booting the application leaves PHP's
handlers, and PHPUnit's in a test, as they were. A console script installs
the net itself, with `$container->get(ErrorHandler::class)->install()`.

kariricode/framework 6.1 boots `ErrorHandlingServiceProvider` without being told: the
package declares it under `extra.kariricode.providers` of its
composer.json, and `PackageManifest` reads it from the installed
packages. An application that needs another configuration passes its own
instance to `PackageManifest::providers()`, which takes the place of the
declared one.

## Limits

- It encodes no protocol; the respond closure does (ADR-001). Under a web
  SAPI the closure must check `headers_sent()`: a status already sent
  cannot change.
- PHP prints a fatal error before any shutdown function runs: production
  needs `display_errors` off (Spec §23.9).
- There is no mask of its own: every error that `error_reporting()` lets
  through is thrown, except deprecations. Narrow `error_reporting` while
  legacy code still raises notices (ADR-001).
- A deprecation is reported once for each place for the life of the
  handler; a long-running worker reports it once per process (ADR-002).
- The reserve of 32 KiB covers a reporter that writes a line; a reporter
  that needs more memory after an exhaustion fails, and the incident falls
  back to the PHP error log (ADR-002).
- Under PHP-FPM an uncaught Throwable ends the request; the exit status
  only matters to the CLI (ADR-003).
- The contract's port has `install()` and `report()` only: an edge that
  knows only the port cannot call `handle()` or `uninstall()`, and reads
  the correlation ID of an incident, not its failure or disposition
  (ADR-006).
- `ErrorHandlingServiceProvider` binds the net and installs nothing: a
  process that never calls kariricode/runtime's `run()` or `install()` has
  no net (ADR-007).

## Conformance

This revision declares KaririCode Specification 4.8.1, ARFA 1.3 level 1 and
ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`). Its quality record,
measured on the CI run of the revision, is
[QD-V480-COMPLIANCE](docs/quality/QD-V480-COMPLIANCE.md).

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.8.1 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 1 |
| Error codes | none |

The ASVS 5.0 requirements, one by one, with the tests behind them:
[SECURITY.md](SECURITY.md#asvs-50-requirement-map).

## Compatibility

The 9 public types are tagged `@api` and covered: within 2.x, a release
does not remove or rename a type, a public method, a public property, a
constant or an enum case, and does not change a signature in a way that
breaks a caller (KaririCode Specification 4.8.1 §32.3). No type is
`@experimental` or `@internal`. The promise also covers the values of
`Disposition`, the PSR-3 level `LoggerReporter` gives each one, exit status
255 and the contract's interfaces that `ErrorHandler` and `Incident`
implement (ADR-006). It does not cover the wording of the records
`ErrorLogReporter` and `LoggerReporter` write, the generic texts, which
kariricode/exception owns, or performance.
[ADR-005](docs/adr/ADR-005-the-compatibility-promise.md) sets the promise.

## Development

The tools come from [KaririCode Devkit](https://github.com/KaririCode-PHP/devkit)
(`kcode`, ADR-004): `devkit.php` pins them, `devkit.lock` locks what they
install, and they run the configs committed at the root. Install kcode
1.14.2 once, on PHP 8.4, then:

```bash
composer install
kcode init          # installs the pinned tools into .kcode/
composer check      # every gate CI runs, in order
```

| Composer script | Runs | Checks |
|---|---|---|
| `cs-check`, `cs-fix` | `kcode cs:fix --check`, `kcode cs:fix` | PER Coding Style 3.0 |
| `phpstan` | `kcode run phpstan analyse` | PHPStan at level max, no baseline |
| `psalm` | `kcode run psalm` | Psalm at error level 1, no baseline |
| `complexity` | `kcode complexity` | the budgets of Spec §13 |
| `perf-audit` | `kcode perf:audit` | the loops of Spec §13.3 |
| `test`, `test-unit`, `test-integration`, `test-conformance` | `kcode test` | every suite, or one |
| `mutation` | `kcode run infection` | MSI and covered MSI of at least 80% |
| `check` | the scripts above, in CI order | every gate |
| `security` | `composer audit` of both locks, `kcode secret:scan` | advisories and secrets |
| `sbom` | `kcode sbom` | a CycloneDX 1.5 SBOM |
| `assure` | `kcode assure` | the gates of `check` and the dependency audit, as one decision |

Other kcode commands that serve this repository:

| Command | What it does |
|---|---|
| `kcode assure --plan` | prints the controls of the profile and runs nothing |
| `kcode assure --profile=fast` | style, static analysis, complexity and the loop audit, while working |
| `kcode spec:check` | checks `composer.json` and the root configs against the Specification |
| `kcode docs:examples:run` | runs the PHP examples of this README and of `docs/` |
| `kcode docs:verify`, `kcode docs:lint`, `kcode docs:references` | check the structure of the documentation, its Markdown, its local links and their anchors |
| `kcode --help` | lists every command of the installed kcode |

## Documentation

| Document | |
|---|---|
| [SPEC-001](docs/spec/SPEC-001-error-handling.md) | the handlers, the port and the provider, reporting once, reporters, correlation IDs |
| [ADR-001](docs/adr/ADR-001-the-process-level-net.md) | the process-level net |
| [ADR-002](docs/adr/ADR-002-report-once.md) | report once, with a correlation ID |
| [ADR-003](docs/adr/ADR-003-the-process-seam.md) | the process seam, and exit status 255 |
| [ADR-004](docs/adr/ADR-004-toolchain-through-kcode.md) | quality gates through kcode |
| [ADR-005](docs/adr/ADR-005-the-compatibility-promise.md) | the compatibility promise |
| [ADR-006](docs/adr/ADR-006-the-contract-port.md) | the contract's error-handling port |
| [ADR-007](docs/adr/ADR-007-the-service-provider.md) | the service provider |
| [ADR-008](docs/adr/ADR-008-specification-4-8-1.md) | Specification 4.8.1: the shape of failures, the inline overrides, no instruction lane |
| [QD-V480](docs/quality/QD-V480-COMPLIANCE.md) | measured gates of 2.1.0 |
| [QD-V460](docs/quality/QD-V460-COMPLIANCE.md) | measured gates of 2.0.0 |
| [SECURITY](SECURITY.md) | reporting, threat model, ASVS map |

## Security

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes;
please do not open a public issue. The threat model of the net, what the
caller reads and what the log keeps, is in the same file.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for the setup and the code rules.
Questions and bug reports go to
[GitHub issues](https://github.com/KaririCode-PHP/error-handling/issues);
pull requests must pass `composer check`.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](https://github.com/KaririCode-PHP/devkit/blob/main/LICENSE) © Walmir Silva / KaririCode Framework
