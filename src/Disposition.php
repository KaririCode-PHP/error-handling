<?php

declare(strict_types=1);

namespace KaririCode\ErrorHandling;

/**
 * What became of a failure when it was reported: nothing caught it, it was
 * a fatal PHP error, an edge answered it, or it was a deprecation notice. A
 * reporter takes the urgency of its record from it (ADR-002).
 *
 * ARFA 1.3: the path by which a failure reached the default handler of
 * Definition 4.3.1. Spec 4.6: a string-backed enum; the values are what
 * a log record carries.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ErrorHandling\Disposition;
 * use KaririCode\ErrorHandling\Incident;
 *
 * $incident = Incident::of(new RuntimeException('Disk full'), Disposition::Fatal);
 *
 * $pageSomeone = in_array($incident->disposition, [Disposition::Uncaught, Disposition::Fatal], true);
 *
 * assert($pageSomeone && $incident->disposition->value === 'fatal');
 * ```
 *
 * References: ADR-002; PSR-3 (the levels LoggerReporter maps each case to).
 *
 * @see https://www.php-fig.org/psr/psr-3/
 *
 * @api
 */
enum Disposition: string
{
    /** No code caught it: the installed handler ends the process, or a worker loop handed it to handle(). */
    case Uncaught = 'uncaught';

    /** A fatal PHP error (E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR), seen at shutdown. */
    case Fatal = 'fatal';

    /** An edge answered it in its own protocol and reported it through report(); the process goes on. */
    case Answered = 'answered';

    /** A deprecation notice, reported once for each place that raises it; the code goes on. */
    case Deprecated = 'deprecated';
}
