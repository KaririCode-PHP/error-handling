<?php

declare(strict_types=1);

namespace KaririCode\ErrorHandling;

use Closure;
use ErrorException;
use Fiber;
use KaririCode\Contract\ErrorHandling\ErrorHandler as ErrorHandlerContract;
use KaririCode\ErrorHandling\Contract\Process;
use KaririCode\ErrorHandling\Contract\Reporter;
use KaririCode\ErrorHandling\Contract\WebOutput;
use KaririCode\ErrorHandling\Core\Process\PhpProcess;
use KaririCode\ErrorHandling\Core\Reporter\ErrorLogReporter;
use stdClass;
use Throwable;
use WeakMap;

/**
 * The process-level net: once installed, it takes what nothing else caught,
 * an uncaught Throwable, a PHP error or a fatal error at shutdown, reports
 * each failure once and answers it through the respond closure, whatever
 * protocol the process serves (KaririCode Specification ADR-001, decision
 * 6; ADR-001).
 *
 * - An uncaught Throwable is reported as Uncaught, answered, and ends the
 *   process with exit status 255, the status PHP gives it when no handler
 *   is installed; once a handler has run, PHP would exit with 0 (ADR-003).
 *   For the same reason a web request gets HTTP status 500 before the respond
 *   closure runs, unless the application chose another, and what the script
 *   left in its output buffers is no part of the answer (ADR-009).
 * - A PHP error that error_reporting() lets through, so not one silenced by
 *   `@` or by the ini setting, is thrown as an ErrorException where it
 *   happened. A deprecation is reported once for each place that raises it,
 *   and the code goes on.
 * - A fatal error (E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR) is
 *   reported as Fatal at shutdown and answered. install() loads the classes
 *   that takes and reserves 64 KiB and room for 32 objects, which are freed
 *   first, so a memory exhaustion leaves room to report it; reserveMemory()
 *   asks for more, and the README says what common loggers take.
 * - report() is for an edge that answered a failure itself, and handle()
 *   for a worker loop that hands one over. Both report a Throwable once,
 *   however often it arrives, and return its incident (ADR-002).
 *
 * ARFA 1.3: the default handler of Definition 4.3.1, at the boundary of the
 * process: each error is handled by exactly one handler. Spec 4.6:
 * final; its state is the installation and what it has reported.
 *
 * Preconditions: install() once, as early as the front controller or the
 * console script allows. The respond closure writes only what the caller
 * may read: the failure's message, generic for a fault of the server (Spec
 * §23.6), and the correlation ID; never the Throwable's own message. The
 * correlate closure returns the ID of the current request or trace; when it
 * returns anything but a safe ID, or throws, the incident gets a new one.
 *
 * Thread-safety: one per process, used from its thread.
 *
 * Side effects: install() and uninstall() change PHP's error and exception
 * handlers and register a shutdown function. The handlers report through
 * the reporter, answer through the respond closure, and end the process
 * after an uncaught Throwable.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ErrorHandling\ErrorHandler;
 * use KaririCode\ErrorHandling\Incident;
 *
 * $answer = '';
 * $errors = new ErrorHandler(
 *     respond: static function (Incident $incident) use (&$answer): void {
 *         $answer = "{$incident->failure->message} Correlation ID: {$incident->correlationId}";
 *     },
 *     correlate: static fn (): string => 'req-42',
 * );
 * ini_set('error_log', '/dev/null');   // where the default reporter writes
 *
 * $errors->install();
 * try {
 *     trigger_error('Stock below zero', E_USER_WARNING);
 * } catch (ErrorException $thrown) {   // an installed net throws PHP errors where they happen
 * }
 * $errors->handle(new RuntimeException('SQLSTATE: password rejected'));   // a worker loop's failure
 * $errors->uninstall();
 *
 * assert(isset($thrown));
 * assert(str_ends_with($answer, 'Correlation ID: req-42'));
 * assert(!str_contains($answer, 'password'));   // the caller never reads the Throwable's message
 * ```
 *
 * It implements kariricode/contract's ErrorHandling\ErrorHandler, the port
 * through which kariricode/runtime installs it and reports each failed
 * request (ADR-006).
 *
 * References: KaririCode Specification ADR-001 (decision 6); ADR-001,
 * ADR-002, ADR-003, ADR-006, ADR-009; Spec 4.6 §23.6; OWASP ASVS 5.0 V16.5.4.
 *
 * @see https://www.php.net/manual/en/function.set-exception-handler.php
 *
 * @api
 */
final class ErrorHandler implements ErrorHandlerContract
{
    private const int FATAL = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR;

    private const int DEPRECATION = E_DEPRECATED | E_USER_DEPRECATED;

    private const int UNCAUGHT_EXIT_STATUS = 255;

