<?php

declare(strict_types=1);

use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\Connection;
use LaravelDddSolid\Cancellation\{BuyerOrder, CancelOrder, CancelOrderAction, EloquentCancellations, Outcome};

require __DIR__.'/bootstrap.php';
require __DIR__.'/../postgres/environment.php';

function cancellationDatabase(string $schema): Connection
{
    $port = fixturePort();
    $manager = new Manager;
    $manager->addConnection([
        'driver' => 'pgsql', 'host' => '127.0.0.1', 'port' => $port, 'database' => 'skill_test',
        'search_path' => $schema, 'isolation_level' => 'read committed',
        'server_options' => ['statement_timeout' => '8s'],
    ]);
    $manager->bootEloquent();

    return $manager->getConnection();
}

function workerReply($pipe): string
{
    $read = [$pipe];
    $write = $except = null;
    if (stream_select($read, $write, $except, 5) !== 1 || ($line = fgets($pipe)) === false) {
        throw new LogicException('Cancellation worker did not reply in time.');
    }

    return trim($line);
}

function dispatchFirst(Connection $db, string $schema, string $mode): void
{
    $db->statement("UPDATE orders SET state = 'packed'");
    $db->beginTransaction();
    $db->statement("UPDATE orders SET state = 'dispatched'");
    $worker = proc_open([PHP_BINARY, __FILE__, $schema, $mode], [1 => ['pipe', 'w']], $pipes);
    try {
        if (! is_resource($worker)) {
            throw new LogicException('Could not launch the cancellation worker.');
        }
        $pid = filter_var(workerReply($pipes[1]), FILTER_VALIDATE_INT);
        if (! $pid) {
            throw new LogicException('Missing cancellation backend PID.');
        }

        $deadline = hrtime(true) + 5_000_000_000;
        while (! $db->scalar('SELECT pg_backend_pid() = ANY(pg_blocking_pids(?))', [$pid])) {
            if (hrtime(true) >= $deadline || ! proc_get_status($worker)['running']) {
                throw new LogicException("$mode did not wait for dispatch.");
            }
            usleep(10_000);
        }
        $db->commit();
        if (workerReply($pipes[1]) !== Outcome::Refused->name || proc_close($worker) !== 0) {
            throw new LogicException("$mode did not refuse cancellation after dispatch.");
        }
        if ($db->table('orders')->value('state') !== 'dispatched' || $db->table('holds')->value('active') !== true) {
            throw new LogicException("$mode changed the dispatched order or released the hold.");
        }
    } finally {
        if (is_resource($worker)) {
            proc_terminate($worker);
            proc_close($worker);
        }
    }
}

try {
    if ($argc !== 1) {
        if ($argc !== 3 || ! preg_match('/^cancel_[a-f0-9]{24}$/D', $argv[1])) {
            throw new LogicException('Invalid cancellation worker arguments.');
        }
        $action = match ($argv[2]) {
            'strict' => new CancelOrder(new EloquentCancellations),
            'balanced/light' => new CancelOrderAction,
            default => throw new LogicException('Unknown cancellation mode.'),
        };
        $db = cancellationDatabase($argv[1]);
        fwrite(STDOUT, $db->scalar('SELECT pg_backend_pid()').PHP_EOL);
        fwrite(STDOUT, $action->execute(new BuyerOrder(1, 7, 1))->name.PHP_EOL);
        exit(0);
    }

    $schema = 'cancel_'.bin2hex(random_bytes(12));
    $db = cancellationDatabase($schema);
    $db->statement("CREATE SCHEMA $schema");
    try {
        $db->statement('CREATE TABLE orders (account_id integer, id integer, buyer_id integer, state text)');
        $db->statement('CREATE TABLE holds (account_id integer, order_id integer, active boolean)');
        $db->statement("INSERT INTO orders VALUES (1, 1, 7, 'packed')");
        $db->statement('INSERT INTO holds VALUES (1, 1, true)');
        dispatchFirst($db, $schema, 'strict');
        dispatchFirst($db, $schema, 'balanced/light');
    } finally {
        if ($db->transactionLevel() > 0) {
            $db->rollBack();
        }
        $db->statement("DROP SCHEMA $schema CASCADE");
    }
    echo "Passed PostgreSQL dispatch vs cancellation for strict and balanced/light.\n";
} catch (Throwable $failure) {
    fwrite(STDERR, ($failure instanceof LogicException ? $failure->getMessage() : 'Cancellation fixture failed ('.$failure::class.').').PHP_EOL);
    exit(1);
}
