<?php

declare(strict_types=1);

namespace KaririCode\ErrorHandling\Tests\Support;

use KaririCode\Contract\Exception\ClientSafe;
use KaririCode\Contract\Exception\Validation;
use Throwable;

/** An exception that fails when it is asked for the text of its caller. */
final class BrokenClientText extends \LogicException implements ClientSafe, Validation
{
    public function __construct(string $message, private readonly Throwable $thrown)
    {
        parent::__construct($message);
    }

    #[\Override]
    public function clientMessage(): string
    {
        throw $this->thrown;
    }
}
