<?php

declare(strict_types=1);

namespace KaririCode\ErrorHandling\Tests\Unit;

use ErrorException;
use KaririCode\Contract\ErrorHandling\ErrorHandler as ErrorHandlerContract;
use KaririCode\Contract\ErrorHandling\Incident as IncidentContract;
use KaririCode\ErrorHandling\Core\Reporter\ErrorLogReporter;
use KaririCode\ErrorHandling\Disposition;
use KaririCode\ErrorHandling\ErrorHandler;
use KaririCode\ErrorHandling\Incident;
use KaririCode\ErrorHandling\Tests\Support\BrokenClientText;
use KaririCode\ErrorHandling\Tests\Support\FakeProcess;
use KaririCode\ErrorHandling\Tests\Support\RecordingReporter;
use KaririCode\ErrorHandling\Tests\Support\Terminated;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(ErrorHandler::class)]
#[UsesClass(Incident::class)]
#[UsesClass(ErrorLogReporter::class)]
final class ErrorHandlerTest extends TestCase
{
    private const string GENERIC = 'The server could not complete the request.';

    private FakeProcess $process;

    private RecordingReporter $reporter;

    /** @var list<Incident> */
    private array $answered = [];

    #[\Override]
    protected function setUp(): void
    {
        $this->process = new FakeProcess();
        $this->reporter = new RecordingReporter();
        $this->answered = [];
    }

    #[Test]
    public function installStacksOneErrorAndOneExceptionHandlerAndRegistersTheShutdownCheck(): void
    {
        $this->handler()->install();

        self::assertSame([1, 1, 1], $this->installed());
    }

    #[Test]
    public function anEdgeThatKnowsOnlyTheContractsPortReportsOnceAndQuotesTheCorrelationId(): void
    {
        $errors = $this->handler(static fn(): string => 'req-42');
        self::assertInstanceOf(ErrorHandlerContract::class, $errors);
        $edge = static fn(ErrorHandlerContract $port, \Throwable $failure): IncidentContract => $port->report($failure);
        $failure = new RuntimeException('connection to db.internal refused');

        $incident = $edge($errors, $failure);

        self::assertInstanceOf(IncidentContract::class, $incident);
        self::assertSame('req-42', $incident->correlationId);
        self::assertSame($incident, $edge($errors, $failure), 'the same incident, reported once');
        self::assertSame(['answered RuntimeException'], $this->reporter->summary());
        self::assertSame([], $this->answered, 'report() answers nothing');
    }

    #[Test]
    public function installingTwiceInstallsOnce(): void
    {
        $errors = $this->handler();
        $errors->install();
        $errors->install();

        self::assertSame([1, 1, 1], $this->installed());
    }

    #[Test]
    public function uninstallRemovesBothHandlersAndAReinstallRegistersNoSecondShutdownCheck(): void
    {
        $errors = $this->handler();
        $errors->install();
        $errors->uninstall();

        self::assertSame([0, 0, 1], $this->installed());

        $errors->install();

        self::assertSame([1, 1, 1], $this->installed());
    }

    #[Test]
    public function uninstallWithoutInstallLeavesTheHandlersOfOthersInPlace(): void
    {
        $this->process->pushErrorHandler(static fn(): bool => true);
        $this->process->pushExceptionHandler(static function (): void {});

        $this->handler()->uninstall();

        self::assertSame([1, 1, 0], $this->installed());
    }

    #[Test]
    public function installReservesMemoryThatUninstallAndShutdownGiveBack(): void
    {
        // PHP allocates memory of its own on the first call of a method, so each one runs once before the measurement
        $first = $this->handler();
        $first->install();
        $this->process->shutDown();
        $first->uninstall();
        $errors = $this->handler();

        $before = memory_get_usage();
        $errors->install();
        $installed = memory_get_usage();
        $errors->uninstall();
        $uninstalled = memory_get_usage();
        $errors->install();
        $reinstalled = memory_get_usage();
        $this->process->shutDown();
        $shutDown = memory_get_usage(); // read before any assertion allocates

        self::assertGreaterThanOrEqual(65536, $installed - $before);
        self::assertGreaterThanOrEqual(65536, $installed - $uninstalled);
        self::assertGreaterThanOrEqual(65536, $reinstalled - $shutDown, 'shutdown frees the reserve before anything else');
    }