    /** What the net itself and a small reporter take; the least that install() reserves */
    private const int RESERVED_BYTES = 65536;

    /** One object for so many bytes: 32 in 64 KiB, three for the incident and the others for what a logger creates */
    private const int BYTES_PER_OBJECT = 2048;

    private readonly ErrorLogReporter $fallback;

    private readonly Reporter $reporter;

    /** @var WeakMap<Throwable, Incident> the incident of each Throwable already reported */
    private WeakMap $incidents;

    /** @var array<string, array<int, true>> file => line => true, for each place whose deprecation is reported */
    private array $deprecations = [];

    private bool $installed = false;

    private bool $shutdownRegistered = false;

    /** @var WeakMap<object, array{Incident, int|false}> the incident that a reporter works on and the ID of the process that called it, by the Fiber it runs in, or by this handler outside of one */
    private WeakMap $delivering;

    private int $reservedBytes = self::RESERVED_BYTES;

    /** @var list<stdClass|string> */
    private array $reserved = [];

    /**
     * @param Reporter|null $reporter where incidents go; the PHP error log when null
     * @param (Closure(Incident): void)|null $respond answers an Uncaught or a Fatal incident to the caller
     * @param (Closure(): mixed)|null $correlate the ID of the current request or trace
     */
    public function __construct(
        ?Reporter $reporter = null,
        private readonly ?Closure $respond = null,
        private readonly ?Closure $correlate = null,
        private readonly Process $process = new PhpProcess(),
    ) {
        $this->fallback = new ErrorLogReporter($process);
        $this->reporter = $reporter ?? $this->fallback;
        /** @var WeakMap<Throwable, Incident> $incidents PHP cannot write the type arguments of `new WeakMap()` (E-077) */
        $incidents = new WeakMap();
        $this->incidents = $incidents;
        /** @var WeakMap<object, array{Incident, int|false}> $delivering PHP cannot write the type arguments of `new WeakMap()` (E-077) */
        $delivering = new WeakMap();
        $this->delivering = $delivering;
    }

    /**
     * Has install() reserve so many bytes, in place of 64 KiB, for a reporter and a respond closure that need more
     * after a memory exhaustion. Called before install(); a smaller number keeps the 64 KiB, which the net itself needs.
     */
    public function reserveMemory(int $bytes): void
    {
        $this->reservedBytes = max(self::RESERVED_BYTES, $bytes);
    }

    /** Stacks the error and exception handlers on PHP's and registers the shutdown check; again, it does nothing. */
    #[\Override]
    public function install(): void
    {
        if ($this->installed) {
            return;
        }

        $this->process->pushErrorHandler($this->onError(...));
        $this->process->pushExceptionHandler($this->onUncaught(...));

        if (!$this->shutdownRegistered) {
            $this->process->atShutdown($this->onShutdown(...));
            $this->shutdownRegistered = true;
        }

        $this->reserve();
        $this->installed = true;
    }

    /** Removes both handlers; the shutdown check stays registered but does nothing until the next install(). */
    public function uninstall(): void
    {
        if (!$this->installed) {
            return;
        }

        $this->process->popExceptionHandler();
        $this->process->popErrorHandler();
        $this->release();
        $this->installed = false;
    }

    /** Reports a Throwable nothing caught, once, and answers it; whether the process goes on is the caller's choice. */
    public function handle(Throwable $error): Incident
    {
        $incident = $this->incidentOf($error, Disposition::Uncaught);
        $this->answer($incident);

        return $incident;
    }

    /** Reports, once, a failure an edge answered itself; its incident carries the correlation ID to quote. */
    #[\Override]
    public function report(Throwable $error): Incident
    {
        return $this->incidentOf($error, Disposition::Answered);
    }

    private function onUncaught(Throwable $error): never
    {
        $this->answerAlone($this->incidentOf($error, Disposition::Uncaught));
        $this->process->terminate(self::UNCAUGHT_EXIT_STATUS);
    }

    private function onError(int $severity, string $message, string $file, int $line): bool
    {
        // Inside a reporter, PHP's own handling takes the error: reporting it would recurse
        if ($this->isReporting() || ($this->process->errorReporting() & $severity) === 0) {
            return false;
        }

        $error = new ErrorException(message: $message, code: 0, severity: $severity, filename: $file, line: $line);

        if (($severity & self::DEPRECATION) === 0) {
            throw $error;
        }

        $this->deprecated($error);

        return true;
    }

    private function onShutdown(): void
    {
        $this->release();

        if (!$this->installed) {
            return;
        }

        $last = $this->process->lastError();

        if ($last !== null && ($last['type'] & self::FATAL) !== 0) {
            $this->answerAlone($this->incidentOf(new ErrorException(message: $last['message'], code: 0, severity: $last['type'], filename: $last['file'], line: $last['line']), Disposition::Fatal));
        }

        // Last, because such a record may be what exhausted the memory
        foreach ($this->delivering as $place => $unfinished) {
            $this->recordUnfinished($place);
        }
    }

