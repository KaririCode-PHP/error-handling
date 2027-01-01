<?php

declare(strict_types=1);

namespace KaririCode\ErrorHandling\Tests\Unit\Core\Reporter;

use KaririCode\ErrorHandling\Core\Reporter\LoggerReporter;
use KaririCode\ErrorHandling\Disposition;
use KaririCode\ErrorHandling\Incident;
use KaririCode\ErrorHandling\Tests\Support\RecordingLogger;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\LoggerTrait;
use Psr\Log\LogLevel;

#[CoversClass(LoggerReporter::class)]
#[UsesClass(Incident::class)]
final class LoggerReporterTest extends TestCase
{
    /**
     * @return iterable<string, array{Disposition, string}>
     */
    public static function levels(): iterable
    {
        yield 'uncaught: an unexpected exception' => [Disposition::Uncaught, LogLevel::CRITICAL];
        yield 'fatal: an unexpected exception' => [Disposition::Fatal, LogLevel::CRITICAL];
        yield 'answered: logged and monitored' => [Disposition::Answered, LogLevel::ERROR];
        yield 'deprecated: use of deprecated APIs' => [Disposition::Deprecated, LogLevel::WARNING];
    }

    #[Test]
    #[DataProvider('levels')]
    public function eachDispositionTakesTheLevelPsr3DescribesForIt(Disposition $disposition, string $level): void
    {
        $logger = new RecordingLogger();

        (new LoggerReporter($logger))->report(Incident::of(new LogicException('A bug.'), $disposition));

        self::assertCount(1, $logger->records);
        self::assertSame($level, $logger->records[0]['level']);
    }

    #[Test]
    public function theRecordCarriesTheThrowableAndWhatTiesItToTheAnswer(): void
    {
        $logger = new RecordingLogger();
        $error = new LogicException('Ledger 7 has no owner.');

        (new LoggerReporter($logger))->report(Incident::of($error, Disposition::Uncaught, 'req-42'));

        self::assertSame('{class} ({disposition}), correlation ID {correlation_id}', $logger->records[0]['message']);
        self::assertSame(
            ['exception' => $error, 'class' => LogicException::class, 'disposition' => 'uncaught', 'category' => 'INTERNAL', 'correlation_id' => 'req-42'],
            $logger->records[0]['context'],
        );
    }

    /** The name of an anonymous class holds a NUL byte, at which a logger that writes to the PHP error log ends the record. */
    #[Test]
    #[Group('fail-closed')]
    public function theNameOfAnAnonymousClassReachesTheLoggerWithoutItsNulByte(): void
    {
        $logger = new RecordingLogger();
        $error = new class ('Ledger 7 has no owner.') extends LogicException {};

        (new LoggerReporter($logger))->report(Incident::of($error, Disposition::Uncaught, 'req-42'));

        $context = $logger->records[0]['context'];
        self::assertSame($error, $context['exception']);
        self::assertIsString($context['class']);
        self::assertStringNotContainsString("\0", $context['class']);
        self::assertStringStartsWith('LogicException@anonymous\\000' . __FILE__, $context['class']);
    }

    /** PHP lets an implementation rename the parameters; called by name, such a logger got no incident. */
    #[Test]
    #[Group('fail-closed')]
    public function aLoggerWhoseParametersHaveOtherNamesGetsTheIncident(): void
    {
        $logger = new class implements LoggerInterface {
            use LoggerTrait;

            /** @var list<array{mixed, string, mixed}> */
            public array $records = [];

            /** @param array<mixed> $data */
            public function critical(string|\Stringable $text, array $data = []): void
            {
                $this->log(LogLevel::CRITICAL, $text, $data);
            }

            /** @param array<mixed> $data */
            public function log($severity, string|\Stringable $text, array $data = []): void
            {
                $this->records[] = [$severity, (string) $text, $data['correlation_id'] ?? null];
            }
        };

        foreach (Disposition::cases() as $disposition) {
            (new LoggerReporter($logger))->report(Incident::of(new LogicException('A bug.'), $disposition, 'req-42'));
        }

        $message = '{class} ({disposition}), correlation ID {correlation_id}';
        self::assertSame(array_map(static fn(string $level): array => [$level, $message, 'req-42'], ['critical', 'critical', 'error', 'warning']), $logger->records);
    }
}
