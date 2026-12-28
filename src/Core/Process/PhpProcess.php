<?php

declare(strict_types=1);

namespace KaririCode\ErrorHandling\Core\Process;

use Closure;
use KaririCode\ErrorHandling\Contract\Process;

/**
 * The PHP process itself: each method is one call to PHP's error-handling
 * functions, and no other class of the package calls them (ADR-003).
 *
 * ARFA 1.3: the adapter of the Process port. Spec 4.6: final, without
 * state.
 *
 * Preconditions: none; under a web SAPI, what it installs lasts for the
 * request.
 *
 * Thread-safety: no state of its own; PHP keeps the hooks per process.
 *
 * Side effects: changes PHP's error and exception handler stacks and its
 * shutdown functions, writes to the PHP error log, and ends the process.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ErrorHandling\Core\Process\PhpProcess;
 *
 * $log = tempnam(sys_get_temp_dir(), 'log');
 * ini_set('error_log', $log);
 *
 * (new PhpProcess())->log('The ledger replica is behind.');
 *
 * assert(str_contains((string) file_get_contents($log), 'ledger replica'));
 * unlink($log);
 * ```
 *
 * References: ADR-003; the PHP manual, error handling functions.
 *
 * @see https://www.php.net/manual/en/ref.errorfunc.php
 *
 * @api
 */
final readonly class PhpProcess implements Process
{
    #[\Override]
    public function pushErrorHandler(Closure $handler): void
    {
        set_error_handler($handler);
    }

    #[\Override]
    public function popErrorHandler(): void
    {
        restore_error_handler();
    }

    #[\Override]
    public function pushExceptionHandler(Closure $handler): void
    {
        set_exception_handler($handler);
    }

    #[\Override]
    public function popExceptionHandler(): void
    {
        restore_exception_handler();
    }

    #[\Override]
    public function atShutdown(Closure $callback): void
    {
        register_shutdown_function($callback);
    }

    #[\Override]
    public function errorReporting(): int
    {
        return error_reporting();
    }

    #[\Override]
    public function lastError(): ?array
    {
        return error_get_last();
    }

    #[\Override]
    public function log(string $message): void
    {
        error_log($message);
    }

    #[\Override]
    public function terminate(int $status): never
    {
        exit($status);
    }
}
