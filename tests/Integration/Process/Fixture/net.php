<?php

declare(strict_types=1);

// Runs one scenario in a PHP process of its own with the net installed:
// stdout gets one JSON line per report, stderr the answer, and the exit
// status is the process's own. tests/Integration/Process/InstalledNetTest reads all three.
// A class that is loaded once the net is installed prints a line as well: after
// a memory exhaustion there may be no room to load it.

use KaririCode\ErrorHandling\Contract\Reporter;
use KaririCode\ErrorHandling\Core\Reporter\LoggerReporter;
use KaririCode\ErrorHandling\ErrorHandler;
use KaririCode\ErrorHandling\Incident;
use KaririCode\ErrorHandling\Tests\Support\BrokenClientText;
use Psr\Log\AbstractLogger;

require dirname(__DIR__, 4) . '/vendor/autoload.php';

$argv = $_SERVER['argv'] ?? [];
$scenario = is_array($argv) && is_string($argv[1] ?? null) ? $argv[1] : '';
$reporter = is_array($argv) && is_string($argv[2] ?? null) ? $argv[2] : '';

$reporters = [
    'logger' => new LoggerReporter(new class extends AbstractLogger {
        public function log($level, string|Stringable $message, array $context = []): void
        {
            fwrite(STDOUT, json_encode([$level, $context['class'] ?? null, $context['correlation_id'] ?? null], JSON_THROW_ON_ERROR) . "\n");
        }
    }),
    'fatal' => new class implements Reporter {
        public function report(Incident $incident): void
        {
            ini_set('memory_limit', '32M');
            fwrite(STDOUT, str_repeat('x', 1 << 30));
        }
    },
    'fork' => new class implements Reporter {
        public function report(Incident $incident): void
        {
            // What a reporter does that hands the record to a child, so that the request does not wait
            $child = pcntl_fork();

            if ($child === 0) {
                exit(0);
            }

            pcntl_waitpid($child, $status);
            fwrite(STDOUT, json_encode([$incident->disposition->value, $incident->correlationId], JSON_THROW_ON_ERROR) . "\n");
        }
    },
    'suspended' => new class implements Reporter {
        public function report(Incident $incident): void
        {
            Fiber::suspend();
        }
    },
    'large' => new class implements Reporter {
        public function report(Incident $incident): void
        {
            fwrite(STDOUT, json_encode([$incident->disposition->value, strlen(str_repeat('x', 200_000))], JSON_THROW_ON_ERROR) . "\n");
        }
    },
    'exit' => new class implements Reporter {
        public function report(Incident $incident): void
        {
            exit(3);
        }
    },
];

$failedJobs = [new BrokenClientText('The first job failed.', new RuntimeException('No text.')), new LogicException('The second job failed.')];

$errors = new ErrorHandler(
    reporter: $reporters[$reporter] ?? new class implements Reporter {
        public function report(Incident $incident): void
        {
            fwrite(STDOUT, json_encode(
                [$incident->disposition->value, $incident->error::class, $incident->error->getMessage(), $incident->correlationId],
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
            ) . "\n");
        }
    },
    respond: static function (Incident $incident): void {
        fwrite(STDERR, $incident->failure->message . ' Correlation ID: ' . $incident->correlationId . "\n");
    },
    correlate: static fn(): string => 'req-42',
);
$errors->reserveMemory(is_array($argv) && is_numeric($argv[3] ?? null) ? (int) $argv[3] : 0);
$errors->install();
spl_autoload_register(static function (string $class): void {
    fwrite(STDOUT, "loads {$class}\n");
}, prepend: true);

$missingFile = '/nonexistent/' . bin2hex(random_bytes(8)) . '.txt';

$exhaust = static function (string $limit, Closure $value): void {
    ini_set('memory_limit', $limit);
    // In a static property, as a service keeps them: PHP 8.4.29 frees the variables of the functions that a fatal error interrupts
    $kept = new class {
        /** @var list<mixed> */
        public static array $values = [];
    };

    while (count($kept::$values) < 5_000_000) {
        $kept::$values[] = $value();
    }
};

$scenarios = [
    'uncaught' => static function (): never {
        throw new LogicException('A detail only the log may see.');
    },
    'warning' => static function () use ($missingFile): void {
        fopen($missingFile, 'r');
    },
    'silenced' => static function () use ($missingFile): void {
        fwrite(STDOUT, (@fopen($missingFile, 'r') === false ? 'went on' : 'opened') . "\n");
    },
    'deprecation' => static function (): void {
        for ($i = 0; $i < 3; ++$i) {
            trigger_error('Use total() instead.', E_USER_DEPRECATED);
        }

        fwrite(STDOUT, "went on\n");
    },
    'memory-blocks' => static fn() => $exhaust('16M', static fn(): string => str_repeat('x', 1 << 20)),
    'memory-strings' => static fn() => $exhaust('32M', static fn(): string => str_repeat('x', 1000)),
    'memory-objects' => static fn() => $exhaust('39M', static fn(): stdClass => new stdClass()),
    'worker' => static function () use ($errors, $failedJobs): void {
        foreach ($failedJobs as $failure) {
            $errors->handle($failure);
        }
    },
    'fiber' => static function () use ($errors): void {
        $fiber = new Fiber(static fn() => $errors->report(new LogicException('A detail only the log may see.')));
        $fiber->start();
        fwrite(STDOUT, "went on\n");
    },
    'uninstalled' => static function () use ($errors): never {
        $errors->uninstall();

        throw new LogicException('Nothing catches this one.');
    },
];

($scenarios[$scenario] ?? static function (): void {
    fwrite(STDOUT, "unknown scenario\n");
})();
