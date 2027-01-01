<?php

declare(strict_types=1);

namespace KaririCode\ErrorHandling\Tests\Integration\Process;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The status a web client reads after a failure nothing caught, which only a
 * web SAPI shows: PHP's built-in server runs Fixture/front-controller.php with
 * display_errors off, as in production.
 */
#[CoversNothing]
final class HttpStatusTest extends TestCase
{
    /** @var resource|null */
    private static $server = null;

    private static string $address = '';

    private static string $log = '';

    #[\Override]
    public static function setUpBeforeClass(): void
    {
        $free = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($free);
        self::$address = (string) stream_socket_get_name($free, false);
        fclose($free);
        self::$log = (string) tempnam(sys_get_temp_dir(), 'kariricode-http-status-');

        $command = [PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=0', '-d', 'error_reporting=-1', '-d', 'error_log=' . self::$log, '-S', self::$address, __DIR__ . '/Fixture/front-controller.php'];
        $server = proc_open($command, [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        self::assertIsResource($server);
        self::$server = $server;

        for ($attempt = 0; $attempt < 100; ++$attempt) {
            $connection = @stream_socket_client('tcp://' . self::$address, $code, $message, 0.1);

            if (is_resource($connection)) {
                fclose($connection);

                return;
            }

            usleep(50_000);
        }

        self::fail('The built-in server of PHP does not answer on ' . self::$address . '.');
    }

    #[\Override]
    public static function tearDownAfterClass(): void
    {
        if (is_resource(self::$server)) {
            proc_terminate(self::$server);
            proc_close(self::$server);
        }

        self::$server = null;
        unlink(self::$log);
    }

    #[\Override]
    protected function setUp(): void
    {
        file_put_contents(self::$log, '');
    }

    /**
     * @return iterable<string, array{string, string}> the path, and how the record of the failure starts
     */
    public static function failuresNobodyAnswered(): iterable
    {
        yield 'an uncaught exception' => ['/uncaught', 'uncaught LogicException [INTERNAL] req-42: A detail only the log may see.'];
        yield 'a PHP warning, which the net throws' => ['/warning', 'uncaught ErrorException [INTERNAL] req-42: file_get_contents(/nonexistent/settings.json)'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('failuresNobodyAnswered')]
    public function aRequestThatEndsOnAnUncaughtFailureGetsStatus500AsPhpGivesIt(string $path, string $record): void
    {
        self::assertSame([500, ''], self::get($path));
        self::assertStringContainsString($record, (string) file_get_contents(self::$log));
    }

    #[Test]
    public function theStatusThatTheApplicationChoseBeforeStays(): void
    {
        self::assertSame([404, ''], self::get('/not-found'));
    }

    #[Test]
    public function theRespondClosureCanChooseAnotherStatus(): void
    {
        self::assertSame([503, 'Try again later.'], self::get('/closure'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aStatusAlreadySentStaysAndTheFailureIsStillReported(): void
    {
        self::assertSame([200, 'half a page'], self::get('/sent'));
        self::assertStringContainsString('uncaught LogicException [INTERNAL] req-42: A detail only the log may see.', (string) file_get_contents(self::$log));
    }

    /**
     * @return iterable<string, array{string, int}> the path, and the status of the answer
     */
    public static function failuresAfterHalfADocument(): iterable
    {
        yield 'an uncaught exception' => ['/printed', 503];
        yield 'a closure that ends the buffer itself' => ['/printed-and-ended', 500];
        yield 'a fatal error, after which PHP has written the status line itself' => ['/fatal', 500];
    }

    /** Half a JSON document in front of the answer is one that no client can read. */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('failuresAfterHalfADocument')]
    public function theAnswerOfTheClosureStandsAlone(string $path, int $status): void
    {
        self::assertSame([$status, 'Try again later.'], self::get($path));
    }

    #[Test]
    public function whatIsAlreadySentStaysInFrontOfTheAnswer(): void
    {
        self::assertSame([200, '{"items":[a templatehalf a pageTry again later.'], self::get('/printed-and-sent'));
    }

    #[Test]
    public function aRequestWithoutAFailureKeepsItsStatus(): void
    {
        self::assertSame([200, 'served'], self::get('/served'));
        self::assertSame('', (string) file_get_contents(self::$log));
    }

    /**
     * @return array{int, string} the status and the body of the answer
     */
    private static function get(string $path): array
    {
        $body = file_get_contents('http://' . self::$address . $path, false, stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 5]]));
        $statusLine = http_get_last_response_headers()[0] ?? '';

        return [(int) substr($statusLine, strlen('HTTP/1.0 '), 3), (string) $body];
    }
}
