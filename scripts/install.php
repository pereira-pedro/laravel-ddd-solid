<?php

declare(strict_types=1);

use function LaravelDddSolid\Package\install;

require __DIR__.'/package.php';

if (PHP_SAPI !== 'cli') {
    exit(1);
}

if ($argc !== 2 || ! is_file('composer.json')) {
    fwrite(STDERR, "Run php path/to/scripts/install.php SKILLS_DIRECTORY from the target application root.\n");
    exit(1);
}

try {
    echo install('.', $argv[1]).PHP_EOL;
} catch (RuntimeException $error) {
    fwrite(STDERR, $error->getMessage().PHP_EOL);
    exit(1);
}
