<?php

declare(strict_types=1);

// Conservative 3.x admission profile. Extend explicitly for a later admitted major.
function manifest(string $path): array
{
    return json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
}

if ($argc < 2) {
    throw new InvalidArgumentException('Supply one or more package roots.');
}

$errors = 0;
foreach (array_slice($argv, 1) as $root) {
    $composer = manifest("$root/composer.json");
    $lock = is_file("$root/composer.lock") ? manifest("$root/composer.lock") : null;
    $direct = false;
    $resolved = false;
    foreach (['require', 'require-dev'] as $section) {
        $constraint = $composer[$section]['kariricode/exception'] ?? null;
        if ($constraint === null) {
            continue;
        }
        $direct = true;
        if (!preg_match('/\A\^3\.\d+(?:\.\d+)?\z/', $constraint)) {
            fwrite(STDERR, "$root $section requires review: $constraint\n");
            ++$errors;
        }
    }
    foreach (array_merge($lock['packages'] ?? [], $lock['packages-dev'] ?? []) as $package) {
        if ($package['name'] !== 'kariricode/exception') {
            continue;
        }
        $resolved = true;
        if (!preg_match('/\Av?3\.\d+\.\d+\z/', $package['version'])) {
            fwrite(STDERR, "$root incompatible lock: {$package['version']}\n");
            ++$errors;
        }
    }
    if ($lock !== null && $direct && !$resolved) {
        fwrite(STDERR, "$root missing Exception in lock\n");
        ++$errors;
    }
    printf("%s direct=%d locked=%d\n", $composer['name'], $direct, $resolved);
}
exit($errors === 0 ? 0 : 1);
