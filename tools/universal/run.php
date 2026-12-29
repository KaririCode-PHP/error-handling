<?php

declare(strict_types=1);

use KaririCode\Console\Enum\ExitCodePolicy;
use KaririCode\Contract\Exception as Family;
use KaririCode\Contract\Resilience\RateLimitDecision;
use KaririCode\Contract\Result\ValidationError;
use KaririCode\Contract\Result\ValidationResult;
use KaririCode\ErrorHandling\Contract\Reporter;
use KaririCode\ErrorHandling\ErrorHandler;
use KaririCode\ErrorHandling\Incident;
use KaririCode\ErrorHandling\Tests\Support\BrokenClientText;
use KaririCode\ErrorHandling\Tests\Support\FakeProcess;
use KaririCode\ErrorHandling\Tests\Support\RecordingReporter;
use KaririCode\Exception\Category;
use KaririCode\Exception\Failure;
use KaririCode\Grpc\Core\Message\Status;
use KaririCode\Http\Core\Problem\ProblemDetails;

require __DIR__ . '/bootstrap.php';

function check(bool $ok, string $label): void
{
    if (!$ok) {
        throw new LogicException($label);
    }
}

// Expected outputs are independent of the implementations under test.
$cases = [
    [new class ('Invalid quantity') extends Exception implements Family\Validation {}, Category::Validation, 422, 3, 65],
    [new class ('Malformed input') extends Exception implements Family\Protocol {}, Category::Protocol, 400, 3, 64],
    [new class ('Missing order') extends Exception implements Family\NotFound {}, Category::NotFound, 404, 5, 66],
    [new class ('PRIVATE') extends Exception implements Family\Unauthenticated {}, Category::Unauthenticated, 401, 16, 77],
    [new class ('PRIVATE') extends Exception implements Family\PermissionDenied {}, Category::PermissionDenied, 403, 7, 77],
    [new class ('PRIVATE') extends Exception implements Family\Conflict {}, Category::Conflict, 409, 10, 75],
    [new class ('PRIVATE') extends Exception implements Family\ResourceExhausted {
        public ?int $retryAfterSeconds = 9;
    }, Category::ResourceExhausted, 429, 8, 75],
    [new class ('PRIVATE') extends Exception implements Family\DeadlineExceeded {}, Category::DeadlineExceeded, 504, 4, 75],
    [new class ('PRIVATE') extends Exception implements Family\Runtime {}, Category::Runtime, 500, 14, 75],
    [new class ('PRIVATE') extends Exception implements Family\Configuration {}, Category::Configuration, 500, 13, 78],
    [new class ('PRIVATE') extends Exception implements Family\ContainerFailure {}, Category::ContainerFailure, 500, 13, 70],
    [new RuntimeException('PRIVATE'), Category::Internal, 500, 13, 70],
];

$http = new ProblemDetails();
$seen = [];
foreach ($cases as [$error, $category, $status, $rpc, $exit]) {
    $seen[$category->value] = true;
    $sink = new RecordingReporter();
    $handler = new ErrorHandler(reporter: $sink, process: new FakeProcess());
    // This application knows the concrete implementation. The port alone only exposes correlation.
    $incident = $category->isClientFault() ? null : $handler->report($error);
    $failure = $incident?->failure ?? Failure::of($error);
    $id = $incident?->correlationId;
    check($failure->category === $category, $category->value);
    $response = $http->encode($failure, $id);
    $body = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
    $grpc = Status::of($failure);
    $stderr = $failure->message . ($id === null ? '' : " [$id]") . PHP_EOL;
    check($response->getHeaderLine('Content-Type') === 'application/problem+json', 'content type');
    check($status === $response->getStatusCode() && $status === $body['status'], 'HTTP');
    if ($status === 401) {
        check($response->getHeaderLine('WWW-Authenticate') === 'Bearer', 'challenge');
    }
    if ($status === 429) {
        check($response->getHeaderLine('Retry-After') === '9', 'quota header');
    }
    check($body['detail'] === $failure->message && ($body['correlationId'] ?? null) === $id, 'projection');
    check($grpc->code->value === $rpc && $grpc->message === $failure->message, 'gRPC');
    check(ExitCodePolicy::Conventional->forFailure($error)->exitCode() === 1, 'conventional');
    check(ExitCodePolicy::Sysexits->forFailure($error)->exitCode() === $exit, 'sysexits');
    check(!str_contains(json_encode([$body, $grpc->details, $stderr], JSON_THROW_ON_ERROR), 'PRIVATE'), 'disclosure');
    check(!array_key_exists('debug', $body) && !array_key_exists('cause', $body), 'diagnostics');
    if ($incident !== null) {
        check($handler->report($error) === $incident && $sink->incidents === [$incident], 'duplicate');
        check($body['correlationId'] === $sink->incidents[0]->correlationId && $id !== '', 'correlation');
    } else {
        check($sink->incidents === [], 'expected client outcome');
    }
    printf("%s HTTP=%d RPC=%d CLI=1/%d reports=%d\n", $category->value, $status, $rpc, $exit, count($sink->incidents));
}
check(count($seen) === count(Category::cases()), 'missing category');

