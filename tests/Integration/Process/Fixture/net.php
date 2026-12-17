<?php

declare(strict_types=1);

// Runs one scenario in a PHP process of its own with the net installed:
// stdout gets one JSON line per report, stderr the answer, and the exit
// status is the process's own. tests/Integration/Process/InstalledNetTest reads all three.

use KaririCode\ErrorHandling\Contract\Reporter;
use KaririCode\ErrorHandling\ErrorHandler;
use KaririCode\ErrorHandling\Incident;

require dirname(__DIR__, 4) . '/vendor/autoload.php';

$argv = $_SERVER['argv'] ?? [];
$scenario = is_array($argv) && is_string($argv[1] ?? null) ? $argv[1] : '';

$errors = new ErrorHandler(
    reporter: new class implements Reporter {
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
$errors->install();

$missingFile = '/nonexistent/' . bin2hex(random_bytes(8)) . '.txt';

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
    'memory' => static function (): void {
        ini_set('memory_limit', '16M');
        $chunks = [];

        while (count($chunks) < 1024) {
            $chunks[] = str_repeat('x', 1 << 20);
        }
    },
    'uninstalled' => static function () use ($errors): never {
        $errors->uninstall();

        throw new LogicException('Nothing catches this one.');
    },
];

($scenarios[$scenario] ?? static function (): void {
    fwrite(STDOUT, "unknown scenario\n");
})();
