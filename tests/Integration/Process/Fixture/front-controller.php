<?php

declare(strict_types=1);

// The front controller that tests/Integration/Process/HttpStatusTest serves with
// `php -S`: the path names what happens to the request. The net has no reporter,
// so its incidents go to the PHP error log.

use KaririCode\ErrorHandling\ErrorHandler;

require dirname(__DIR__, 4) . '/vendor/autoload.php';

$path = is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '';

(new ErrorHandler(
    respond: match ($path) {
        '/closure', '/printed', '/printed-and-sent', '/fatal' => static function (): void {
            if (!headers_sent()) {
                http_response_code(503);
            }

            echo 'Try again later.';
        },
        '/printed-and-ended' => static function (): void {
            ob_end_clean();   // what a closure had to do itself before
            echo 'Try again later.';
        },
        default => null,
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

if (str_starts_with($path, '/printed') || $path === '/fatal') {
    ob_start();
    echo '{"items":[';
    ob_start();
    echo 'a template';
}

if ($path === '/fatal') {
    eval('final class DeclaredTwice {} final class DeclaredTwice {}');
}

if ($path === '/sent' || $path === '/printed-and-sent') {
    echo 'half a page';

    while (ob_get_level() > 0) {
        ob_end_flush();
    }

    flush();
}

throw new LogicException('A detail only the log may see.');
