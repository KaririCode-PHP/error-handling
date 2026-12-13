# KaririCode Error Handling

[![CI](https://github.com/KaririCode-PHP/error-handling/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/error-handling/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/error-handling)](https://packagist.org/packages/kariricode/error-handling)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%201-blue)](SECURITY.md)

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
- [Limits](#limits)
- [Errors](#errors)
- [Conformance](#conformance)
- [Compatibility](#compatibility)
- [Development](#development)
- [Documentation](#documentation)
- [Security](#security)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [License](#license)

## Requirements

Requires PHP 8.4, `kariricode/exception` ^2.1 and `psr/log` ^3.0 (the
interface; only `LoggerReporter` uses it).

## Installation

```bash
composer require kariricode/error-handling
```

## Usage

```php
// illustrative — the first lines of a console script
use KaririCode\ErrorHandling\ErrorHandler;
use KaririCode\ErrorHandling\Incident;
use KaririCode\ErrorHandling\Reporter\LoggerReporter;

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
use KaririCode\Http\Middleware\ProblemDetailsMiddleware;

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

## Errors

The package declares no exception and claims no error codes. The only
Throwable it creates is PHP's `ErrorException`, from a PHP error: code 0,
the error's severity, message, file and line.

## Conformance

This revision declares KaririCode Specification 4.6.0, ARFA 1.3 level 1 and
ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`). Its quality record,
measured on the CI run of the revision, is
[QD-V460-COMPLIANCE](docs/quality/QD-V460-COMPLIANCE.md).

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.6.0 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 1 |
| Error codes | none |

The ASVS 5.0 requirements, one by one, with the tests behind them:
[SECURITY.md](SECURITY.md#asvs-50-requirement-map).

## Compatibility

The 8 public types tagged `@api` are covered: within 1.x, a release does
not remove or rename a type, a public method, a public property, a
constant or an enum case, and does not change a signature in a way that
breaks a caller (KaririCode Specification 4.6 §32.3). The text of a
record written by `ErrorLogReporter` or `LoggerReporter`, and performance,
are not part of the promise.

## Development

The toolchain comes from KaririCode Devkit (ADR-004): `devkit.php` pins
PHPUnit, PHPStan, Psalm, PHP-CS-Fixer and Infection, kcode installs them
into `.kcode/`, and they run the configs committed here. Install kcode
once, then:

```bash
composer install
kcode init          # installs the pinned tools into .kcode/
composer check      # style, PHPStan max, Psalm 1, complexity, tests, mutation
composer security   # composer audit of runtime and toolchain, secret scan
composer sbom       # CycloneDX 1.5 SBOM
```

`composer test-process` runs the scenarios that need a PHP process of
their own: an uncaught Throwable, a warning, a memory exhaustion (ADR-003).

## Documentation

| Document | |
|---|---|
| [SPEC-001](docs/spec/SPEC-001-error-handling.md) | the handlers, reporting once, reporters, correlation IDs |
| [ADR-001](docs/adr/ADR-001-the-process-level-net.md) | the process-level net |
| [ADR-002](docs/adr/ADR-002-report-once.md) | report once, with a correlation ID |
| [ADR-003](docs/adr/ADR-003-the-process-seam.md) | the process seam, and exit status 255 |
| [ADR-004](docs/adr/ADR-004-toolchain-through-kcode.md) | quality gates through kcode |
| [QD-V460](docs/quality/QD-V460-COMPLIANCE.md) | measured gates |
| [SECURITY](SECURITY.md) | reporting, threat model, ASVS map |

## Security

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes;
please do not open a public issue.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for the setup and the code rules.
Questions and bug reports go to
[GitHub issues](https://github.com/KaririCode-PHP/error-handling/issues);
pull requests must pass `composer check`.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](LICENSE) © Kariri PHP Framework
