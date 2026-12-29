<?php

declare(strict_types=1);

use KaririCode\Console\Contract\Command;
use KaririCode\Console\Contract\CommandContext;
use KaririCode\Console\Contract\CommandMiddleware;
use KaririCode\Console\Contract\Input;
use KaririCode\Console\Contract\InputDefinition;
use KaririCode\Console\Contract\Output;
use KaririCode\Console\Core\Application;
use KaririCode\Console\Core\CommandRegistry;
use KaririCode\Console\Core\Input\ArgvInput;
use KaririCode\Console\Core\Output\ConsoleOutput;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\Console\Enum\ExitCodePolicy;
use KaririCode\Console\ValueObject\CommandResult;
use KaririCode\Contract\ErrorHandling\ErrorHandler as HandlerPort;
use KaririCode\ErrorHandling\Contract\Reporter;
use KaririCode\ErrorHandling\ErrorHandler;
use KaririCode\ErrorHandling\Incident;
use KaririCode\Grpc\Contract\ServiceHandler;
use KaririCode\Grpc\Core\Handler\UnaryHandler;
use KaririCode\Grpc\Core\Message\GrpcRequest;
use KaririCode\Grpc\Core\Message\GrpcResponse;
use KaririCode\Grpc\Core\Server\MethodDescriptor;
use KaririCode\Grpc\Core\Server\ServiceRegistry;
use KaririCode\Grpc\Enum\StatusCode;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Middleware\ProblemDetailsMiddleware;
use KaririCode\Runtime\Core\Http\HttpMessageFactory;
use KaririCode\Runtime\Core\Lifecycle\RequestCycle;
use KaririCode\Runtime\Core\Lifecycle\WorkerLifecycle;
use KaririCode\Runtime\Core\Sandbox\RequestSandbox;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

require $argv[1];

final class Capture implements Reporter
{
    public array $records = [];

    public function report(Incident $incident): void
    {
        $this->records[] = $incident;
    }
}

// One instance per HTTP request. Only the public Contract port crosses the boundary.
final class RequestReport
{
    private ?string $id = null;

    public function __construct(private readonly HandlerPort $handler) {}

    public function record(Throwable $error): void
    {
        $this->id = $this->handler->report($error)->correlationId;
    }

    public function correlation(): ?string
    {
        return $this->id;
    }
}

final readonly class PublicCommandErrors implements CommandMiddleware
{
    public function __construct(private Reporter $sink, private ExitCodePolicy $policy) {}

    public function handle(CommandContext $context, callable $next): CommandResult
    {
        try {
            return $next($context);
        } catch (Throwable $error) {
            $handler = new ErrorHandler(reporter: $this->sink, correlate: static fn() => $context->traceId->value);
            $incident = $handler->report($error);
            $line = "Command failed [{$incident->correlationId}]";
            $context->output->errorOutput->writeln($line);

            return new CommandResult(
                exitCode: $this->policy->forFailure($error),
                commandName: $context->commandName,
                errorMessage: $line,
            );
        }
    }
}

function verify(bool $condition, string $scenario): void
{
    if (!$condition) {
        throw new LogicException($scenario);
    }
}

$sink = new Capture();
if (isset($argv[2])) {
    $policy = $argv[2] === 'sysexits' ? ExitCodePolicy::Sysexits : ExitCodePolicy::Conventional;
    $app = new Application(new CommandRegistry(), exitCodes: $policy);
    $app->addMiddleware(new PublicCommandErrors($sink, $policy));
    $app->add(new class implements Command {
        public string $name = 'orders:sync';
        public string $description = 'Exercise a failed sync';

        public function configure(InputDefinition $definition): void {}

        public function execute(Input $input, Output $output): ExitCode
        {
            throw new RuntimeException('PRIVATE');
        }
    });
    $code = $app->dispatch(new ArgvInput(['orders:sync']), new ConsoleOutput(decorated: false));
    verify(count($sink->records) === 1, 'CLI report');
    file_put_contents($argv[3], $sink->records[0]->correlationId);
    exit($code);
}

$handler = new ErrorHandler(reporter: $sink);
$report = new RequestReport($handler);
$middleware = new ProblemDetailsMiddleware(report: $report->record(...), correlate: $report->correlation(...));
$response = $middleware->process(new ServerRequest('GET', '/orders'), new class implements RequestHandlerInterface {
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        throw new RuntimeException('PRIVATE');
    }
});
$json = (string) $response->getBody();
$body = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
verify($response->getStatusCode() === 500 && $body['status'] === 500 && !str_contains($json, 'PRIVATE'), 'HTTP output');
verify(count($sink->records) === 1 && $body['correlationId'] === $sink->records[0]->correlationId, 'HTTP report');

$registry = new ServiceRegistry();
$registry->register(new class implements ServiceHandler {
    public function serviceName(): string
    {
        return 'shop.Orders';
    }

    public function handle(string $method, GrpcRequest $request): GrpcResponse
    {
        throw new RuntimeException('PRIVATE');
    }
}, new MethodDescriptor('shop.Orders', 'Get'));
$rpc = new UnaryHandler($registry, onError: $handler->report(...));
$result = $rpc->handle(GrpcRequest::fromPath('/shop.Orders/Get'));
verify($result->status->code === StatusCode::Internal && $result->message === '', 'gRPC response');
verify(count($sink->records) === 2 && $result->status->message === $sink->records[1]->failure->message, 'gRPC report');
verify(!str_contains($result->status->message, 'PRIVATE') && $result->status->details === [], 'gRPC projection');
echo "PASS HTTP middleware and gRPC unary dispatch\n";

// One worker, two failures, no incoming IDs. The reporter owns both generated IDs.
$lifecycle = new WorkerLifecycle();
$lifecycle->useErrorHandler($handler);
$cycle = new RequestCycle(new RequestSandbox(), $lifecycle);
$factory = new HttpMessageFactory();
$answers = [];
foreach (['first', 'second'] as $operation) {
    $cycle->runWithCorrelation(
        static fn() => throw new RuntimeException($operation),
        static function (?string $id) use ($factory, &$answers): void {
            $answers[] = $factory->serverErrorResponse($id);
        },
    );
}
verify(count($sink->records) === 4 && count($answers) === 2, 'one report per failed request');
foreach ($answers as $index => $answer) {
    $expected = $sink->records[2 + $index]->correlationId;
    verify($answer->getHeader('X-Correlation-ID') === [$expected], 'Runtime must quote the reported ID');
    verify($answer->getStatusCode() === 500 && (string) $answer->getBody() === '{"error":"Internal Server Error"}', 'stable body');
}
verify($answers[0]->getHeader('X-Correlation-ID') !== $answers[1]->getHeader('X-Correlation-ID'), 'worker ID isolation');
echo "PASS Runtime incident correlation across consecutive failures\n";