$rejected = new class ('PRIVATE') extends Exception implements \KaririCode\Contract\Resilience\CallNotPermittedException {
    public ?int $retryAfterSeconds = 12;
};
$unavailable = $handler->report($rejected);
$busy = $http->encode($unavailable->failure, $unavailable->correlationId);
check($busy->getStatusCode() === 503 && $busy->getHeaderLine('Retry-After') === '12', 'circuit delay');
check(Status::of($unavailable->failure)->code->value === 14, 'circuit status');

$invalid = Failure::invalid(new class implements ValidationResult {
    public bool $isValid = false;
    public array $errors {
        get => [new class implements ValidationError {
            public string $field = 'item.quantity';
            public string $code = 'positive';
            public string $message = 'Use a positive quantity.';
        }];
    }
});
$limited = Failure::rateLimited(new class implements RateLimitDecision {
    public bool $allowed = false;
    public int $limit = 10;
    public int $remaining = 0;
    public int $retryAfter = 7;
    public int $resetAfter = 7;
});
$validation = $http->encode($invalid);
$problem = json_decode((string) $validation->getBody(), true, flags: JSON_THROW_ON_ERROR);
check($invalid->cause === null && $validation->getStatusCode() === 422 && $problem['errors'][0]['pointer'] === '#/item/quantity', 'validation');
check(Status::of($invalid)->details[0]['type'] === 'FieldViolation', 'violation');
$quota = $http->encode($limited);
check($limited->cause === null && $quota->getStatusCode() === 429 && $quota->getHeaderLine('Retry-After') === '7', 'quota');
check(Status::of($limited)->details[0]['retryDelaySeconds'] === 7, 'delay');

$process = new FakeProcess();
$sink = new RecordingReporter(static fn() => throw new RuntimeException('offline'));
$handler = new ErrorHandler(reporter: $sink, correlate: static fn() => throw new LogicException(), process: $process);
$original = new RuntimeException('PRIVATE');
$incident = $handler->report($original);
check($incident->error === $original && $handler->report($original) === $incident, 'preserve original');
check(count($sink->incidents) === 1 && count($process->logged) === 2 && ctype_xdigit($incident->correlationId), 'fallback');
$broken = new BrokenClientText('PRIVATE', new LogicException('PRIVATE'));
$incident = $handler->report($broken);
check($incident->failure->category === Category::Internal && !str_contains($incident->failure->message, 'PRIVATE'), 'classification');

// Suspend during delivery, when a singleton's recursion guard is active.
function interleave(bool $shared): int
{
    $process = new FakeProcess();
    $sink = new RecordingReporter(static function (Incident $incident): void {
        if ($incident->correlationId === 'a') {
            Fiber::suspend();
        }
    });
    $contexts = new WeakMap();
    $make = static fn() => new ErrorHandler(reporter: $sink, correlate: static fn() => $contexts[Fiber::getCurrent()], process: $process);
    $a = $make();
    $b = $shared ? $a : $make();
    $first = new Fiber(static fn() => $a->report(new RuntimeException('A')));
    $second = new Fiber(static fn() => $b->report(new RuntimeException('B')));
    $contexts[$first] = 'a';
    $contexts[$second] = 'b';
    $first->start();
    $second->start();
    $first->resume();
    check($first->getReturn()->correlationId === 'a' && $second->getReturn()->correlationId === 'b', 'fiber context');
    check(count($sink->incidents) + count($process->logged) === 2, 'delivery count');

    return count($process->logged);
}

printf("shared fallback=%d scoped fallback=%d\n", $shared = interleave(true), $scoped = interleave(false));
check($shared === 0 && $scoped === 0, 'independent delivery');

// Keep the same Throwable alive across two operations to distinguish identity from correlation.
$sharedError = new RuntimeException('PRIVATE');
$reports = new RecordingReporter();
$operationA = new ErrorHandler(reporter: $reports, correlate: static fn() => 'A');
$operationB = new ErrorHandler(reporter: $reports, correlate: static fn() => 'B');
$one = $operationA->report($sharedError);
$two = $operationB->report($sharedError);
check($operationA->report($sharedError) === $one && $one->correlationId === 'A', 'local identity');
check($two->correlationId === 'B' && $reports->incidents === [$one, $two], 'operation identity');

$counter = new class implements Reporter {
    public int $count = 0;
    public function report(Incident $incident): void
    {
        ++$this->count;
    }
};
$worker = new ErrorHandler(reporter: $counter);
$refs = [];
for ($i = 0; $i < 1000; ++$i) {
    $error = new RuntimeException();
    $refs[] = WeakReference::create($error);
    $worker->report($error);
}
unset($error);
gc_collect_cycles();
$live = static fn() => count(array_filter($refs, static fn(WeakReference $ref) => $ref->get() !== null));
printf("live with handler=%d ", $live());
unset($worker);
gc_collect_cycles();
printf("after release=%d\n", $live());
check($counter->count === 1000 && $live() === 0, 'operation teardown');
echo "PASS projection, results, fallback and scoped delivery\n";
