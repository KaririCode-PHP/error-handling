<?php

declare(strict_types=1);

namespace KaririCode\ErrorHandling\Tests\Unit;

use KaririCode\Contract\Exception\NotFound;
use KaririCode\ErrorHandling\Disposition;
use KaririCode\ErrorHandling\Incident;
use KaririCode\ErrorHandling\Tests\Support\BrokenClientText;
use KaririCode\Exception\Category;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Incident::class)]
#[CoversClass(Disposition::class)]
final class IncidentTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function safeIds(): iterable
    {
        yield 'a W3C trace ID' => ['4bf92f3577b34da6a3ce929d0e0e4736'];
        yield 'one character' => ['a'];
        yield '128 characters' => [str_repeat('a', 128)];
        yield 'dots, underscores and hyphens' => ['req_2026-12-12.42'];
    }

    #[Test]
    #[DataProvider('safeIds')]
    public function aSafeIdIsKept(string $id): void
    {
        self::assertSame($id, Incident::of(new LogicException('A bug.'), Disposition::Uncaught, $id)->correlationId);
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function unsafeIds(): iterable
    {
        yield 'none' => [null];
        yield 'empty' => [''];
        yield 'a line feed that would start a forged record' => ["req-1\nuncaught Forged"];
        yield 'a carriage return' => ["req-1\r"];
        yield 'a space' => ['req 1'];
        yield '129 characters' => [str_repeat('a', 129)];
        yield 'a colon' => ['trace:1'];
        yield 'a letter outside ASCII' => ['café'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('unsafeIds')]
    public function anUnsafeOrMissingIdIsReplacedByANewOne(?string $id): void
    {
        self::assertMatchesRegularExpression('/\A[0-9a-f]{32}\z/', Incident::of(new LogicException('A bug.'), Disposition::Uncaught, $id)->correlationId);
    }

    #[Test]
    public function eachNewIdIsDrawnAgain(): void
    {
        $error = new LogicException('A bug.');

        self::assertNotSame(Incident::of($error, Disposition::Uncaught)->correlationId, Incident::of($error, Disposition::Uncaught)->correlationId);
    }

    #[Test]
    public function theIncidentKeepsTheThrowableWhatBecameOfItAndItsClassification(): void
    {
        $bug = new LogicException('Ledger 7 has no owner.');
        $missing = new class ('No invoice has that number.') extends \OutOfBoundsException implements NotFound {};

        $hidden = Incident::of($bug, Disposition::Fatal, 'req-1');
        $shown = Incident::of($missing, Disposition::Answered, 'req-2');

        self::assertSame([$bug, Disposition::Fatal, Category::Internal], [$hidden->error, $hidden->disposition, $hidden->failure->category]);
        self::assertSame('The server could not complete the request.', $hidden->failure->message, 'a fault of the server never shows its message');
        self::assertSame([$missing, Disposition::Answered, Category::NotFound], [$shown->error, $shown->disposition, $shown->failure->category]);
        self::assertSame('No invoice has that number.', $shown->failure->message);
    }

    #[Test]
    #[Group('fail-closed')]
    public function anExceptionThatFailsToGiveTheTextOfItsCallerIsAFaultOfTheServer(): void
    {
        // Classified by itself, this one would show its own message
        $thrown = new class ('No template has the name invoice-refused.') extends \OutOfBoundsException implements NotFound {};
        $error = new BrokenClientText('Invoice 7 was refused.', $thrown);

        $incident = Incident::of($error, Disposition::Uncaught, 'req-1');

        self::assertSame([$error, Category::Internal], [$incident->error, $incident->failure->category]);
        self::assertSame('The server could not complete the request.', $incident->failure->message);
        self::assertSame($thrown, $incident->failure->cause?->getPrevious());
    }

    #[Test]
    public function theDispositionsAreWhatALogRecordCarries(): void
    {
        self::assertSame(
            ['uncaught', 'fatal', 'answered', 'deprecated'],
            array_map(static fn(Disposition $disposition): string => $disposition->value, Disposition::cases()),
        );
    }
}
