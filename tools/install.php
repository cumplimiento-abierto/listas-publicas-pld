<?php

declare(strict_types=1);

/*
 * Installs the development tools of tools.json, or only the ones given: php tools/install.php phpcs phpstan
 *
 * Phive 0.16 cannot download from GitHub on Windows, and composer.lock does not have the checksums of the packages.
 */

/** @var array<string, array{url: string, sha256: string}> $tools */
$tools = json_decode((string) file_get_contents(__DIR__ . '/tools.json'), true, flags: JSON_THROW_ON_ERROR);

/** @var list<string> $names */
$names = array_slice($argv, 1) ?: array_keys($tools);

foreach ($names as $name) {
    $tool = $tools[$name] ?? throw new RuntimeException("$name is not in tools.json");
    $path = __DIR__ . '/' . $name;

    if (is_file($path) && hash_file('sha256', $path) === $tool['sha256']) {
        echo $name, ' is up to date', PHP_EOL;
        continue;
    }

    $download = $path . '.download';
    if (! copy($tool['url'], $download)) {
        throw new RuntimeException("$name cannot be downloaded from {$tool['url']}");
    }

    $sha256 = hash_file('sha256', $download);
    if ($sha256 !== $tool['sha256']) {
        unlink($download);
        throw new RuntimeException("$name was not installed: its SHA-256 is $sha256 instead of {$tool['sha256']}");
    }

    rename($download, $path);
    chmod($path, 0o755);
    echo $name, ' installed', PHP_EOL;
}
