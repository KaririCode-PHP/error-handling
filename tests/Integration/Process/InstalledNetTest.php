<?php

declare(strict_types=1);

namespace KaririCode\ErrorHandling\Tests\Integration\Process;

use KaririCode\ErrorHandling\Tests\Support\BrokenClientText;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * What the net does to a real PHP process, which a test runner cannot show
 * in its own: the exit status after an uncaught Throwable, a fatal error
 * reported at shutdown, the reserve after a memory exhaustion (ADR-001,
 * ADR-003). Each scenario of Fixture/net.php runs in a process of its own,
 * with display_errors and log_errors off, as in production.
 */
#[CoversNothing]
final class InstalledNetTest extends TestCase
{
    private const string ANSWER = "The server could not complete the request. Correlation ID: req-42\n";

    #[Test]
    #[Group('fail-closed')]
    public function anUncaughtThrowableIsReportedOnceAnsweredWithoutItsMessageAndEndsWithStatus255(): void
    {
        [$status, $reports, $answer] = self::scenario('uncaught');

        self::assertSame([['uncaught', 'LogicException', 'A detail only the log may see.', 'req-42']], $reports);
        self::assertSame(self::ANSWER, $answer, 'the caller reads the generic text, never the message or a trace');
        self::assertSame(255, $status, 'PHP alone would exit with 0 once a handler ran');
    }

    #[Test]
    #[Group('fail-closed')]
    public function aWarningIsThrownAndEndsTheProcessLikeAnyUncaughtThrowable(): void
    {
        [$status, $reports, $answer] = self::scenario('warning');

        self::assertCount(1, $reports);
        self::assertSame(['uncaught', 'ErrorException'], [$reports[0][0], $reports[0][1]]);
        self::assertStringStartsWith('fopen(/nonexistent/', $reports[0][2]);
        self::assertSame(self::ANSWER, $answer);
        self::assertSame(255, $status);
    }

    #[Test]
    public function anErrorSilencedByTheAtOperatorLetsTheCodeGoOn(): void
    {
        self::assertSame([0, [['went on']], ''], self::scenario('silenced'));
    }

    #[Test]
    public function aDeprecationRaisedThreeTimesInOnePlaceIsReportedOnceAndTheCodeGoesOn(): void
    {
        [$status, $reports, $answer] = self::scenario('deprecation');

        self::assertSame([['deprecated', 'ErrorException', 'Use total() instead.', 'req-42'], ['went on']], $reports);
        self::assertSame('', $answer);
        self::assertSame(0, $status);
    }

    /**
     * @return iterable<string, array{string, int}> the scenario and its memory limit in bytes
     */
    public static function memoryExhaustions(): iterable
    {
        yield 'blocks of 1 MiB, which happen to leave room' => ['memory-blocks', 16_777_216];
        yield 'many small strings, which leave none' => ['memory-strings', 33_554_432];
        yield 'so many objects that PHP must double its table for one more' => ['memory-objects', 40_894_464];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('memoryExhaustions')]
    public function aMemoryExhaustionIsReportedAsFatalAtShutdownAndAnswered(string $scenario, int $limit): void
    {
        [$status, $reports, $answer] = self::scenario($scenario);

        self::assertCount(1, $reports);
        self::assertSame(['fatal', 'ErrorException', 'req-42'], [$reports[0][0], $reports[0][1], $reports[0][3]]);
        self::assertStringStartsWith("Allowed memory size of {$limit} bytes exhausted", $reports[0][2]);
        self::assertSame(self::ANSWER, $answer);
        self::assertSame(255, $status);
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('memoryExhaustions')]
    public function aMemoryExhaustionReachesAPsr3LoggerWithoutLoadingAClass(string $scenario): void
    {
        self::assertSame([255, [['critical', 'ErrorException', 'req-42']], self::ANSWER], self::scenario($scenario, 'logger'));
    }

    /**
     * @return iterable<string, array{string, int}> how the reporter ends the process, and with which exit status
     */
    public static function reportersThatEndTheProcess(): iterable
    {
        yield 'a fatal error' => ['fatal', 255];
        yield 'exit()' => ['exit', 3];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('reportersThatEndTheProcess')]
    public function anIncidentWhoseReporterEndsTheProcessReachesThePhpErrorLog(string $reporter, int $expected): void
    {
        [$status, $reports, $errorLog] = self::scenario('uncaught', $reporter);

        self::assertSame([$expected, []], [$status, $reports]);
        self::assertStringContainsString('uncaught LogicException [INTERNAL] req-42: A detail only the log may see. in ', $errorLog);
    }

    /** The child holds a copy of the incident that its parent is still reporting. */
    #[Test]
    #[RequiresPhpExtension('pcntl')]
    public function aChildProcessThatTheReporterForkedLeavesTheIncidentToItsParent(): void
    {
        self::assertSame([255, [['uncaught', 'req-42']], self::ANSWER], self::scenario('uncaught', 'fork'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function theIncidentOfAReporterWhoseFiberNeverGoesOnIsInThePhpErrorLogOnce(): void
    {
        [$status, $reports, $errorLog] = self::scenario('fiber', 'suspended');

        self::assertSame([0, [['went on']]], [$status, $reports]);
        self::assertSame(1, substr_count($errorLog, 'answered LogicException [INTERNAL] req-42: A detail only the log may see. in '));
    }

    /** A reporter of 200 KB loses the incident in 64 KiB, and so does the answer after it. */
    #[Test]
    #[Group('fail-closed')]
    public function aReporterThatNeedsMoreThan64KiBGetsItFromTheReserve(): void
    {
        self::assertSame([[], ''], array_slice(self::scenario('memory-strings', 'large'), 1));
        self::assertSame([255, [['fatal', '200000']], self::ANSWER], self::scenario('memory-strings', 'large', 262_144));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aWorkerLoopGoesOnAfterAnExceptionThatCannotBeClassified(): void
    {
        [$status, $reports, $answer] = self::scenario('worker');

        self::assertSame(
            [['uncaught', BrokenClientText::class, 'The first job failed.', 'req-42'], ['uncaught', 'ErrorException'], ['uncaught', 'LogicException', 'The second job failed.', 'req-42']],
            [$reports[0], array_slice($reports[1], 0, 2), $reports[2]],
        );
        self::assertSame(self::ANSWER . self::ANSWER, $answer);
        self::assertSame(0, $status);
    }

    #[Test]
    public function afterUninstallPhpHandlesTheThrowableAsItWouldWithoutTheNet(): void
    {
        self::assertSame([255, [], ''], self::scenario('uninstalled'));
    }

    /**
     * @return array{int, list<list<string>>, string} the exit status, the lines of stdout decoded, stderr with the PHP error log
     */
    private static function scenario(string $scenario, string $reporter = '', int $reserved = 0): array
    {
        $command = [PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=0', '-d', 'error_log=', '-d', 'error_reporting=-1', __DIR__ . '/Fixture/net.php', $scenario, $reporter, (string) $reserved];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);

        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $status = proc_close($process);

        $lines = array_values(array_filter(explode("\n", $stdout), static fn(string $line): bool => $line !== ''));
        $decoded = array_map(static function (string $line): array {
            $values = json_decode($line, true);

            if (!is_array($values)) {
                return [$line];
            }

            return array_values(array_map(static fn(mixed $value): string => is_scalar($value) ? (string) $value : '', $values));
        }, $lines);

        return [$status, $decoded, $stderr];
    }
}
