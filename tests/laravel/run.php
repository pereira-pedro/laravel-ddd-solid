<?php

declare(strict_types=1);

use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\Connection;
use Illuminate\Database\SQLiteConnection;
use LaravelDddSolid\Cancellation\BuyerOrder;
use LaravelDddSolid\Cancellation\CancellationFailed;
use LaravelDddSolid\Cancellation\CancellationStore;
use LaravelDddSolid\Cancellation\CancelOrder;
use LaravelDddSolid\Cancellation\CancelOrderAction;
use LaravelDddSolid\Cancellation\EloquentCancellations;
use LaravelDddSolid\Cancellation\IncompleteCancellation;
use LaravelDddSolid\Cancellation\OrderRecord;
use LaravelDddSolid\Cancellation\OrderState;
use LaravelDddSolid\Cancellation\Outcome;

require __DIR__.'/bootstrap.php';
require __DIR__.'/availability.php';

function verify(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

function database(string $path = ':memory:'): Connection
{
    $manager = new Manager;
    $manager->addConnection(['driver' => 'sqlite', 'database' => $path, 'foreign_key_constraints' => true]);
    $manager->bootEloquent();
    $db = $manager->getConnection();
    $db->statement('CREATE TABLE orders (account_id INTEGER, id INTEGER, buyer_id INTEGER,
        state TEXT NOT NULL, PRIMARY KEY (account_id, id))');
    $db->statement('CREATE TABLE holds (account_id INTEGER, order_id INTEGER, active INTEGER,
        PRIMARY KEY (account_id, order_id))');
    $db->statement("INSERT INTO orders VALUES (1,1,7,'packed'), (1,2,7,'dispatched'),
        (1,3,7,'packed'), (1,4,7,'TEST_MARKER'), (1,6,7,'packed'), (2,1,7,'packed'), (2,5,7,'packed')");
    $db->statement('INSERT INTO holds VALUES (1,1,1), (1,2,1), (1,4,1), (1,6,0), (2,1,1), (2,5,1)');

    return $db;
}

function storedStates(Connection $db): array
{
    $snapshot = ['orders' => [], 'holds' => []];
    foreach ($db->table('orders')->orderBy('account_id')->orderBy('id')->get() as $order) {
        $snapshot['orders'][$order->account_id][$order->id] = [
            'buyer_id' => $order->buyer_id,
            'state' => $order->state,
        ];
    }
    foreach ($db->table('holds')->orderBy('account_id')->orderBy('order_id')->get() as $hold) {
        $snapshot['holds'][$hold->account_id][$hold->order_id] = $hold->active;
    }

    return $snapshot;
}

function verifyDenials(CancelOrder|CancelOrderAction $action): void
{
    $db = database();
    $initial = storedStates($db);
    try {
        $action->execute(new BuyerOrder(1, 7, 0));
        throw new LogicException('Invalid order accepted.');
    } catch (InvalidArgumentException) {
        verify(storedStates($db) === $initial, 'Invalid order changed stored data.');
    }

    foreach ([
        'Missing order' => [new BuyerOrder(1, 7, 9), Outcome::Missing],
        'Other account' => [new BuyerOrder(1, 7, 5), Outcome::Missing],
        'Other buyer' => [new BuyerOrder(1, 8, 1), Outcome::Missing],
        'Already dispatched' => [new BuyerOrder(1, 7, 2), Outcome::Refused],
    ] as $case => [$order, $expected]) {
        $db = database();
        $initial = storedStates($db);
        verify($action->execute($order) === $expected, $case.' returned the wrong outcome.');
        verify(storedStates($db) === $initial, $case.' changed stored data.');
    }
}

function verifyWriterGuards(): void
{
    $db = database();
    $initial = storedStates($db);
    try {
        OrderRecord::persistCancellation(new BuyerOrder(1, 7, 3), OrderState::Packed);
        throw new LogicException('Writer accepted a non-transactional call.');
    } catch (IncompleteCancellation) {
        verify(storedStates($db) === $initial, 'Standalone write left a partial change.');
    }

    foreach ([
        'Dispatched order' => [new BuyerOrder(1, 7, 2), OrderState::Dispatched],
        'Stale packed state after dispatch' => [new BuyerOrder(1, 7, 2), OrderState::Packed],
        'Other buyer' => [new BuyerOrder(1, 8, 1), OrderState::Packed],
    ] as $case => [$order, $observed]) {
        $db = database();
        $initial = storedStates($db);
        try {
            $db->transaction(fn () => OrderRecord::persistCancellation($order, $observed));
            throw new LogicException($case.' was accepted by the writer.');
        } catch (IncompleteCancellation) {
            verify(storedStates($db) === $initial, $case.' changed stored data.');
        }
    }
}

function expectCancellationFailure(
    CancelOrder|CancelOrderAction $action,
    string $failure,
    int $orderId,
    string $case,
): void {
    try {
        $action->execute(new BuyerOrder(1, 7, $orderId));
        throw new LogicException($case.' did not abort cancellation.');
    } catch (IncompleteCancellation|CancellationFailed|PDOException $exception) {
        verify($exception instanceof $failure, $case.' raised the wrong exception.');
        verify(! str_contains($exception->getMessage(), 'TEST_MARKER'), $case.' exposed storage details.');
        verify($exception->getPrevious() === null, $case.' exposed the underlying storage exception.');
    }
}

function verifyStorageFailure(
    Connection $db,
    CancelOrder|CancelOrderAction $action,
    string $failure,
    int $orderId,
    string $case,
): void {
    $initial = storedStates($db);
    expectCancellationFailure($action, $failure, $orderId, $case);
    verify($db->transactionLevel() === 0, $case.' left an open Laravel transaction.');
    verify(! $db->getPdo()->inTransaction(), $case.' left an open PDO transaction.');
    verify(storedStates($db) === $initial, $case.' left a partial change.');
}

/** @param Closure(Connection, Connection): void $test */
function withObservedDatabase(Closure $test): void
{
    $path = tempnam(sys_get_temp_dir(), 'cancel-');
    if ($path === false) {
        throw new RuntimeException('Cannot create temporary SQLite database.');
    }

    try {
        $db = database($path);
        $observer = new SQLiteConnection(new PDO('sqlite:'.$path));
        $test($db, $observer);
    } finally {
        if (isset($db)) {
            $db->disconnect();
        }
        unset($observer);
        unlink($path);
    }
}

function verifyDurableRetry(Connection $db, Connection $observer, CancelOrder|CancelOrderAction $action): void
{
    $expected = storedStates($observer);
    $expected['orders'][1][1]['state'] = 'cancelled';
    $expected['holds'][1][1] = 0;
    $order = new BuyerOrder(1, 7, 1);
    verify($action->execute($order) === Outcome::Cancelled, 'Retry did not cancel the order.');
    verify(storedStates($observer) === $expected, 'Retry reported success without committing both writes.');
    verify($action->execute($order) === Outcome::AlreadyCancelled, 'Replay after retry.');
    verify($db->transactionLevel() === 0 && ! $db->getPdo()->inTransaction(), 'Retry left a transaction open.');
    verify(storedStates($observer) === $expected, 'Replay changed committed state.');
    verify($observer->table('journal')->count() === 1, 'Expected exactly one committed release.');
}

function verifyCommitFailure(CancelOrder|CancelOrderAction $action, string $failure): void
{
    withObservedDatabase(function (Connection $db, Connection $observer) use ($action, $failure): void {
        $writer = $db->getPdo();
        $initial = storedStates($observer);
        $db->statement('CREATE TABLE allowed_states (state TEXT PRIMARY KEY)');
        $db->statement('CREATE TABLE journal (state TEXT REFERENCES allowed_states(state)
            DEFERRABLE INITIALLY DEFERRED)');
        $db->statement('CREATE TRIGGER record_release AFTER UPDATE ON holds
            BEGIN INSERT INTO journal VALUES (\'released\'); END');

        verifyStorageFailure($db, $action, $failure, 1, 'Deferred constraint at commit');
        verify($db->getRawPdo() === $writer && ! $writer->inTransaction(), 'Writer was replaced or left open.');
        verify(storedStates($observer) === $initial, 'Failed commit changed durable state.');
        verify($observer->table('journal')->count() === 0, 'Failed commit recorded a release.');

        $db->table('allowed_states')->insert(['state' => 'released']);
        verifyDurableRetry($db, $observer, $action);
    });
}

function verifyNestedRollback(CancelOrder|CancelOrderAction $action, string $failure): void
{
    withObservedDatabase(function (Connection $db, Connection $observer) use ($action, $failure): void {
        $initial = storedStates($observer);
        $db->statement('CREATE TABLE journal (order_id INTEGER)');
        $db->statement('CREATE TRIGGER record_release AFTER UPDATE ON holds
            BEGIN INSERT INTO journal VALUES (NEW.order_id); END');

        // SQLite rolls back the caller, the savepoint and this trigger together.
        $db->beginTransaction();
        $db->statement("CREATE TRIGGER abort_transaction BEFORE UPDATE ON holds
            BEGIN SELECT RAISE(ROLLBACK, 'TEST_MARKER'); END");
        expectCancellationFailure($action, $failure, 1, 'Engine rollback during nested cancellation');
        verify($db->transactionLevel() === 0, 'Engine rollback left stale Laravel savepoints.');
        verify(storedStates($observer) === $initial, 'Nested rollback changed durable state.');
        verify($observer->table('journal')->count() === 0, 'Nested rollback recorded a release.');

        // Reuse Laravel's connection without resetting it on behalf of the action.
        verifyDurableRetry($db, $observer, $action);
    });
}

function verifyTransactionOwnership(CancelOrder|CancelOrderAction $action, string $failure): void
{
    $db = database();
    $pdo = $db->getPdo();
    $db->beginTransaction();
    $db->table('holds')->where('order_id', 1)->where('account_id', 1)->update(['active' => false]);
    $before = storedStates($db);
    expectCancellationFailure($action, $failure, 1, 'Missing hold in nested transaction');
    verify($db->transactionLevel() === 1 && $pdo->inTransaction(), 'Caller transaction closed.');
    verify(storedStates($db) === $before, 'Nested failure changed the outer transaction.');
    $db->rollBack();

    $pdo->beginTransaction();
    expectCancellationFailure($action, $failure, 1, 'Existing unmanaged transaction');
    verify($pdo->inTransaction(), 'Failed begin rolled back the existing PDO transaction.');
    $pdo->rollBack();
}

function verifyCancellationPreview(): void
{
    $db = database();
    $before = storedStates($db);
    $db->enableQueryLog();
    foreach (OrderState::cases() as $state) {
        $preview = $state->cancellation();
        verify($state->cancellation() === $preview, 'Repeated cancellation preview changed its answer.');
    }
    $db->disableQueryLog();
    verify($db->getQueryLog() === [], 'Cancellation preview performed SQL.');
    verify(storedStates($db) === $before, 'Cancellation preview changed an order or hold.');
}

function verifyCancellationReplay(CancelOrder|CancelOrderAction $action): void
{
    $db = database();
    $cancelled = storedStates($db);
    $key = new BuyerOrder(1, 7, 1);
    verify($action->execute($key) === Outcome::Cancelled, 'First cancellation');
    $cancelled['orders'][$key->account][$key->order]['state'] = 'cancelled';
    $cancelled['holds'][$key->account][$key->order] = 0;
    verify(storedStates($db) === $cancelled, 'Wrong order or hold changed.');
    verify($action->execute($key) === Outcome::AlreadyCancelled, 'Retry result');
    verify(storedStates($db) === $cancelled, 'Replay modified state.');

    $db->table('orders')->where('account_id', $key->account)->where('id', $key->order)->update(['buyer_id' => 9]);
    $cancelled['orders'][$key->account][$key->order]['buyer_id'] = 9;
    verify($action->execute($key) === Outcome::Missing, 'Revoked buyer saw the result.');
    verify(storedStates($db) === $cancelled, 'Revoked buyer changed stored data.');
}

function verifyCancellation(CancelOrder|CancelOrderAction $action, string $failure): void
{
    verifyDenials($action);
    verifyStorageFailure(database(), $action, $failure, 3, 'Missing hold');
    verifyStorageFailure(database(), $action, $failure, 4, 'Unknown stored state');
    verifyStorageFailure(database(), $action, $failure, 6, 'Inactive hold');

    $db = database();
    $db->statement("CREATE TRIGGER blocked_release BEFORE UPDATE ON holds
        BEGIN SELECT RAISE(ABORT, 'TEST_MARKER'); END");
    verifyStorageFailure($db, $action, $failure, 1, 'Blocked hold release');
    verifyCommitFailure($action, $failure);
    verifyNestedRollback($action, $failure);
    verifyTransactionOwnership($action, $failure);
    verifyCancellationReplay($action);
}

database();
$container = new Container;
$container->bind(CancellationStore::class, EloquentCancellations::class);
$container->make(CancellationStore::class)->atomic(static function (): Outcome {
    verify(func_num_args() === 0, 'Transaction exposed framework arguments to the core.');

    return Outcome::Missing;
});
verifyWriterGuards();
verifyCancellationPreview();
verifyCancellation($container->make(CancelOrder::class), CancellationFailed::class);
verifyCancellation(new CancelOrderAction, IncompleteCancellation::class);
echo "Passed cancellation contracts for strict and the shared balanced/light action on SQLite.\n";
verifyAvailability();
echo "Passed scoped availability and query budget checks on SQLite.\n";
