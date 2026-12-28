<?php

declare(strict_types=1);

namespace KaririCode\ErrorHandling;

use ErrorException;
use KaririCode\Contract\ErrorHandling\Incident as IncidentContract;
use KaririCode\Exception\Failure;
use Throwable;

/**
 * One failure as the net reports it: the Throwable, its classification by
 * kariricode/exception (the category, and the text a caller may read), what
 * became of it, and the correlation ID that ties the record to the answer
 * the caller saw. A handler builds one per Throwable and reports it once
 * (ADR-002).
 *
 * ARFA 1.3: §12.3, the caller reads the failure's text, never the
 * Throwable's message or trace. Spec 4.6: final, immutable, built by a
 * named constructor.
 *
 * Preconditions: a correlation ID that is not 1 to 128 letters, digits,
 * dots, underscores or hyphens, the rule kariricode/observability applies
 * to a request ID, is replaced by 32 random hexadecimal digits: an ID that
 * comes from a request can then split neither a log line nor a header
 * (CWE-117). When the clientMessage() of the Throwable throws, the failure is
 * that of a fault of the server, with the generic text, and its cause is an
 * ErrorException around what was thrown.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none; of() reads random_bytes() when it makes an ID.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ErrorHandling\Disposition;
 * use KaririCode\ErrorHandling\Incident;
 *
 * $error = new RuntimeException('Connection refused');
 *
 * $incident = Incident::of($error, Disposition::Uncaught, 'req-42');
 *
 * assert($incident->correlationId === 'req-42' && $incident->error === $error);
 * assert($incident->failure->message !== 'Connection refused');   // safe for the caller to read
 * assert(Incident::of($error, Disposition::Uncaught, "bad\nid")->correlationId !== "bad\nid");
 * ```
 *
 * It implements kariricode/contract's ErrorHandling\Incident, what an edge
 * that knows only the port reads: the correlation ID (ADR-006).
 *
 * References: ADR-002, ADR-006; KaririCode Specification ADR-001 (decision
 * 3); Spec 4.6 §23.6 (a generic message and a correlation ID); MITRE
 * CWE-117.
 *
 * @see https://cwe.mitre.org/data/definitions/117.html
 *
 * @api
 */
final readonly class Incident implements IncidentContract
{
    private const string SAFE_ID = '/\A[A-Za-z0-9._-]{1,128}\z/';

    private function __construct(
        public string $correlationId,
        public Throwable $error,
        public Failure $failure,
        public Disposition $disposition,
    ) {}

    /** The incident of a Throwable, under the given correlation ID when it is safe, else under a new one. */
    public static function of(Throwable $error, Disposition $disposition, ?string $correlationId = null): self
    {
        return new self(correlationId: self::safeId($correlationId), error: $error, failure: self::classified($error), disposition: $disposition);
    }

    private static function classified(Throwable $error): Failure
    {
        try {
            return Failure::of($error);
        } catch (Throwable $thrown) {
            // Not of $thrown itself, which could show its own message: an ErrorException has the generic text
            return Failure::of(new ErrorException(message: 'The clientMessage() of an exception, or another member that classifies it, threw.', previous: $thrown));
        }
    }

    private static function safeId(?string $correlationId): string
    {
        if ($correlationId !== null && preg_match(self::SAFE_ID, $correlationId) === 1) {
            return $correlationId;
        }

        return bin2hex(random_bytes(16));
    }
}
