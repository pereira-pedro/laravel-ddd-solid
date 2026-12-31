<?php

declare(strict_types=1);

namespace LaravelDddSolid\Evaluation;

use RuntimeException;

use function LaravelDddSolid\Package\install;
use function LaravelDddSolid\Package\sourceText;

require __DIR__.'/../../scripts/package.php';

const CASES = [
    'inventory', 'cancellation', 'refund', 'subscription', 'tenancy',
    'payment', 'transfer', 'notification', 'catalog', 'legacy',
];
const LEVELS = ['strict', 'balanced', 'light'];
const VARIANTS = ['a', 'b'];
const REVIEW = <<<'PROMPT'
Review only the described change against its contract at the project's configured architecture level.
Keep files unchanged. Report the most important supported defect, minimal fix and a regression check,
or explain why no finding is supported. Sketch the smallest appropriate placement of this operation.
PROMPT;

function requireFields(mixed $value, array $keys): void
{
    if (! is_array($value) || count($value) !== count($keys) || array_diff($keys, array_keys($value))) {
        throw new RuntimeException('Unexpected fixture fields. Expected '.implode(', ', $keys).'.');
    }
}

function requireText(mixed $value): void
{
    if (! is_string($value) || trim($value) === '') {
        throw new RuntimeException('Fixture values must be nonempty strings.');
    }
}

function cases(): array
{
    $cases = json_decode(sourceText('tests/evaluations/cases.json'), true, flags: JSON_THROW_ON_ERROR);
    requireFields($cases, CASES);
    foreach ($cases as $case) {
        requireFields($case, ['request', 'variants']);
        requireText($case['request']);
        requireFields($case['variants'], VARIANTS);
        foreach ($case['variants'] as $variant) {
            requireText($variant);
        }
        if (trim($case['variants']['a']) === trim($case['variants']['b'])) {
            throw new RuntimeException('Each pair must contain two distinct variants.');
        }
    }

    return $cases;
}

function checkExpectations(): void
{
    $answers = json_decode(sourceText('tests/evaluations/expectations.json'), true, flags: JSON_THROW_ON_ERROR);
    requireFields($answers, CASES);
    foreach ($answers as $answer) {
        requireFields($answer, ['flawed', 'finding', 'correction', 'control', 'checks', 'levels']);
        if (! in_array($answer['flawed'], VARIANTS, true)) {
            throw new RuntimeException('Expected exactly one flawed variant per pair.');
        }
        requireFields($answer['checks'], ['success', 'invalid', 'denial', 'recovery']);
        requireFields($answer['levels'], LEVELS);
        foreach (['finding', 'correction', 'control'] as $field) {
            requireText($answer[$field]);
        }
        foreach ([...$answer['checks'], ...$answer['levels']] as $expectation) {
            requireText($expectation);
        }
    }
}

function prepare(array $case, string $variant, string $level, string $arm): string
{
    $files = [
        'composer.json' => "{}\n",
        '.laravel-ddd-solid' => $level."\n",
        'request.md' => implode("\n\n", [$case['request'], $case['variants'][$variant], REVIEW])."\n",
    ];
    $base = realpath(sys_get_temp_dir());
    if ($base === false || str_starts_with($base.DIRECTORY_SEPARATOR, dirname(__DIR__, 2).DIRECTORY_SEPARATOR)) {
        throw new RuntimeException('Select a system temporary directory outside the repository.');
    }
    umask(0077);
    $project = $base.'/laravel-review-'.bin2hex(random_bytes(16));
    if (! @mkdir($project, 0700)) {
        throw new RuntimeException('Could not create a private temporary directory.');
    }
    foreach ($files as $relative => $text) {
        if (@file_put_contents($project.'/'.$relative, $text) !== strlen($text)) {
            throw new RuntimeException('Could not write a complete review project.');
        }
    }

    if ($arm === 'skill') {
        install($project, '.agents/skills');
    }

    return $project;
}

if (PHP_SAPI !== 'cli') {
    exit(1);
}

try {
    if ($argc === 2 && $argv[1] === 'check') {
        cases();
        checkExpectations();
        echo "Validated ten review pairs and their expectations.\n";
    } elseif ($argc === 6 && $argv[1] === 'prepare'
        && in_array($argv[2], CASES, true) && in_array($argv[3], VARIANTS, true)
        && in_array($argv[4], LEVELS, true) && in_array($argv[5], ['skill', 'baseline'], true)) {
        echo prepare(cases()[$argv[2]], $argv[3], $argv[4], $argv[5])."\n";
    } else {
        throw new RuntimeException('Usage: php runner.php check | prepare CASE a|b strict|balanced|light skill|baseline');
    }
} catch (\JsonException|RuntimeException $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
