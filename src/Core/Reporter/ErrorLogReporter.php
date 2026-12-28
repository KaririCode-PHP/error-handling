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
 * Preconditions: none. A control character, a line separator or a
 * bidirectional control in a message, a class name or a file name is written
 * as an escape (`\n`, `\000`, `\302\205`), so a message cannot add a line that
 * reads as another record (CWE-117), and the NUL byte in the name of an
 * anonymous class cannot end the record early. The paths in the stack trace
 * are written as PHP gives them.
 *
 * Thread-safety: immutable.
 *
 * Side effects: one write to the PHP error log per incident.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ErrorHandling\Core\Reporter\ErrorLogReporter;
 * use KaririCode\ErrorHandling\Disposition;
 * use KaririCode\ErrorHandling\Incident;
 *
 * $log = tempnam(sys_get_temp_dir(), 'log');
 * ini_set('error_log', $log);
 * $incident = Incident::of(new RuntimeException('Connection refused'), Disposition::Uncaught);
 *
 * (new ErrorLogReporter())->report($incident);
 *
 * $record = (string) file_get_contents($log);
 * assert(str_contains($record, 'uncaught RuntimeException [INTERNAL]'));
 * assert(str_contains($record, 'Connection refused'));
 * unlink($log);
 * ```
 *
 * References: ADR-002; the PHP manual, error_log(); MITRE CWE-117.
 *
 * @see https://www.php.net/manual/en/function.error-log.php
 *
 * @api
 */
final readonly class ErrorLogReporter implements Reporter
{
    use EscapesControlCharacters;

    public function __construct(private Process $process = new PhpProcess()) {}

    #[\Override]
    public function report(Incident $incident): void
    {
        $error = $incident->error;
        $record = $incident->disposition->value . ' ' . self::escaped($error::class) . ' [' . $incident->failure->category->value . '] '
            . $incident->correlationId . ': ' . self::origin($error)
            . "\nStack trace:\n" . $error->getTraceAsString();

        for ($cause = $error->getPrevious(); $cause !== null; $cause = $cause->getPrevious()) {
            $record .= "\nCaused by " . self::escaped($cause::class) . ': ' . self::origin($cause);
        }

        $this->process->log($record);
    }

    private static function origin(Throwable $error): string
    {
        return self::escaped($error->getMessage()) . ' in ' . self::escaped($error->getFile()) . ':' . $error->getLine();
    }
}
