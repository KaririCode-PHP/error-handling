<?php

declare(strict_types=1);

namespace KaririCode\ErrorHandling\Tests\Unit\Core\Process;

use KaririCode\ErrorHandling\Core\Process\PhpProcess;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * What terminate() and a callback of atShutdown() do when a process ends is
 * tested in tests/Integration/Process, in a PHP process of their own.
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
        $before = self::currentExceptionHandler();
        $error = new LogicException('A bug.');

        self::assertSame([$error], self::handledByThePushedHandler($error));
        self::assertFalse(http_response_code(), 'the CLI has no HTTP status');
        self::assertSame($before, self::currentExceptionHandler());
    }

    /**
     * @return iterable<string, array{int, int}> the status before, and the one the handler finds
     */
    public static function statuses(): iterable
    {
        yield 'the status nobody chose' => [200, 500];
        yield 'a status the application chose' => [404, 404];
    }

    #[Test]
    #[DataProvider('statuses')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function anUncaughtThrowableGivesTheRequestStatus500UnlessAnotherWasChosen(int $before, int $found): void
    {
        http_response_code($before);

        self::handledByThePushedHandler(new LogicException('A bug.'));

        self::assertSame($found, http_response_code());
    }

    #[Test]
    public function aShutdownCallbackWaitsForTheEndOfTheProcess(): void
    {
        $calls = 0;

        (new PhpProcess())->atShutdown(static function () use (&$calls): void {
            ++$calls;
        });

        self::assertSame(0, $calls);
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

    /**
     * @return list<\Throwable> what a handler receives when PHP calls the one that PhpProcess installed for it
     */
    private static function handledByThePushedHandler(\Throwable $error): array
    {
        $handled = [];
        $process = new PhpProcess();
        $process->pushExceptionHandler(static function (\Throwable $error) use (&$handled): void {
            $handled[] = $error;
        });
        $installed = self::currentExceptionHandler();
        $process->popExceptionHandler();
        self::assertInstanceOf(\Closure::class, $installed);
        $installed($error);

        return $handled;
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

    #[Test]
    public function theOutputOfACommandIsNeverDiscarded(): void
    {
        ob_start();
        echo 'line 1';
        (new PhpProcess())->discardUnsent();

        self::assertSame('line 1', ob_get_clean());
    }

    /** The outermost buffer stays open: a closure that ends it itself would fail on a notice otherwise. */
    #[Test]
    #[Group('fail-closed')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function theBuffersOfAWebRequestAreEmptiedAndTheOutermostStaysOpen(): void
    {
        $outer = ob_get_level();
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        http_response_code(200);
        $process = new PhpProcess();
        $process->discardUnsent();
        $without = ob_get_level();

        ob_start();
        echo '{"items":[';
        ob_start();
        echo 'a template';
        ob_start();
        echo 'its block';
        $process->discardUnsent();
        $left = [ob_get_level(), ob_get_contents()];

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        while (ob_get_level() < $outer) {
            ob_start();
        }

        self::assertSame(0, $without);
        self::assertSame([1, ''], $left);
    }

    /** PHP writes such a line after a fatal error; http_response_code() changed nothing, and warns on PHP 8.5. */
    #[Test]
    #[Group('fail-closed')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function theStatusCanStillBeChosenWhenThePhpStatusLineIsWritten(): void
    {
        $kept = [];

        foreach (['HTTP/1.0 500 Internal Server Error' => 500, 'HTTP/1.1 200 OK' => 200] as $line => $status) {
            header($line);
            (new PhpProcess())->discardUnsent();
            $kept[] = http_response_code() === $status;
            http_response_code(503);
            $kept[] = http_response_code() === 503;
        }

        self::assertSame([true, true, true, true], $kept);
        self::assertNull(error_get_last());
        self::assertSame([], array_filter(headers_list(), static fn(string $header): bool => str_contains($header, 'X-Status')));
    }
}
