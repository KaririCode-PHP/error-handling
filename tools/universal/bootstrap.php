<?php

declare(strict_types=1);

// Isolated source experiment. No Composer overrides or application bootstrap.
$root = dirname(__DIR__, 2);
$sources = getenv('KARIRI_SOURCES') ?: dirname($root);
$paths = [
    'KaririCode\\ErrorHandling\\Tests\\' => "$root/tests",
    'KaririCode\\ErrorHandling\\' => "$root/src",
    'KaririCode\\Contract\\' => "$sources/contract/src",
    'KaririCode\\Exception\\' => "$sources/exception/src",
    'KaririCode\\Http\\' => "$sources/http/src",
    'KaririCode\\Console\\' => "$sources/console/src",
    'KaririCode\\Grpc\\' => "$sources/grpc/src",
    'Psr\\Http\\Message\\' => "$sources/http-message/src",
    'Psr\\Log\\' => "$sources/log/src",
];

spl_autoload_register(static function (string $class) use ($paths): void {
    foreach ($paths as $prefix => $path) {
        if (str_starts_with($class, $prefix)) {
            $file = $path . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }

            return;
        }
    }
});
