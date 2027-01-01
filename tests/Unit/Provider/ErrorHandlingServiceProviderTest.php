<?php

declare(strict_types=1);

namespace KaririCode\ErrorHandling\Tests\Unit\Provider;

use ArrayObject;
use KaririCode\Contract\ErrorHandling\ErrorHandler as ErrorHandlerContract;
use KaririCode\ErrorHandling\Core\Process\PhpProcess;
use KaririCode\ErrorHandling\Core\Reporter\ErrorLogReporter;
use KaririCode\ErrorHandling\Core\Reporter\LoggerReporter;
use KaririCode\ErrorHandling\ErrorHandler;
use KaririCode\ErrorHandling\Incident;
use KaririCode\ErrorHandling\Provider\ErrorHandlingServiceProvider;
use KaririCode\ErrorHandling\Tests\Support\ArrayContainer;
use KaririCode\ErrorHandling\Tests\Support\RecordingLogger;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use stdClass;
use TypeError;

#[CoversClass(ErrorHandlingServiceProvider::class)]
#[UsesClass(ErrorHandler::class)]
#[UsesClass(Incident::class)]
#[UsesClass(LoggerReporter::class)]
#[UsesClass(ErrorLogReporter::class)]
#[UsesClass(PhpProcess::class)]
final class ErrorHandlingServiceProviderTest extends TestCase
{
    #[Test]
    public function oneNetServesTheContractsNameAndThisPackagesClass(): void
    {
        $container = new ArrayContainer();
        (new ErrorHandlingServiceProvider())->register($container);

        $net = $container->get(ErrorHandlerContract::class);

        self::assertInstanceOf(ErrorHandler::class, $net);
        self::assertSame($net, $container->get(ErrorHandler::class));
        self::assertSame($net, $container->get(ErrorHandlerContract::class));
        self::assertSame(1, $container->builds[ErrorHandler::class] ?? 0, 'built once, the first time it is resolved');
    }

    #[Test]
    public function withAPsr3LoggerInTheContainerEachIncidentGoesToIt(): void
    {
        $logger = new RecordingLogger();
        $container = new ArrayContainer();
        $container->instance(LoggerInterface::class, $logger);
        (new ErrorHandlingServiceProvider(correlate: static fn(): string => 'req-42'))->register($container);

        $incident = self::net($container)->report(new LogicException('Ledger 7 has no owner.'));

        self::assertSame('req-42', $incident->correlationId);
        self::assertCount(1, $logger->records);
        self::assertSame(LogLevel::ERROR, $logger->records[0]['level']);
        self::assertSame('req-42', $logger->records[0]['context']['correlation_id'] ?? null);
    }

    #[Test]
    public function withoutALoggerTheIncidentsGoToThePhpErrorLog(): void
    {
        $container = new ArrayContainer();
        (new ErrorHandlingServiceProvider(correlate: static fn(): string => 'req-42'))->register($container);
        $log = (string) tempnam(sys_get_temp_dir(), 'kariricode-error-log-');
        $previous = ini_set('error_log', $log);

        try {
            self::net($container)->report(new LogicException('Ledger 7 has no owner.'));
        } finally {
            ini_set('error_log', $previous === false ? '' : $previous);
        }

        $written = (string) file_get_contents($log);
        unlink($log);

        self::assertStringContainsString('answered LogicException [INTERNAL] req-42: Ledger 7 has no owner. in ', $written);
    }

    #[Test]
    public function theRespondAndCorrelateClosuresOfTheProviderAreTheNets(): void
    {
        /** @var ArrayObject<int, string> $answers what the caller reads */
        $answers = new ArrayObject();
        $container = new ArrayContainer();
        $container->instance(LoggerInterface::class, new RecordingLogger());
        (new ErrorHandlingServiceProvider(
            respond: static function (Incident $incident) use ($answers): void {
                $answers[] = "{$incident->failure->message} Correlation ID: {$incident->correlationId}";
            },
            correlate: static fn(): string => 'req-42',
        ))->register($container);

        self::net($container)->handle(new LogicException('Ledger 7 has no owner.'));

        self::assertSame(['The server could not complete the request. Correlation ID: req-42'], $answers->getArrayCopy());
    }

    #[Test]
    public function theProviderChoosesHowMuchTheNetReserves(): void
    {
        $container = new ArrayContainer();
        (new ErrorHandlingServiceProvider(reservedBytes: 1_048_576))->register($container);
        $net = self::net($container);

        $before = memory_get_usage();
        $net->install();
        $installed = memory_get_usage();
        $net->uninstall();

        self::assertGreaterThanOrEqual(1_048_576, $installed - $before);
    }

    #[Test]
    public function anEntryUnderThePsr3NameThatIsNotALoggerFailsWhenTheNetIsBuilt(): void
    {
        $container = new ArrayContainer();
        $container->instance(LoggerInterface::class, new stdClass());
        (new ErrorHandlingServiceProvider())->register($container);

        $this->expectException(TypeError::class);

        $container->get(ErrorHandlerContract::class);
    }

    #[Test]
    public function bootingLeavesThePhpHandlersAsTheyWere(): void
    {
        $errorHandler = self::currentErrorHandler();
        $exceptionHandler = self::currentExceptionHandler();
        $container = new ArrayContainer();
        $provider = new ErrorHandlingServiceProvider();

        $provider->register($container);
        $provider->boot();
        $container->get(ErrorHandlerContract::class);

        self::assertSame($errorHandler, self::currentErrorHandler(), 'run() of kariricode/runtime installs the net, not the boot');
        self::assertSame($exceptionHandler, self::currentExceptionHandler());
    }

    private static function net(ArrayContainer $container): ErrorHandler
    {
        $net = $container->get(ErrorHandlerContract::class);
        self::assertInstanceOf(ErrorHandler::class, $net);

        return $net;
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