    #[Test]
    #[Group('fail-closed')]
    public function anUncaughtThrowableIsReportedAnsweredAndEndsTheProcessWithStatus255(): void
    {
        $this->handler()->install();
        $error = new LogicException('A detail only the log may see.');

        try {
            $this->process->throwUncaught($error);
            self::fail('The process goes on');
        } catch (Terminated $end) {
            self::assertSame(255, $end->status);
        }

        self::assertSame(['uncaught LogicException'], $this->reporter->summary());
        self::assertSame($error, $this->reporter->incidents[0]->error);
        self::assertSame([$this->reporter->incidents[0]], $this->answered);
        self::assertSame(self::GENERIC, $this->answered[0]->failure->message);
    }

    #[Test]
    public function aWarningIsThrownAsAnErrorExceptionWhereItHappened(): void
    {
        $this->handler()->install();

        try {
            $this->process->raise(E_WARNING, 'Undefined variable $total', '/app/src/Invoice.php', 41);
            self::fail('The warning is not thrown');
        } catch (ErrorException $error) {
            self::assertSame(
                [E_WARNING, 'Undefined variable $total', '/app/src/Invoice.php', 41, 0],
                [$error->getSeverity(), $error->getMessage(), $error->getFile(), $error->getLine(), $error->getCode()],
            );
        }

        self::assertSame([], $this->reporter->incidents, 'the code that raised it may still catch it');
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function errorsThatAreThrown(): iterable
    {
        yield 'E_WARNING' => [E_WARNING];
        yield 'E_NOTICE' => [E_NOTICE];
        yield 'E_USER_WARNING' => [E_USER_WARNING];
        yield 'E_USER_NOTICE' => [E_USER_NOTICE];
        yield 'E_USER_ERROR' => [E_USER_ERROR];
        yield 'E_RECOVERABLE_ERROR' => [E_RECOVERABLE_ERROR];
    }

    #[Test]
    #[DataProvider('errorsThatAreThrown')]
    public function everyErrorThatIsNotADeprecationIsThrown(int $severity): void
    {
        $this->handler()->install();

        $this->expectException(ErrorException::class);

        $this->process->raise($severity, 'An error.');
    }

    #[Test]
    public function anErrorSilencedByTheLevelOrByTheAtOperatorIsLeftToPhp(): void
    {
        $this->handler()->install();

        $this->process->errorReporting = E_ALL & ~E_WARNING;
        self::assertFalse($this->process->raise(E_WARNING, 'Silenced by the ini level.'));

        // What error_reporting() returns inside `@`: the fatal levels only
        $this->process->errorReporting = E_ERROR | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR | E_PARSE;
        self::assertFalse($this->process->raise(E_NOTICE, 'Silenced by @.'));
        self::assertFalse($this->process->raise(E_DEPRECATED, 'Silenced by @.'));

        self::assertSame([], $this->reporter->incidents);
    }

    #[Test]
    public function aDeprecationIsReportedOnceForEachPlaceAndTheCodeGoesOn(): void
    {
        $this->handler()->install();

        self::assertTrue($this->process->raise(E_DEPRECATED, 'Passing null is deprecated.', '/app/src/A.php', 10));
        self::assertTrue($this->process->raise(E_DEPRECATED, 'Passing null is deprecated.', '/app/src/A.php', 10));
        self::assertTrue($this->process->raise(E_USER_DEPRECATED, 'Use total() instead.', '/app/src/A.php', 11));
        self::assertTrue($this->process->raise(E_USER_DEPRECATED, 'Use total() instead.', '/app/src/B.php', 10));

        self::assertSame(['deprecated ErrorException', 'deprecated ErrorException', 'deprecated ErrorException'], $this->reporter->summary());
        self::assertSame(
            ['/app/src/A.php:10', '/app/src/A.php:11', '/app/src/B.php:10'],
            array_map(static fn(Incident $incident): string => $incident->error->getFile() . ':' . $incident->error->getLine(), $this->reporter->incidents),
        );
        self::assertSame([], $this->answered, 'a deprecation is not answered');
    }

    #[Test]
    public function anErrorRaisedWhileAReporterRunsIsLeftToPhp(): void
    {
        /** @var \ArrayObject<int, bool> $returned */
        $returned = new \ArrayObject();
        $this->reporter = new RecordingReporter(function () use ($returned): void {
            $returned[] = $this->process->raise(E_WARNING, 'The log file is full.');
        });
        $errors = $this->handler();
        $errors->install();

        $errors->handle(new LogicException('A bug.'));

        self::assertSame([false], $returned->getArrayCopy());
        self::assertSame(['uncaught LogicException'], $this->reporter->summary());
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function fatalErrors(): iterable
    {
        yield 'E_ERROR' => [E_ERROR];
        yield 'E_PARSE' => [E_PARSE];
        yield 'E_CORE_ERROR' => [E_CORE_ERROR];
        yield 'E_COMPILE_ERROR' => [E_COMPILE_ERROR];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('fatalErrors')]
    public function aFatalErrorIsReportedAndAnsweredAtShutdown(int $type): void
    {
        $this->handler()->install();
        $this->process->lastError = ['type' => $type, 'message' => 'Allowed memory size of 134217728 bytes exhausted', 'file' => '/app/src/Export.php', 'line' => 88];

        $this->process->shutDown();

        self::assertSame(['fatal ErrorException'], $this->reporter->summary());
        $error = $this->reporter->incidents[0]->error;
        self::assertInstanceOf(ErrorException::class, $error);
        self::assertSame(
            [$type, 'Allowed memory size of 134217728 bytes exhausted', '/app/src/Export.php', 88, 0],
            [$error->getSeverity(), $error->getMessage(), $error->getFile(), $error->getLine(), $error->getCode()],
        );
        self::assertSame($this->reporter->incidents, $this->answered);
    }

    /**
     * @return iterable<string, array{int|null}>
     */
    public static function lastErrorsThatAreNotFatal(): iterable
    {
        yield 'none' => [null];
        yield 'E_WARNING' => [E_WARNING];
        yield 'E_USER_ERROR, which the error handler took' => [E_USER_ERROR];
        yield 'E_DEPRECATED' => [E_DEPRECATED];
        yield 'E_COMPILE_WARNING' => [E_COMPILE_WARNING];
    }

    #[Test]
    #[DataProvider('lastErrorsThatAreNotFatal')]
    public function aLastErrorThatIsNotFatalIsLeftAlone(?int $type): void
    {
        $this->handler()->install();
        $this->process->lastError = $type === null ? null : ['type' => $type, 'message' => 'An old warning.', 'file' => '/app/a.php', 'line' => 1];

        $this->process->shutDown();

        self::assertSame([], $this->reporter->incidents);
        self::assertSame([], $this->answered);
    }

    #[Test]
    public function afterUninstallTheShutdownCheckDoesNothing(): void
    {
        $errors = $this->handler();
        $errors->install();
        $errors->uninstall();
        $this->process->lastError = ['type' => E_ERROR, 'message' => 'Maximum execution time of 30 seconds exceeded', 'file' => '/app/a.php', 'line' => 3];

        $this->process->shutDown();

        self::assertSame([], $this->reporter->incidents);
    }

    #[Test]
    public function aThrowableIsReportedOnceHoweverOftenItArrives(): void
    {
        $errors = $this->handler();
        $error = new LogicException('A bug.');

        $first = $errors->report($error);
        $second = $errors->handle($error);
        $third = $errors->handle($error);

        self::assertSame(['answered LogicException'], $this->reporter->summary());
        self::assertSame($first, $second);
        self::assertSame($first, $third);
        self::assertSame([$first, $first], $this->answered, 'each handle() answers; the report is the first one');
    }

    #[Test]
    public function aFailureAnEdgeAnsweredIsReportedAndNotAnsweredAgain(): void
    {
        $incident = $this->handler()->report(new RuntimeException('Connection refused.'));

        self::assertSame(Disposition::Answered, $incident->disposition);
        self::assertSame([$incident], $this->reporter->incidents);
        self::assertSame([], $this->answered);
    }

    #[Test]
    public function twoThrowablesAreTwoIncidents(): void
    {
        $errors = $this->handler();

        $one = $errors->handle(new LogicException('One.'));
        $two = $errors->handle(new LogicException('Two.'));

        self::assertNotSame($one, $two);
        self::assertCount(2, $this->reporter->incidents);
    }

    #[Test]
    public function theCorrelateClosureGivesTheIdOfEachIncident(): void
    {
        $incident = $this->handler(correlate: static fn(): string => '4bf92f3577b34da6a3ce929d0e0e4736')->handle(new LogicException('A bug.'));

        self::assertSame('4bf92f3577b34da6a3ce929d0e0e4736', $incident->correlationId);
    }

    /**
     * @return iterable<string, array{\Closure(): mixed}>
     */
    public static function correlationsThatGiveNoUsableId(): iterable
    {
        yield 'an unsafe ID' => [static fn(): string => "req-1\nforged"];
        yield 'not a string' => [static fn(): int => 42];
        yield 'no ID' => [static fn(): ?string => null];
        yield 'a failure' => [static fn(): never => throw new RuntimeException('No trace context.')];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('correlationsThatGiveNoUsableId')]
    public function withoutAUsableIdTheIncidentGetsANewOne(\Closure $correlate): void
    {
        $incident = $this->handler(correlate: $correlate)->handle(new LogicException('A bug.'));

        self::assertMatchesRegularExpression('/\A[0-9a-f]{32}\z/', $incident->correlationId);
        self::assertSame(['uncaught LogicException'], $this->reporter->summary());
    }

    #[Test]
    #[Group('fail-closed')]
    public function whenTheReporterFailsTheIncidentAndThatFailureGoToThePhpErrorLog(): void
    {
        $this->reporter = new RecordingReporter(static function (): void {
            throw new RuntimeException('The log server is down.');
        });

        $incident = $this->handler(correlate: static fn(): string => 'req-42')->handle(new LogicException('A bug.'));

        self::assertCount(2, $this->process->logged);
        self::assertStringStartsWith('uncaught LogicException [INTERNAL] req-42: A bug.', $this->process->logged[0]);
        self::assertStringStartsWith('uncaught RuntimeException [INTERNAL] req-42: The log server is down.', $this->process->logged[1]);
        self::assertSame([$incident], $this->answered, 'the caller is still answered');
    }

    #[Test]
    #[Group('fail-closed')]
    public function anExceptionThatCannotBeClassifiedIsReportedWithThatFailureAndAnsweredWithTheGenericText(): void
    {
        $errors = $this->handler(static fn(): string => 'req-42');
        $thrown = new RuntimeException('The template of the text is missing.');
        $error = new BrokenClientText('Invoice 7 was refused.', $thrown);

        $incident = $errors->handle($error); // a worker loop goes on after it

        self::assertSame(['uncaught ' . BrokenClientText::class, 'uncaught ErrorException'], $this->reporter->summary());
        self::assertSame([$error, $thrown], [$this->reporter->incidents[0]->error, $this->reporter->incidents[1]->error->getPrevious()]);
        self::assertSame(['req-42', 'req-42'], array_map(static fn(Incident $reported): string => $reported->correlationId, $this->reporter->incidents));
        self::assertSame([$incident], $this->answered);
        self::assertSame(self::GENERIC, $incident->failure->message);
        self::assertSame($incident, $errors->report($error));
        self::assertCount(2, $this->reporter->incidents, 'each of the two is reported once');
    }

    #[Test]
    #[Group('fail-closed')]
    public function anIncidentWhoseReporterEndsTheProcessGoesToThePhpErrorLogAfterTheFatalError(): void
    {
        $this->reporter = new RecordingReporter(function (): void {
            // What PHP does when the reporter runs into a fatal error
            $this->process->lastError = ['type' => E_ERROR, 'message' => 'Maximum execution time of 30 seconds exceeded', 'file' => '/app/src/Tracker.php', 'line' => 12];
            $this->process->shutDown();
        });
        $errors = $this->handler(static fn(): string => 'req-42');
        $errors->install();

        $errors->report(new LogicException('A bug.'));

        self::assertCount(2, $this->process->logged);
        self::assertStringStartsWith('fatal ErrorException [INTERNAL] req-42: Maximum execution time of 30 seconds exceeded', $this->process->logged[0]);
        self::assertStringStartsWith('answered LogicException [INTERNAL] req-42: A bug.', $this->process->logged[1]);
        self::assertSame(['fatal ErrorException'], array_map(static fn(Incident $answered): string => $answered->disposition->value . ' ' . $answered->error::class, $this->answered));
    }

    #[Test]
    #[Group('fail-closed')]
    public function whenThePhpErrorLogFailsTooTheHandlerStillReturns(): void
    {
        $this->reporter = new RecordingReporter(static function (): void {
            throw new RuntimeException('The log server is down.');
        });
        $this->process->logFails = true;

        $incident = $this->handler()->handle(new LogicException('A bug.'));

        self::assertSame([], $this->process->logged);
        self::assertSame([$incident], $this->answered);
    }

    #[Test]
    public function aReporterThatReportsFromInsideReportReachesThePhpErrorLog(): void
    {
        /** @var \ArrayObject<string, ErrorHandler> $holder */
        $holder = new \ArrayObject();
        $this->reporter = new RecordingReporter(static function () use ($holder): void {
            // Bound the stimulus even if the production reentrancy guard is removed.
            static $nested = false;
            if ($nested) {
                return;
            }
            $nested = true;

            $inner = $holder['errors'] ?? null;
            self::assertInstanceOf(ErrorHandler::class, $inner);
            $inner->report(new RuntimeException('Reported from inside.'));
        });
        $errors = $this->handler();
        $holder['errors'] = $errors;

        $errors->handle(new LogicException('A bug.'));

        self::assertSame(['uncaught LogicException'], $this->reporter->summary());
        self::assertCount(1, $this->process->logged);
        self::assertStringStartsWith('answered RuntimeException [INTERNAL] ', $this->process->logged[0]);
    }

    #[Test]
    public function withoutAReporterIncidentsGoToThePhpErrorLog(): void
    {
        (new ErrorHandler(process: $this->process))->handle(new LogicException('A bug.'));

        self::assertCount(1, $this->process->logged);
        self::assertStringStartsWith('uncaught LogicException [INTERNAL] ', $this->process->logged[0]);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aRespondClosureThatFailsHasItsFailureReportedUnderTheSameId(): void
    {
        $calls = 0;
        $errors = new ErrorHandler(
            reporter: $this->reporter,
            respond: static function (): void {
                throw new RuntimeException('Headers already sent.');
            },
            correlate: static function () use (&$calls): string {
                return 'req-' . ++$calls;
            },
            process: $this->process,
        );

        $incident = $errors->handle(new LogicException('A bug.'));

        self::assertSame(['uncaught LogicException', 'uncaught RuntimeException'], $this->reporter->summary());
        self::assertSame(['req-1', 'req-1'], array_map(static fn(Incident $reported): string => $reported->correlationId, $this->reporter->incidents));
        self::assertSame($incident, $this->reporter->incidents[0]);
    }

    #[Test]
    public function placesWhoseFileAndLineReadAlikeAreStillTwoPlaces(): void
    {
        $this->handler()->install();

        $this->process->raise(E_DEPRECATED, 'Old API.', '/app/a.php', 10);
        $this->process->raise(E_DEPRECATED, 'Old API.', '/app/a.php1', 0);

        self::assertCount(2, $this->reporter->incidents);
    }

    #[Test]
    public function withoutARespondClosureNothingIsAnswered(): void
    {
        $incident = (new ErrorHandler(reporter: $this->reporter, process: $this->process))->handle(new LogicException('A bug.'));

        self::assertSame([$incident], $this->reporter->incidents);
    }

    /** @param (\Closure(): mixed)|null $correlate */
    private function handler(?\Closure $correlate = null): ErrorHandler
    {
        return new ErrorHandler(
            reporter: $this->reporter,
            respond: function (Incident $incident): void {
                $this->answered[] = $incident;
            },
            correlate: $correlate,
            process: $this->process,
        );
    }

    /** @return array{int, int, int} error handlers, exception handlers, shutdown callbacks */
    private function installed(): array
    {
        return [count($this->process->errorHandlers), count($this->process->exceptionHandlers), count($this->process->shutdownCallbacks)];
    }

    #[Test]
    #[Group('fail-closed')]
    public function aReporterThatSuspendsItsFiberDoesNotHoldTheNetForTheOthers(): void
    {
        $this->reporter = new RecordingReporter(static function (Incident $incident): void {
            if ($incident->error->getMessage() === 'slow') {
                \Fiber::suspend();
            }
        });
        $errors = $this->handler();
        $errors->install();
        $waiting = new \Fiber(static fn(): \KaririCode\Contract\ErrorHandling\Incident => $errors->report(new LogicException('slow')));
        $waiting->start();

        $thrown = null;
        try {
            $this->process->raise(E_WARNING, 'Undefined array key "id"');
        } catch (\ErrorException $thrown) {
        }
        $other = new \Fiber(static fn(): \KaririCode\Contract\ErrorHandling\Incident => $errors->report(new RuntimeException('another Fiber')));
        $other->start();
        $errors->report(new RuntimeException('the main program'));

        self::assertSame('Undefined array key "id"', $thrown?->getMessage());
        self::assertSame(['slow', 'another Fiber', 'the main program'], array_map(static fn(Incident $incident): string => $incident->error->getMessage(), $this->reporter->incidents));
        $waiting->resume();
        self::assertTrue($waiting->isTerminated());
        self::assertSame([], $this->process->logged);
    }

    /** With a guard for the running Fiber alone, a reporter that writes from a Fiber of its own would call itself without an end. */
    #[Test]
    #[Group('fail-closed')]
    public function whatAReporterRunsInAFiberOfItsOwnIsStillInsideTheReporter(): void
    {
        /** @var \ArrayObject<string, ErrorHandler> $holder */
        $holder = new \ArrayObject();
        $returned = null;
        $this->reporter = new RecordingReporter(function () use ($holder, &$returned): void {
            static $nested = false;
            if ($nested) {
                return;
            }
            $nested = true;

            (new \Fiber(function () use ($holder, &$returned): void {
                $returned = $this->process->raise(E_WARNING, 'The socket is closed.');
                $inner = $holder['errors'] ?? null;
                self::assertInstanceOf(ErrorHandler::class, $inner);
                $inner->report(new RuntimeException('Reported from inside.'));
            }))->start();
        });
        $holder['errors'] = $errors = $this->handler();
        $errors->install();

        foreach (['outside a Fiber', 'inside one'] as $place) {
            $outer = static fn(): \KaririCode\Contract\ErrorHandling\Incident => $errors->report(new LogicException($place));
            $place === 'inside one' ? (new \Fiber($outer))->start() : $outer();
        }

        self::assertFalse($returned, 'PHP handles an error raised inside the reporter');
        self::assertSame(['answered LogicException', 'answered LogicException'], $this->reporter->summary());
        self::assertCount(1, $this->process->logged);
        self::assertStringStartsWith('answered RuntimeException [INTERNAL] ', $this->process->logged[0]);
    }

    /** A scheduler that gives up a Fiber drops it, and the incident went with it. */
    #[Test]
    #[Group('fail-closed')]
    public function theIncidentOfAFiberThatPhpDestroysInsideTheReporterReachesThePhpErrorLog(): void
    {
        $this->reporter = new RecordingReporter(static function (): void {
            \Fiber::suspend();
        });
        $errors = $this->handler(static fn(): string => 'req-42');
        $fiber = new \Fiber(static fn(): \KaririCode\Contract\ErrorHandling\Incident => $errors->report(new LogicException('A bug.')));
        $fiber->start();
        self::assertSame('', implode("\n", $this->process->logged));

        unset($fiber);

        self::assertCount(1, $this->process->logged, 'without a run of the cycle collector');
        self::assertStringStartsWith('answered LogicException [INTERNAL] req-42: A bug.', $this->process->logged[0]);
        $errors->install();
        self::assertNotNull($this->thrownBy(E_WARNING), 'the guard is gone with the Fiber');
    }

    /** The write is what suspends such a reporter, so nobody knows whether it was sent: twice is better than never. */
    #[Test]
    #[Group('fail-closed')]
    public function theIncidentOfAReporterStillSuspendedWhenTheScriptEndsIsWrittenOnceToThePhpErrorLog(): void
    {
        $this->reporter = new RecordingReporter(static function (): void {
            \Fiber::suspend();
        });
        $errors = $this->handler(static fn(): string => 'req-42');
        $errors->install();
        $fiber = new \Fiber(static fn(): \KaririCode\Contract\ErrorHandling\Incident => $errors->report(new LogicException('A bug.')));
        $fiber->start();

        $this->process->shutDown();
        unset($fiber);   // what PHP does after the shutdown functions

        self::assertCount(1, $this->process->logged);
        self::assertStringStartsWith('answered LogicException [INTERNAL] req-42: A bug.', $this->process->logged[0]);
    }

    /** @return iterable<string, array{int, int}> what the application asks for, and the least it gets */
    public static function reserves(): iterable
    {
        yield 'more than the net takes' => [1_048_576, 1_048_576];
        yield 'less than the net takes' => [1, 65_536];
    }

    #[Test]
    #[DataProvider('reserves')]
    public function theApplicationChoosesHowMuchInstallReserves(int $asked, int $reserved): void
    {
        $first = $this->handler();
        $first->install();
        $first->uninstall();
        $errors = $this->handler();
        $errors->reserveMemory($asked);

        $before = memory_get_usage();
        $errors->install();
        $installed = memory_get_usage();

        self::assertGreaterThanOrEqual($reserved, $installed - $before);
        self::assertLessThan($reserved * 1.5, $installed - $before);
    }

    /** What the script printed is no part of the answer of a request that ended on a failure; a worker loop goes on with it. */
    #[Test]
    #[Group('fail-closed')]
    public function whatTheScriptPrintedIsDiscardedBeforeTheAnswerOfAFailureThatEndedIt(): void
    {
        $errors = $this->handler();
        $errors->install();

        $errors->handle(new LogicException('A job failed.'));
        $errors->report(new LogicException('An edge answered it.'));
        self::assertSame(0, $this->process->discards);

        try {
            $this->process->throwUncaught(new LogicException('A bug.'));
        } catch (Terminated) {
        }
        self::assertSame(1, $this->process->discards);

        $this->process->lastError = ['type' => E_ERROR, 'message' => 'Out of memory', 'file' => '/app/src/Export.php', 'line' => 12];
        $this->process->shutDown();
        self::assertSame(2, $this->process->discards);
        self::assertCount(3, $this->answered);
    }

    #[Test]
    public function withoutARespondClosureWhatTheScriptPrintedStays(): void
    {
        $errors = new ErrorHandler(reporter: $this->reporter, process: $this->process);
        $errors->install();

        try {
            $this->process->throwUncaught(new LogicException('A bug.'));
        } catch (Terminated) {
        }

        self::assertSame(0, $this->process->discards);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aBufferThatCannotBeEmptiedDoesNotStopTheAnswer(): void
    {
        $this->process->discardFails = true;
        $errors = $this->handler();
        $errors->install();

        try {
            $this->process->throwUncaught(new LogicException('A bug.'));
        } catch (Terminated $ended) {
        }

        self::assertSame(255, ($ended ?? null)?->status);
        self::assertCount(1, $this->answered);
        self::assertSame(['uncaught LogicException'], $this->reporter->summary());
    }

    private function thrownBy(int $severity): ?\ErrorException
    {
        try {
            $this->process->raise($severity, 'A warning.');
        } catch (\ErrorException $thrown) {
            return $thrown;
        }

        return null;
    }
}