    private function deprecated(ErrorException $notice): void
    {
        $file = $notice->getFile();
        $line = $notice->getLine();

        if (isset($this->deprecations[$file][$line])) {
            return;
        }

        $this->deprecations[$file][$line] = true;
        $this->incidentOf($notice, Disposition::Deprecated);
    }

    private function incidentOf(Throwable $error, Disposition $disposition, ?string $correlationId = null): Incident
    {
        $known = $this->incidents[$error] ?? null;

        if ($known !== null) {
            return $known;
        }

        $incident = Incident::of(error: $error, disposition: $disposition, correlationId: $correlationId ?? $this->correlationId());
        $this->incidents[$error] = $incident;
        $this->deliver($incident);
        $cause = $incident->failure->cause;

        // Another cause than the Throwable is what its classification threw
        if ($cause !== null && $cause !== $error) {
            $this->incidentOf(error: $cause, disposition: Disposition::Uncaught, correlationId: $incident->correlationId);
        }

        return $incident;
    }

    private function deliver(Incident $incident): void
    {
        // A reporter that reports from inside report() reaches the PHP error log, not itself
        if ($this->isReporting()) {
            $this->fallBack($incident);

            return;
        }

        $this->delivering[$this->place()] = [$incident, getmypid()];

        try {
            $this->reporter->report($incident);
            unset($this->delivering[$this->place()]);
        } catch (Throwable $failure) {
            $this->fallBack($incident, Incident::of(error: $failure, disposition: Disposition::Uncaught, correlationId: $incident->correlationId));
            unset($this->delivering[$this->place()]);
        } finally {
            // Still there only when PHP destroys a Fiber that the reporter had suspended
            $this->recordUnfinished($this->place());
        }
    }

    /**
     * Whether this code runs inside a reporter. One that suspended its Fiber waits, and what runs meanwhile is not
     * part of it; any other one is further up in this call, also when it started the Fiber that runs now.
     */
    private function isReporting(): bool
    {
        foreach ($this->delivering as $place => $unfinished) {
            if (!$place instanceof Fiber || !$place->isSuspended()) {
                return true;
            }
        }

        return false;
    }

    /** Read at each use: a variable would tie the Fiber to its own stack, and PHP could destroy it only as a cycle. */
    private function place(): object
    {
        return Fiber::getCurrent() ?? $this;
    }

    /** Nobody knows whether the reporter sent it, and twice is better than never; the process that called it decides. */
    private function recordUnfinished(object $place): void
    {
        [$incident, $process] = $this->delivering[$place] ?? [null, null];
        unset($this->delivering[$place]);

        if ($incident !== null && $process === getmypid()) {
            $this->fallBack($incident);
        }
    }

    private function fallBack(Incident ...$incidents): void
    {
        foreach ($incidents as $incident) {
            try {
                $this->fallback->report($incident);
            } catch (Throwable) {
                // The PHP error log is the last destination: nothing is left to report its failure to
            }
        }
    }

    /** Answers a failure that ended the script: what it printed before is no part of the answer. */
    private function answerAlone(Incident $incident): void
    {
        if ($this->respond !== null && $this->process instanceof WebOutput) {
            try {
                $this->process->discardUnsent();
            } catch (Throwable) {
                // A buffer that refuses it stays in front of the answer
            }
        }

        $this->answer($incident);
    }

    private function answer(Incident $incident): void
    {
        if ($this->respond === null) {
            return;
        }

        try {
            ($this->respond)($incident);
        } catch (Throwable $failure) {
            $this->incidentOf(error: $failure, disposition: Disposition::Uncaught, correlationId: $incident->correlationId);
        }
    }

    private function correlationId(): ?string
    {
        try {
            return $this->correlate === null ? null : self::stringOrNull(($this->correlate)());
        } catch (Throwable) {
            return null;
        }
    }

    private static function stringOrNull(mixed $id): ?string
    {
        return is_string($id) ? $id : null;
    }

    /**
     * After a memory exhaustion PHP may have no room to load a class, nor to
     * create an object once its table of objects is full, which it can only
     * double: an incident built now loads what the report takes, and the
     * objects set aside give their places in that table to the new ones.
     */
    private function reserve(): void
    {
        Incident::of(new ErrorException(), Disposition::Fatal);
        $this->reserved = [str_repeat("\0", $this->reservedBytes)];

        for ($place = 0; $place < intdiv($this->reservedBytes, self::BYTES_PER_OBJECT); ++$place) {
            $this->reserved[] = new stdClass();
        }
    }

    private function release(): void
    {
        if ($this->reserved !== []) {
            $this->reserved = [];
        }
    }
}
