<?php

declare(strict_types=1);

namespace LaravelDddSolid;

const SETTING = '.laravel-ddd-solid';
const LEVELS = ['light', 'balanced', 'strict'];
const DEFAULT_LEVEL = 'balanced';

if (PHP_SAPI !== 'cli') {
    exit(1);
}

function fail(string $message): never
{
    fwrite(STDERR, $message.PHP_EOL);
    exit(1);
}

function showLevel(): void
{
    if (is_link(SETTING)) {
        fail('Refusing to follow a symbolic link. Use a regular settings file.');
    }

    if (! file_exists(SETTING)) {
        echo DEFAULT_LEVEL." (default)\n";

        return;
    }

    // Read one byte past the longest allowed value and its optional CRLF.
    $limit = max(array_map('strlen', LEVELS)) + 3;
    $contents = is_file(SETTING) ? @file_get_contents(SETTING, false, null, 0, $limit) : false;

    foreach (LEVELS as $level) {
        if (in_array($contents, [$level, $level."\n", $level."\r\n"], true)) {
            echo $level." (project)\n";

            return;
        }
    }

    fail('Expected a readable .laravel-ddd-solid with one line containing '.implode(', ', LEVELS).'.');
}

function initialize(string $level): void
{
    if (! in_array($level, LEVELS, true)) {
        fail('Choose one of '.implode(', ', LEVELS).'.');
    }

    $file = @fopen(SETTING, 'xb');
    if ($file === false) {
        fail('Cannot create .laravel-ddd-solid. Check permissions or edit the existing file directly.');
    }

    $contents = $level."\n";
    $written = fwrite($file, $contents);
    $closed = fclose($file);
    if ($written !== strlen($contents) || ! $closed) {
        fail('Incomplete write. Inspect .laravel-ddd-solid before use.');
    }

    echo $level." (project)\n";
}

$action = $argv[1] ?? 'show';
$usage = 'Usage: php level.php [show | init '.implode('|', LEVELS).']';
if ($action === '--help') {
    echo $usage.PHP_EOL;
    exit(0);
}

if (! is_file('composer.json')) {
    fail('Run this command from the target application directory containing composer.json.');
}

if ($action === 'show' && $argc <= 2) {
    showLevel();
} elseif ($action === 'init' && $argc === 3) {
    initialize($argv[2]);
} else {
    fail($usage);
}
