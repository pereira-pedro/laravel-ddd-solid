<?php

declare(strict_types=1);

function fixturePort(): int
{
    if (PHP_SAPI !== 'cli' || (string) getenv('PGSERVICE') !== '') {
        throw new LogicException('Use a CLI without PGSERVICE for fixture isolation.');
    }

    $port = filter_var(getenv('PGPORT'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
    if ($port === false || getenv('PGHOST') !== '127.0.0.1' || getenv('PGDATABASE') !== 'skill_test') {
        throw new LogicException('Use a disposable local skill_test database with an explicit loopback host and port.');
    }

    putenv('PGHOSTADDR=127.0.0.1');
    putenv('PGCONNECT_TIMEOUT=3');

    return $port;
}
