<?php

declare(strict_types=1);

use KaririCode\Contract\ErrorHandling\ErrorHandler as Port;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\ErrorHandling\ErrorHandler;
use KaririCode\ErrorHandling\Provider\ErrorHandlingServiceProvider;
use KaririCode\Runtime\Enum\DriverType;
use KaririCode\Runtime\Provider\RuntimeFactory;
use KaririCode\Runtime\ValueObject\WorkerConfig;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;

require $argv[1];

final class IncidentLog extends AbstractLogger
{
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        if ($level === 'error') {
            fwrite(STDERR, ($context['correlation_id'] ?? 'runtime-only') . PHP_EOL);
        }
    }
}

final readonly class FailedRequest implements RequestHandlerInterface
{
    public function __construct(private string $mode, private ?Port $net) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $error = new RuntimeException('PRIVATE');
        if ($this->mode === 'buffered') {
            echo 'PRIVATE';
        }
        if ($this->mode === 'committed') {
            http_response_code(200);
            echo "event: started\n\n";
            ob_flush();
            flush();
            if (!headers_sent()) {
                fwrite(STDERR, "commit missing\n");
            }
        }
        if ($this->mode === 'rethrow') {
            $this->net?->report($error);
        }

        throw $error;
    }
}

$mode = $argv[2];
$container = new Container();
$container->instance(WorkerConfig::class, new WorkerConfig(DriverType::PhpFpm));
$container->instance(LoggerInterface::class, new IncidentLog());
$net = null;
if ($mode !== 'optional') {
    $container->addProvider(new ErrorHandlingServiceProvider(correlate: static fn(): string => 'request-17'));
}
$container->boot();
if ($mode !== 'optional') {
    $net = $container->get(Port::class);
    if ($net !== $container->get(ErrorHandler::class)) {
        throw new LogicException('Port and implementation diverged');
    }
}
$runtime = (new RuntimeFactory())($container);
$_SERVER = ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/orders'] + $_SERVER;
register_shutdown_function(static function () use ($runtime): void {
    fwrite(STDERR, 'failed=' . $runtime->metrics()->requestsFailed . ' status=' . http_response_code() . PHP_EOL);
});
$runtime->run(new FailedRequest($mode, $net));
