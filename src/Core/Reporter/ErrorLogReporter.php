<?php

declare(strict_types=1);

namespace KaririCode\ErrorHandling\Core\Reporter;

use KaririCode\ErrorHandling\Contract\Process;
use KaririCode\ErrorHandling\Contract\Reporter;
use KaririCode\ErrorHandling\Core\Process\PhpProcess;
use KaririCode\ErrorHandling\Incident;
use Throwable;

/**
 * Reports an incident to the PHP error log, the target of the `error_log`
 * ini setting: a first line with the disposition, the class, the category,
 * the correlation ID, the message and where it was thrown, then the stack
 * trace and one line for each previous exception. It is the handler's
 * reporter when none is given, and its fallback when the given one fails
 * (ADR-002).
 *
 * ARFA 1.3: the telemetry side of §12.3. Spec 4.6: final, immutable.
 *
 * Preconditions: none. A control character in a message or a file name is
 * written as an escape (`\n`, `\r`, `\000`), so a message cannot add a line
 * that reads as another record (CWE-117).
 *
 * Thread-safety: immutable.
 *
 * Side effects: one write to the PHP error log per incident.
 *
 * Example:
 *
 *     (new ErrorLogReporter())->report(Incident::of($error, Disposition::Uncaught));
 *     // uncaught PDOException [INTERNAL] 4bf92f35…: Connection refused in /app/src/Ledger.php:42
 *
 * References: ADR-002; the PHP manual, error_log(); MITRE CWE-117.
 *
 * @see https://www.php.net/manual/en/function.error-log.php
 *
 * @api
 */
final readonly class ErrorLogReporter implements Reporter
{
    public function __construct(private Process $process = new PhpProcess()) {}

    #[\Override]
    public function report(Incident $incident): void
    {
        $error = $incident->error;
        $record = $incident->disposition->value . ' ' . $error::class . ' [' . $incident->failure->category->value . '] '
            . $incident->correlationId . ': ' . self::origin($error)
            . "\nStack trace:\n" . $error->getTraceAsString();

        for ($cause = $error->getPrevious(); $cause !== null; $cause = $cause->getPrevious()) {
            $record .= "\nCaused by " . $cause::class . ': ' . self::origin($cause);
        }

        $this->process->log($record);
    }

    private static function origin(Throwable $error): string
    {
        return self::escaped($error->getMessage()) . ' in ' . self::escaped($error->getFile()) . ':' . $error->getLine();
    }

    private static function escaped(string $text): string
    {
        return addcslashes($text, "\0..\37\177");
    }
}
