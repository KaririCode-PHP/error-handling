<?php

declare(strict_types=1);

// Bind versions to the source references already locked by the participating packages.
$base = getenv('KARIRI_SOURCES');
$versions = [];
foreach (['grpc', 'console', 'runtime'] as $package) {
    $lock = json_decode(file_get_contents("$base/$package/composer.lock"), true, flags: JSON_THROW_ON_ERROR);
    foreach ($lock['packages'] as $entry) {
        $versions[$entry['source']['reference']] = $entry['version'];
    }
}
$roots = array_fill_keys([
    'kariricode/error-handling', 'kariricode/grpc', 'kariricode/console',
    'kariricode/runtime', 'kariricode/dependency-injection', 'kariricode/idempotency',
], 'dev-candidate');
$paths = [dirname(__DIR__, 2) => 'dev-candidate'];
foreach (file(__DIR__ . '/sources.lock', FILE_IGNORE_NEW_LINES) as $line) {
    [$repo, $sha] = explode(' ', $line);
    $paths[$base . '/' . basename($repo)] = $versions[$sha] ?? null;
}
$repositories = [['packagist.org' => false]];
foreach ($paths as $path => $version) {
    $manifest = json_decode(file_get_contents("$path/composer.json"), true, flags: JSON_THROW_ON_ERROR);
    $name = $manifest['name'];
    $version ??= $roots[$name] ?? throw new LogicException("No locked version for $name");
    $repositories[] = ['type' => 'path', 'url' => $path, 'options' => ['symlink' => true, 'versions' => [$name => $version]]];
}
echo json_encode(['name' => 'proof/universal', 'require' => $roots, 'repositories' => $repositories], JSON_THROW_ON_ERROR);
