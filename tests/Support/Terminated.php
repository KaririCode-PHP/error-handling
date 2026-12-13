<?php

declare(strict_types=1);

namespace KaririCode\ErrorHandling\Tests\Support;

/** What FakeProcess throws where the real process would end. */
final class Terminated extends \RuntimeException
{
    public function __construct(public readonly int $status)
    {
        parent::__construct("The process ended with status {$status}.");
    }
}
