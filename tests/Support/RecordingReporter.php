<?php

declare(strict_types=1);

namespace KaririCode\ErrorHandling\Tests\Support;

use Closure;
use KaririCode\ErrorHandling\Contract\Reporter;
use KaririCode\ErrorHandling\Incident;

/** Keeps every incident it receives; the optional closure runs inside report(). */
final class RecordingReporter implements Reporter
{
    /** @var list<Incident> */
    public array $incidents = [];

    /** @param (Closure(Incident): void)|null $during */
    public function __construct(private readonly ?Closure $during = null) {}

    #[\Override]
    public function report(Incident $incident): void
    {
        $this->incidents[] = $incident;

        if ($this->during !== null) {
            ($this->during)($incident);
        }
    }

    /** @return list<string> "disposition class" of each incident, in order */
    public function summary(): array
    {
        return array_map(static fn(Incident $incident): string => $incident->disposition->value . ' ' . $incident->error::class, $this->incidents);
    }
}
