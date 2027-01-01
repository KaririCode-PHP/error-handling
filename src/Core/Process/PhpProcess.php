<?php

declare(strict_types=1);

namespace KaririCode\ErrorHandling\Core\Process;

use Closure;
use KaririCode\ErrorHandling\Contract\Process;
use KaririCode\ErrorHandling\Contract\WebOutput;
use Throwable;

/**
 * The PHP process itself: each method is one call to PHP's error-handling
 * functions, and no other class of the package calls them (ADR-003). A
 * handler that pushExceptionHandler() installs finds HTTP status 500 when the
 * request has no other yet, the status PHP gives an uncaught Throwable that
 * no handler takes. discardUnsent() empties the output buffers of such a
 * request and takes away the status line that PHP writes after a fatal error,
 * so that http_response_code() can still change the status.
 *
 * ARFA 1.3: the adapter of the Process and WebOutput ports. Spec 4.6: final, without
 * state.
 *
 * Preconditions: none; under a web SAPI, what it installs lasts for the
 * request.
 *
 * Thread-safety: no state of its own; PHP keeps the hooks per process.
 *
 * Side effects: changes PHP's error and exception handler stacks and its
 * shutdown functions, sets the status of a web request that ends on an
 * uncaught Throwable, empties output buffers, writes to the PHP error log,
 * and ends the process.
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
 * References: ADR-003, ADR-009; the PHP manual, error handling functions.
 *
 * @see https://www.php.net/manual/en/ref.errorfunc.php
 *
 * @api
 */
final readonly class PhpProcess implements Process, WebOutput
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
        set_exception_handler(static function (Throwable $error) use ($handler): void {
            // As PHP does without a handler; 200 is the status nobody chose, and the CLI has none
            if (http_response_code() === 200 && !headers_sent()) {
                http_response_code(500);
            }

            $handler($error);
        });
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
    public function discardUnsent(): void
    {
        $status = http_response_code();

        if (!is_int($status) || headers_sent()) {
            return;
        }

        for ($level = ob_get_level(); $level > 1; --$level) {
            ob_end_clean();
        }

        // The outermost stays open, for a closure that ends it, and for its compression header
        if (ob_get_level() === 1) {
            ob_clean();
        }

        // After a fatal error PHP has written the status line, which http_response_code() does not change, and
        // PHP 8.5 warns about the attempt; header() with another status takes the line away
        header(header: 'X-Status: ' . $status, replace: true, response_code: $status === 200 ? 500 : 200);
        header_remove('X-Status');
        http_response_code($status);
    }

    #[\Override]
    public function terminate(int $status): never
    {
        exit($status);
    }
}
