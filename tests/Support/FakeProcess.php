<?php

declare(strict_types=1);

namespace KaririCode\ErrorHandling\Tests\Support;

use Closure;
use KaririCode\ErrorHandling\Contract\Process;
use KaririCode\ErrorHandling\Contract\WebOutput;
use Throwable;

/**
 * A process the test drives: it keeps the handlers a handler installs, so
 * the test can call them, and records what PHP would have done.
 */
final class FakeProcess implements Process, WebOutput
{
    /** @var list<Closure(int, string, string, int): bool> */
    public array $errorHandlers = [];

    /** @var list<Closure(Throwable): void> */
    public array $exceptionHandlers = [];

    /** @var list<Closure(): void> */
    public array $shutdownCallbacks = [];

    public int $errorReporting = E_ALL;

    /** @var array{type: int, message: string, file: string, line: int}|null */
    public ?array $lastError = null;

    /** @var list<string> */
    public array $logged = [];

    public bool $logFails = false;

    /** How often what the script printed was discarded */
    public int $discards = 0;

    public bool $discardFails = false;

    #[\Override]
    public function pushErrorHandler(Closure $handler): void
    {
        $this->errorHandlers[] = $handler;
    }

    #[\Override]
    public function popErrorHandler(): void
    {
        array_pop($this->errorHandlers);
    }

    #[\Override]
    public function pushExceptionHandler(Closure $handler): void
    {
        $this->exceptionHandlers[] = $handler;
    }

    #[\Override]
    public function popExceptionHandler(): void
    {
        array_pop($this->exceptionHandlers);
    }

    #[\Override]
    public function atShutdown(Closure $callback): void
    {
        $this->shutdownCallbacks[] = $callback;
    }

    #[\Override]
    public function errorReporting(): int
    {
        return $this->errorReporting;
    }

    #[\Override]
    public function lastError(): ?array
    {
        return $this->lastError;
    }

    #[\Override]
    public function log(string $message): void
    {
        if ($this->logFails) {
            throw new \RuntimeException('The error log is not writable.');
        }

        $this->logged[] = $message;
    }

    #[\Override]
    public function discardUnsent(): void
    {
        if ($this->discardFails) {
            throw new \ErrorException('ob_end_clean(): Failed to discard buffer');
        }

        ++$this->discards;
    }

    #[\Override]
    public function terminate(int $status): never
    {
        throw new Terminated($status);
    }

    /** Calls the error handler on top, as PHP would for an error raised at that place. */
    public function raise(int $severity, string $message, string $file = '/app/src/Legacy.php', int $line = 7): bool
    {
        return $this->top($this->errorHandlers)($severity, $message, $file, $line);
    }

    /** Calls the exception handler on top, as PHP would for an uncaught Throwable. */
    public function throwUncaught(Throwable $error): void
    {
        $this->top($this->exceptionHandlers)($error);
    }

    /** Runs the shutdown callbacks, as PHP does when the script ends. */
    public function shutDown(): void
    {
        foreach ($this->shutdownCallbacks as $callback) {
            $callback();
        }
    }

    /**
     * @template T of Closure
     *
     * @param list<T> $handlers
     *
     * @return T
     */
    private function top(array $handlers): Closure
    {
        $top = end($handlers);

        return $top !== false ? $top : throw new \LogicException('No handler is installed.');
    }
}
