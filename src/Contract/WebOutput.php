<?php

declare(strict_types=1);

namespace KaririCode\ErrorHandling\Contract;

/**
 * What a script has printed for a web client and PHP has not sent yet. A
 * Process that also implements it has the net discard that before the
 * respond closure answers a failure that ended the script: half a page in
 * front of a JSON document is an answer no client can read (ADR-009). A
 * Process that does not implement it keeps what was printed.
 *
 * ARFA 1.3: a port at the process boundary. Spec 4.6: a capability
 * interface, named without a suffix (§16.3).
 *
 * Preconditions: none; it is called before each such answer.
 *
 * Thread-safety: PHP keeps the output buffers per process, and per request
 * under a web SAPI.
 *
 * Side effects: the implementation's; what the script printed is lost.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ErrorHandling\Contract\WebOutput;
 * use KaririCode\ErrorHandling\Core\Process\PhpProcess;
 *
 * $process = new PhpProcess();
 *
 * ob_start();
 * echo 'a line of a script';
 * $process->discardUnsent();   // the command line is no web request: nothing is discarded
 *
 * assert($process instanceof WebOutput && ob_get_clean() === 'a line of a script');
 * ```
 *
 * References: ADR-009; the PHP manual: ob_end_clean(), headers_sent().
 *
 * @see https://www.php.net/manual/en/book.outcontrol.php
 *
 * @api
 */
interface WebOutput
{
    /**
     * Empties the output buffers of a web request whose headers are not sent, and leaves the status to be chosen with
     * http_response_code(); otherwise it does nothing.
     */
    public function discardUnsent(): void;
}
