<?php

declare(strict_types=1);

namespace LaravelDddSolid\Package;

use RuntimeException;

const SKILL = 'laravel-ddd-solid';

const FILES = [
    'LICENSE',
    'agents/openai.yaml',
    'examples/StockBalance.php',
    'examples/cancellation/Decision.php',
    'examples/cancellation/EloquentCancellations.php',
    'examples/cancellation/LaravelAction.php',
    'examples/cancellation/OrderRecord.php',
    'examples/cancellation/Strict.php',
    'references/balanced.md',
    'references/craftsmanship.md',
    'references/domain-modeling.md',
    'references/laravel.md',
    'references/light.md',
    'references/operations.md',
    'references/solid.md',
    'references/strict.md',
    'references/tradeoffs.md',
    'scripts/level.php',
    'SKILL.md',
];

function sourceText(string $relative): string
{
    $path = dirname(__DIR__);
    foreach (explode('/', $relative) as $component) {
        $path .= DIRECTORY_SEPARATOR.$component;
        if (is_link($path)) {
            throw new RuntimeException('Refusing to read a symlink.');
        }
    }

    $text = is_file($path) ? @file_get_contents($path) : false;
    if ($text === false || trim($text) === '') {
        throw new RuntimeException('Missing, empty or unreadable source file: '.$relative);
    }

    return $text;
}

function newDestination(string $project, string $skillsDirectory): string
{
    if (! in_array($skillsDirectory, ['.agents/skills', '.claude/skills', '.cursor/skills', '.ai/skills'], true)) {
        throw new RuntimeException('Choose .agents/skills, .claude/skills, .cursor/skills or .ai/skills.');
    }

    $parent = $project;
    foreach (explode('/', $skillsDirectory) as $component) {
        $parent .= '/'.$component;
        if (is_link($parent) || (! is_dir($parent) && ! @mkdir($parent, 0700))) {
            throw new RuntimeException('Cannot create a safe skill directory.');
        }
    }

    $destination = $parent.'/'.SKILL;
    if (is_link($destination) || file_exists($destination)) {
        throw new RuntimeException('Skill destination already exists. Review the installed copy.');
    }

    return $destination;
}

function install(string $project, string $skillsDirectory): string
{
    $destination = newDestination($project, $skillsDirectory);
    $stage = $project.'/.laravel-ddd-solid-install-'.bin2hex(random_bytes(12));
    if (! @mkdir($stage, 0700)) {
        throw new RuntimeException('Cannot create a private staging directory.');
    }

    $created = [];
    $directories = [$stage];
    try {
        foreach (FILES as $relative) {
            $contents = sourceText('skills/'.SKILL.'/'.$relative);
            $path = $stage.'/'.$relative;
            $directory = dirname($path);
            if (! is_dir($directory)) {
                if (! @mkdir($directory, 0700)) {
                    throw new RuntimeException('Cannot create a package directory.');
                }
                $directories[] = $directory;
            }
            $created[] = $path;
            if (@file_put_contents($path, $contents) !== strlen($contents)) {
                throw new RuntimeException('Cannot stage the complete skill.');
            }
        }

        if (is_link($destination) || file_exists($destination) || ! @rename($stage, $destination)) {
            throw new RuntimeException('Cannot install into a new destination.');
        }
    } catch (\Throwable $failure) {
        foreach ($created as $path) {
            @unlink($path);
        }
        foreach (array_reverse($directories) as $directory) {
            @rmdir($directory);
        }
        throw $failure;
    }

    return $destination;
}
