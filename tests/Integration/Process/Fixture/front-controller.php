<?php

declare(strict_types=1);

// The front controller that tests/Integration/Process/HttpStatusTest serves with
// `php -S`: the path names what happens to the request. The net has no reporter,
// so its incidents go to the PHP error log.

use KaririCode\ErrorHandling\ErrorHandler;

require dirname(__DIR__, 4) . '/vendor/autoload.php';

$path = is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '';

(new ErrorHandler(
    respond: $path !== '/closure' ? null : static function (): void {
        http_response_code(503);
        echo 'Try again later.';
    },
    correlate: static fn(): string => 'req-42',
))->install();

if ($path === '/served') {
    echo 'served';

    return;
}

if ($path === '/warning') {
    file_get_contents('/nonexistent/settings.json');
}

if ($path === '/not-found') {
    http_response_code(404);
}

if ($path === '/sent') {
    echo 'half a page';

    while (ob_get_level() > 0) {
        ob_end_flush();
    }

    flush();
}

throw new LogicException('A detail only the log may see.');
