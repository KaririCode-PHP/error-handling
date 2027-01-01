<?php

declare(strict_types=1);

namespace KaririCode\ErrorHandling\Core\Reporter;

use KaririCode\ErrorHandling\Contract\Reporter;
use KaririCode\ErrorHandling\Disposition;
use KaririCode\ErrorHandling\Incident;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;

/**
 * Reports an incident to a PSR-3 logger at the level PSR-3 describes for
 * it: critical for a failure nothing caught and for a fatal error ("an
 * unexpected exception"), error for a failure an edge answered ("runtime
 * errors that do not require immediate action but should typically be
 * logged and monitored"), warning for a deprecation ("use of deprecated
 * APIs"). The context carries the Throwable under `exception`, as PSR-3
 * asks, with the class, the disposition, the category and the correlation
 * ID (ADR-002). The NUL byte in the name of an anonymous class is written as
 * an escape: a logger that ends in the PHP error log would cut the record
 * there. The logger is called by position, and by the method of the level, so
 * one that gives the parameters of PSR-3 other names works.
 *
 * ARFA 1.3: the telemetry side of §12.3. Spec 4.6: final, immutable.
 *
 * Preconditions: the logger redacts what must not be stored (Spec §23.7);
 * the Throwable reaches it with its message as written.
 *
 * Thread-safety: immutable; as safe as the logger.
 *
 * Side effects: one call to the logger per incident.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ErrorHandling\Core\Reporter\LoggerReporter;
 * use KaririCode\ErrorHandling\ErrorHandler;
 * use Psr\Log\AbstractLogger;
 *
 * $logger = new class extends AbstractLogger {
 *     public array $levels = [];
 *
 *     public function log($level, string|Stringable $message, array $context = []): void
 *     {
 *         $this->levels[] = $level;
 *     }
 * };
 *
 * (new ErrorHandler(new LoggerReporter($logger)))->report(new LogicException('Negative total'));
 *
 * assert($logger->levels === ['error']);   // a failure the edge answered
 * ```
 *
 * References: ADR-002; PSR-3 §1.2 and §1.3 (placeholders, the `exception`
 * key) and the level descriptions of LoggerInterface.
 *
 * @see https://www.php-fig.org/psr/psr-3/
 *
 * @api
 */
final readonly class LoggerReporter implements Reporter
{
    use EscapesControlCharacters;

    private const string MESSAGE = '{class} ({disposition}), correlation ID {correlation_id}';

    public function __construct(private LoggerInterface $logger)
    {
        // Loaded now: after a memory exhaustion there may be no room for it
        class_exists(LogLevel::class);
    }

    #[\Override]
    public function report(Incident $incident): void
    {
        $context = [
            'exception' => $incident->error,
            'class' => self::escaped($incident->error::class),
            'disposition' => $incident->disposition->value,
            'category' => $incident->failure->category->value,
            'correlation_id' => $incident->correlationId,
        ];

        match ($incident->disposition) {
            Disposition::Uncaught, Disposition::Fatal => $this->logger->critical(self::MESSAGE, $context),
            Disposition::Answered => $this->logger->error(self::MESSAGE, $context),
            Disposition::Deprecated => $this->logger->warning(self::MESSAGE, $context),
        };
    }
}
