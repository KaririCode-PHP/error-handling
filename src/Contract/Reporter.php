<?php

declare(strict_types=1);

namespace KaririCode\ErrorHandling\Contract;

use KaririCode\ErrorHandling\Incident;

/**
 * Where incidents go: a PSR-3 log, an error tracker, the PHP error log. The
 * handler calls it once per incident; when it throws, the incident and that
 * failure go to the PHP error log instead (ADR-002), and when it ends the
 * process, the incident goes there at shutdown.
 *
 * ARFA 1.3: the telemetry side of §12.3, where the full diagnostics go.
 * Spec 4.6: a capability interface, named without a suffix (§16.3).
 *
 * Preconditions: report() can run at shutdown, after a fatal error, with
 * little memory left: it records the incident and starts no other work.
 *
 * Thread-safety: the handler calls it from the thread of the process.
 * If report() suspends, another Fiber may enter the same reporter before
 * it resumes. Keep state local to each call and do not start new work.
 *
 * Side effects: the implementation's; it writes the incident somewhere.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ErrorHandling\Contract\Reporter;
 * use KaririCode\ErrorHandling\ErrorHandler;
 * use KaririCode\ErrorHandling\Incident;
 *
 * $tracker = new class implements Reporter {
 *     public array $captured = [];
 *
 *     public function report(Incident $incident): void
 *     {
 *         $this->captured[$incident->correlationId] = $incident->error->getMessage();
 *     }
 * };
 *
 * $incident = (new ErrorHandler($tracker))->report(new RuntimeException('Payment declined'));
 *
 * assert($tracker->captured[$incident->correlationId] === 'Payment declined');
 * ```
 *
 * References: ADR-002; Spec 4.6 §23.6 and §23.7.
 *
 * @see https://www.php-fig.org/psr/psr-3/
 *
 * @api
 */
interface Reporter
{
    public function report(Incident $incident): void;
}
