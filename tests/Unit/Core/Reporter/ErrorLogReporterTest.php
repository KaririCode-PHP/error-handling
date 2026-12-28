<?php

declare(strict_types=1);

namespace KaririCode\ErrorHandling\Tests\Unit\Core\Reporter;

use ErrorException;
use KaririCode\ErrorHandling\Core\Process\PhpProcess;
use KaririCode\ErrorHandling\Core\Reporter\ErrorLogReporter;
use KaririCode\ErrorHandling\Disposition;
use KaririCode\ErrorHandling\Incident;
use KaririCode\ErrorHandling\Tests\Support\FakeProcess;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(ErrorLogReporter::class)]
#[UsesClass(Incident::class)]
#[UsesClass(PhpProcess::class)]
final class ErrorLogReporterTest extends TestCase
{
    #[Test]
    public function theFirstLineSaysWhatHappenedWhereAndUnderWhichIdThenComesTheTrace(): void
    {
        $process = new FakeProcess();
        $error = new LogicException('Ledger 7 has no owner.');
        $line = __LINE__ - 1;

        (new ErrorLogReporter($process))->report(Incident::of($error, Disposition::Fatal, 'req-42'));

        self::assertCount(1, $process->logged);
        self::assertSame(
            'fatal LogicException [INTERNAL] req-42: Ledger 7 has no owner. in ' . __FILE__ . ':' . $line . "\nStack trace:\n" . $error->getTraceAsString(),
            $process->logged[0],
        );
    }

    #[Test]
    public function eachPreviousExceptionFollowsOnALineOfItsOwn(): void
    {
        $process = new FakeProcess();
        $root = new \UnexpectedValueException('Connection refused');
        $rootLine = __LINE__ - 1;
        $middle = new RuntimeException('The ledger is unreachable.', 0, $root);
        $middleLine = __LINE__ - 1;

        (new ErrorLogReporter($process))->report(Incident::of(new LogicException('Billing failed.', 0, $middle), Disposition::Uncaught, 'req-42'));

        self::assertStringEndsWith(
            "\nCaused by RuntimeException: The ledger is unreachable. in " . __FILE__ . ':' . $middleLine
            . "\nCaused by UnexpectedValueException: Connection refused in " . __FILE__ . ':' . $rootLine,
            $process->logged[0],
        );
    }

    #[Test]
    #[Group('fail-closed')]
    public function aControlCharacterCannotForgeALine(): void
    {
        $process = new FakeProcess();
        $forged = "Bad input.\nuncaught Forged [INTERNAL] req-0: all clear\r\0\x1b[31m\x7f";

        (new ErrorLogReporter($process))->report(Incident::of(new LogicException($forged), Disposition::Uncaught, 'req-42'));

        $firstLine = strstr($process->logged[0], "\n", true);
        self::assertIsString($firstLine);
        self::assertStringContainsString('Bad input.\\nuncaught Forged [INTERNAL] req-0: all clear\\r\\000\\033[31m\\177 in ', $firstLine);
        self::assertStringStartsWith("\nStack trace:\n", (string) strstr($process->logged[0], "\n"));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aControlCharacterInAFileNameCannotForgeALine(): void
    {
        $process = new FakeProcess();
        $error = new ErrorException('Bad input.', 0, E_ERROR, "/app/upload\nuncaught Forged\x1b[31m.php", 7);

        (new ErrorLogReporter($process))->report(Incident::of($error, Disposition::Fatal, 'req-42'));

        self::assertStringStartsWith(
            "fatal ErrorException [INTERNAL] req-42: Bad input. in /app/upload\\nuncaught Forged\\033[31m.php:7\nStack trace:\n",
            $process->logged[0],
        );
    }

    /** The name of an anonymous class holds a NUL byte, at which error_log() ends the record. */
    #[Test]
    #[Group('fail-closed')]
    public function theRecordOfAnAnonymousClassKeepsItsIdAndMessage(): void
    {
        $process = new FakeProcess();
        $cause = new class ('The replica is gone.') extends RuntimeException {};
        $error = new class ('Ledger 7 has no owner.', 0, $cause) extends LogicException {};

        (new ErrorLogReporter($process))->report(Incident::of($error, Disposition::Uncaught, 'req-42'));

        self::assertStringNotContainsString("\0", $process->logged[0]);
        self::assertStringStartsWith('uncaught LogicException@anonymous\\000', $process->logged[0]);
        self::assertStringContainsString(' [INTERNAL] req-42: Ledger 7 has no owner. in ', $process->logged[0]);
        self::assertStringContainsString("\nCaused by RuntimeException@anonymous\\000", $process->logged[0]);
    }

    #[Test]
    public function byDefaultTheRecordGoesToThePhpErrorLog(): void
    {
        $log = (string) tempnam(sys_get_temp_dir(), 'kariricode-error-log-');
        $previous = ini_set('error_log', $log);

        try {
            (new ErrorLogReporter())->report(Incident::of(new LogicException('Ledger 7 has no owner.'), Disposition::Uncaught, 'req-42'));
        } finally {
            ini_set('error_log', $previous === false ? '' : $previous);
        }

        $written = (string) file_get_contents($log);
        unlink($log);

        self::assertStringContainsString('uncaught LogicException [INTERNAL] req-42: Ledger 7 has no owner. in ', $written);
    }
}
