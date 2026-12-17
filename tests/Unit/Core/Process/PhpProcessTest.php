<?php

declare(strict_types=1);

namespace KaririCode\ErrorHandling\Tests\Unit\Core\Process;

use KaririCode\ErrorHandling\Core\Process\PhpProcess;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The methods that end or outlive the process, terminate() and
 * atShutdown(), run in tests/Integration/Process, in a PHP process of their own.
 */
#[CoversClass(PhpProcess::class)]
final class PhpProcessTest extends TestCase
{
    #[Test]
    public function theErrorHandlerStackIsPhps(): void
    {
        $process = new PhpProcess();
        $before = self::currentErrorHandler();
        $probe = static fn(): bool => true;

        $process->pushErrorHandler($probe);
        $installed = self::currentErrorHandler();
        $process->popErrorHandler();

        self::assertSame($probe, $installed);
        self::assertSame($before, self::currentErrorHandler());
    }

    #[Test]
    public function theExceptionHandlerStackIsPhps(): void
    {
        $process = new PhpProcess();
        $before = self::currentExceptionHandler();
        $probe = static function (\Throwable $error): void {};

        $process->pushExceptionHandler($probe);
        $installed = self::currentExceptionHandler();
        $process->popExceptionHandler();

        self::assertSame($probe, $installed);
        self::assertSame($before, self::currentExceptionHandler());
    }

    #[Test]
    public function theErrorLevelIsPhps(): void
    {
        $previous = error_reporting(E_ALL & ~E_NOTICE);

        try {
            self::assertSame(E_ALL & ~E_NOTICE, (new PhpProcess())->errorReporting());
        } finally {
            error_reporting($previous);
        }
    }

    #[Test]
    public function theLastErrorIsPhps(): void
    {
        $process = new PhpProcess();
        error_clear_last();
        // A handler that declines lets PHP record the error, which `@` keeps off the output
        $process->pushErrorHandler(static fn(): bool => false);

        try {
            @trigger_error('A probe.', E_USER_NOTICE);
        } finally {
            $process->popErrorHandler();
        }

        $last = $process->lastError();
        error_clear_last();

        self::assertSame([E_USER_NOTICE, 'A probe.', __FILE__], [$last['type'] ?? null, $last['message'] ?? null, $last['file'] ?? null]);
        self::assertNull($process->lastError());
    }

    #[Test]
    public function aLogMessageGoesToTheErrorLogIniTarget(): void
    {
        $log = (string) tempnam(sys_get_temp_dir(), 'kariricode-error-log-');
        $previous = ini_set('error_log', $log);

        try {
            (new PhpProcess())->log('The ledger replica is behind.');
        } finally {
            ini_set('error_log', $previous === false ? '' : $previous);
        }

        $written = (string) file_get_contents($log);
        unlink($log);

        self::assertStringContainsString('The ledger replica is behind.', $written);
    }

    private static function currentErrorHandler(): mixed
    {
        $current = set_error_handler(static fn(): bool => false);
        restore_error_handler();

        return $current;
    }

    private static function currentExceptionHandler(): mixed
    {
        $current = set_exception_handler(static function (\Throwable $error): void {});
        restore_exception_handler();

        return $current;
    }
}
