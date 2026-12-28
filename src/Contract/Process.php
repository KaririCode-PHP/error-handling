<?php

declare(strict_types=1);

namespace KaririCode\ErrorHandling\Contract;

use Closure;
use Throwable;

/**
 * The hooks PHP keeps for the whole process, which a handler installs
 * itself in: the stacks of error and exception handlers, the shutdown
 * functions, the error level and the last error, the PHP error log and the
 * exit status. Every call to that global state goes through this port, so
 * the handler's logic runs in a test without touching the test runner's
 * own handlers (ADR-003).
 *
 * ARFA 1.3: a port at the process boundary. Spec 4.6: a capability
 * interface, named without a suffix (§16.3).
 *
 * Preconditions: pushErrorHandler() and pushExceptionHandler() stack a
 * handler on top of the installed one, and the pop methods remove the top
 * one; a shutdown callback cannot be removed.
 *
 * Thread-safety: PHP keeps these hooks per process, and per request under a
 * web SAPI; there is one implementation for each.
 *
 * Side effects: the implementation's; it changes PHP's handlers, writes to
 * the PHP error log and ends the process.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ErrorHandling\Contract\Process;
 * use KaririCode\ErrorHandling\ErrorHandler;
 *
 * // Records the log instead of touching PHP's global state, as a test does.
 * $process = new class implements Process {
 *     public array $records = [];
 *
 *     public function pushErrorHandler(Closure $handler): void {}
 *     public function popErrorHandler(): void {}
 *     public function pushExceptionHandler(Closure $handler): void {}
 *     public function popExceptionHandler(): void {}
 *     public function atShutdown(Closure $callback): void {}
 *     public function errorReporting(): int { return E_ALL; }
 *     public function lastError(): ?array { return null; }
 *     public function log(string $message): void { $this->records[] = $message; }
 *     public function terminate(int $status): never { throw new RuntimeException("exit {$status}"); }
 * };
 *
 * (new ErrorHandler(process: $process))->report(new RuntimeException('Payment declined'));
 *
 * assert(str_contains($process->records[0], 'Payment declined'));
 * ```
 *
 * References: ADR-003; the PHP manual: set_error_handler(),
 * set_exception_handler(), register_shutdown_function(), error_get_last().
 *
 * @see https://www.php.net/manual/en/ref.errorfunc.php
 *
 * @api
 */
interface Process
{
    /** @param Closure(int, string, string, int): bool $handler */
    public function pushErrorHandler(Closure $handler): void;

    public function popErrorHandler(): void;

    /** @param Closure(Throwable): void $handler */
    public function pushExceptionHandler(Closure $handler): void;

    public function popExceptionHandler(): void;

    /** @param Closure(): void $callback runs when the script ends, also after exit and after a fatal error */
    public function atShutdown(Closure $callback): void;

    /** The error_reporting() level: a bit that is off means the error is silenced, by the ini setting or by `@`. */
    public function errorReporting(): int;

    /** @return array{type: int, message: string, file: string, line: int}|null the error_get_last() record */
    public function lastError(): ?array;

    /** Writes one message to the PHP error log, the target of the `error_log` ini setting. */
    public function log(string $message): void;

    /** Ends the process with this exit status; the shutdown functions still run. */
    public function terminate(int $status): never;
}
