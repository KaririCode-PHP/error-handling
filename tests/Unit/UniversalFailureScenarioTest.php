<?php

declare(strict_types=1);

namespace KaririCode\ErrorHandling\Tests\Unit;

use KaririCode\Contract\ErrorHandling\ErrorHandler as ErrorHandlerContract;
use KaririCode\ErrorHandling\Core\Reporter\ErrorLogReporter;
use KaririCode\ErrorHandling\ErrorHandler;
use KaririCode\ErrorHandling\Incident;
use KaririCode\ErrorHandling\Tests\Support\FakeProcess;
use KaririCode\ErrorHandling\Tests\Support\RecordingReporter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(ErrorHandler::class)]
#[UsesClass(Incident::class)]
#[UsesClass(ErrorLogReporter::class)]
final class UniversalFailureScenarioTest extends TestCase
{
    #[Test]
    public function independentOperationsKeepTheirOwnCorrelationOnAReusedHandler(): void
    {
        $context = new \ArrayObject(['id' => 'operation-a']);
        $reporter = new RecordingReporter();
        $handler = new ErrorHandler(
            reporter: $reporter,
            correlate: static fn(): mixed => $context['id'],
            process: new FakeProcess(),
        );
        $first = $handler->report(new RuntimeException('private detail A'));
        $context['id'] = 'operation-b';
        $second = $handler->report(new RuntimeException('private detail B'));

        self::assertSame('operation-a', $first->correlationId);
        self::assertSame('operation-b', $second->correlationId);
        self::assertNotSame($first, $second);
        self::assertCount(2, $reporter->incidents);
        self::assertSame($first->failure->message, $second->failure->message);
        self::assertStringNotContainsString('private detail', $second->failure->message);
    }

    #[Test]
    public function twoBoundariesReportingOneFailureShareTheIncidentThroughTheExistingPort(): void
    {
        $reporter = new RecordingReporter();
        $handler = new ErrorHandler(reporter: $reporter, process: new FakeProcess());
        $port = static fn(ErrorHandlerContract $errors): ErrorHandlerContract => $errors;
        $error = new RuntimeException('internal failure');

        $first = $port($handler)->report($error);
        $second = $port($handler)->report($error);

        self::assertSame($first, $second);
        self::assertSame($first->correlationId, $second->correlationId);
        self::assertCount(1, $reporter->incidents);
    }
}
