<?php

declare(strict_types=1);

namespace KaririCode\ErrorHandling\Contract;

use KaririCode\ErrorHandling\Incident;

/**
 * Where incidents go: a PSR-3 log, an error tracker, the PHP error log. The
 * handler calls it once per incident; when it throws, the incident and that
 * failure go to the PHP error log instead (ADR-002).
 *
 * ARFA 1.3: the telemetry side of §12.3, where the full diagnostics go.
 * Spec V4.3.3: a capability interface, named without a suffix (§16.3).
 *
 * Preconditions: report() can run at shutdown, after a fatal error, with
 * little memory left: it records the incident and starts no other work.
 *
 * Thread-safety: the handler calls it from the thread of the process.
 *
 * Side effects: the implementation's; it writes the incident somewhere.
 *
 * Example:
 *
 *     final class TrackerReporter implements Reporter
 *     {
 *         public function __construct(private Tracker $tracker) {}
 *
 *         public function report(Incident $incident): void
 *         {
 *             $this->tracker->capture($incident->error, $incident->correlationId);
 *         }
 *     }
 *
 * References: ADR-002; Spec V4.3.3 §23.6 and §23.7.
 *
 * @see https://www.php-fig.org/psr/psr-3/
 *
 * @api
 */
interface Reporter
{
    public function report(Incident $incident): void;
}
