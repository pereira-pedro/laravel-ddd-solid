<?php

declare(strict_types=1);

use PgSql\Connection;

require __DIR__.'/environment.php';

function connectToFixture(): Connection
{
    if (! extension_loaded('pgsql')) {
        throw new RuntimeException('The PostgreSQL fixture requires PHP CLI with the pgsql extension.');
    }

    $port = fixturePort();
    $connection = @pg_connect(
        "host=127.0.0.1 hostaddr=127.0.0.1 port=$port dbname=skill_test connect_timeout=3",
        PGSQL_CONNECT_FORCE_NEW,
    );
    if ($connection === false) {
        throw new RuntimeException('Cannot connect to the disposable test database.');
    }

    executeSql($connection, "SET statement_timeout = '8s'; SET default_transaction_isolation = 'read committed'");

    return $connection;
}

function executeSql(Connection $connection, string $sql): void
{
    if (! pg_query($connection, $sql)) {
        throw new RuntimeException('Fixture setup or cleanup failed.');
    }
}

function readResult(Connection $connection): string
{
    $result = pg_get_result($connection);
    if ($result === false || pg_get_result($connection) !== false) {
        throw new RuntimeException('Expected exactly one result.');
    }
    if (pg_result_status($result) === PGSQL_FATAL_ERROR) {
        return 'SQLSTATE '.pg_result_error_field($result, PGSQL_DIAG_SQLSTATE);
    }
    if (pg_num_rows($result) !== 1 || pg_num_fields($result) !== 1) {
        throw new RuntimeException('Expected a single value.');
    }

    return pg_fetch_result($result, 0, 0);
}

function queryValue(Connection $connection, string $sql, array $parameters = []): string
{
    if (! pg_send_query_params($connection, $sql, $parameters)) {
        throw new RuntimeException('Cannot run test query.');
    }

    return readResult($connection);
}

function expectValue(string $expected, string $actual, string $case): void
{
    if ($actual !== $expected) {
        throw new RuntimeException("$case expected $expected, got $actual.");
    }
}

function resetFixture(Connection $connection): void
{
    executeSql($connection, <<<'SQL'
        TRUNCATE outbox, holds, order_lines, stock RESTART IDENTITY;
        INSERT INTO stock (account_id, on_hand) VALUES (1, 1), (2, 1);
        INSERT INTO order_lines VALUES (1, 1, 10), (1, 2, 10), (1, 3, 11), (2, 1, 20);
        SQL);
}

function checkState(Connection $connection, int $account, int $onHand, int $held, int $holds): void
{
    $state = queryValue($connection, <<<'SQL'
        SELECT concat_ws('/', on_hand, held,
            coalesce(sum(holds.units) FILTER (WHERE holds.state = 'active'), 0),
            count(holds.id), count(outbox.hold_id))
        FROM stock LEFT JOIN holds USING (account_id) LEFT JOIN outbox ON outbox.hold_id = holds.id
        WHERE account_id = $1 GROUP BY on_hand, held
        SQL, [$account]);
    expectValue("$onHand/$held/$held/$holds/$holds", $state, "Account $account on hand/held/active units/holds/intents");
}

function storedHold(Connection $connection, int $account): string
{
    return queryValue($connection, "SELECT 'hold-' || id FROM holds WHERE account_id = $1 AND request_id = 7", [$account]);
}

function commitWhileBlocked(Connection $first, Connection $second, string $contender, string $case): string
{
    if (! pg_send_query($second, $contender)) {
        throw new RuntimeException("Cannot dispatch $case.");
    }

    // Observe actual contention before allowing the first transaction to commit.
    $deadline = hrtime(true) + 5_000_000_000;
    $blocked = 'SELECT pg_backend_pid() = ANY(pg_blocking_pids($1))';
    while (queryValue($first, $blocked, [pg_get_pid($second)]) !== 't') {
        if (hrtime(true) >= $deadline || ! pg_connection_busy($second)) {
            throw new RuntimeException("$case did not block on the first transaction.");
        }
        usleep(10_000);
    }
    executeSql($first, 'COMMIT');

    return readResult($second);
}

function race(Connection $first, Connection $second, string $contender, string $case, ?string $expectedRejection = null): void
{
    resetFixture($first);
    executeSql($first, 'BEGIN');
    $winner = queryValue($first, 'SELECT reserve(1, 10, 7, 1, 1)');
    expectValue(storedHold($first, 1), $winner, 'First delivery');
    expectValue($expectedRejection ?? $winner, commitWhileBlocked($first, $second, $contender, $case), $case);
    checkState($first, account: 1, onHand: 1, held: 1, holds: 1);
    checkState($first, account: 2, onHand: 1, held: 0, holds: 0);
}

function testContention(Connection $first, Connection $second): void
{
    race($first, $second, 'SELECT reserve(1, 10, 7, 1, 1)', 'Same request');
    race($first, $second, 'SELECT reserve(1, 10, 7, 1, 2)', 'Changed quantity', 'conflict');
    race($first, $second, 'SELECT reserve(1, 10, 7, 2, 1)', 'Changed line', 'conflict');
    race($first, $second, 'SELECT reserve(1, 11, 8, 3, 1)', 'Two buyers of the last unit', 'SQLSTATE P1001');

    // Negative control. A pre-lock lookup misses the uncommitted hold. After the
    // wait, the naive path refuses before ever attempting a duplicate insert.
    race($first, $second, <<<'SQL'
        SELECT CASE
            WHEN EXISTS (SELECT 1 FROM holds WHERE account_id = 1 AND request_id = 7) THEN 'replay'
            WHEN (SELECT available FROM stock WHERE account_id = 1 FOR UPDATE) = 0 THEN 'unavailable'
            ELSE 'new'
        END
        SQL, 'Unsafe check before lock', 'unavailable');
}

function testReleaseVersusCollection(Connection $first, Connection $second): void
{
    $release = "SELECT finish_hold(1, 10, 7, 'released')";
    $collect = "SELECT finish_hold(1, 10, 7, 'collected')";
    foreach ([
        'released' => [$release, $collect, 5],
        'collected' => [$collect, $release, 3],
    ] as $outcome => [$winner, $contender, $onHand]) {
        resetFixture($first);
        executeSql($first, 'UPDATE stock SET on_hand = 5 WHERE account_id = 1');
        $reserve = 'SELECT reserve(1, 10, 7, 1, 2)';
        $id = queryValue($first, $reserve);
        executeSql($first, 'SELECT reserve(1, 10, 8, 2, 1); SELECT reserve(2, 20, 7, 1, 1)');
        expectValue('denied', queryValue($first, "SELECT finish_hold(2, 10, 7, 'released')"), 'Cross-account release');
        checkState($first, account: 1, onHand: 5, held: 3, holds: 2);

        executeSql($first, "ALTER TABLE holds ADD CONSTRAINT fail_finish CHECK (state = 'active')");
        expectValue('SQLSTATE 23514', queryValue($first, $winner), 'Failed hold update');
        executeSql($first, 'ALTER TABLE holds DROP CONSTRAINT fail_finish');
        checkState($first, account: 1, onHand: 5, held: 3, holds: 2);
        $holdStates = <<<'SQL'
            SELECT string_agg(concat_ws(':', request_id, units, state), ',' ORDER BY request_id)
            FROM holds WHERE account_id = 1
            SQL;
        expectValue('7:2:active,8:1:active', queryValue($first, $holdStates), 'Hold rollback');

        executeSql($first, 'BEGIN');
        expectValue($outcome, queryValue($first, $winner), 'First terminal decision');
        expectValue('refused', commitWhileBlocked($first, $second, $contender, $outcome), 'Competing decision');
        checkState($first, account: 1, onHand: $onHand, held: 1, holds: 2);
        expectValue("7:2:$outcome,8:1:active", queryValue($first, $holdStates), 'Completed and surviving holds');
        expectValue('replay', queryValue($first, $winner), 'Repeated terminal decision');
        expectValue($id, queryValue($first, $reserve), 'Reservation replay after completion');
        executeSql($first, 'UPDATE order_lines SET buyer_id = 11 WHERE account_id = 1 AND line_id = 1');
        expectValue('denied', queryValue($first, $winner), 'Revoked buyer terminal replay');
        checkState($first, account: 1, onHand: $onHand, held: 1, holds: 2);
        checkState($first, account: 2, onHand: 1, held: 1, holds: 1);
    }
}

function testFailures(Connection $connection): void
{
    resetFixture($connection);
    $reserve = 'SELECT reserve(1, 10, 7, 1, 1)';
    expectValue('invalid', queryValue($connection, 'SELECT reserve(1, 10, 7, 1, 0)'), 'Invalid units');
    expectValue('denied', queryValue($connection, 'SELECT reserve(1, 20, 7, 1, 1)'), 'Foreign buyer');
    checkState($connection, account: 1, onHand: 1, held: 0, holds: 0);

    executeSql($connection, 'ALTER TABLE outbox ADD CONSTRAINT fail_insert CHECK (false)');
    expectValue('SQLSTATE 23514', queryValue($connection, $reserve), 'Failed outbox insert');
    checkState($connection, account: 1, onHand: 1, held: 0, holds: 0);
    executeSql($connection, 'ALTER TABLE outbox DROP CONSTRAINT fail_insert');

    $retry = queryValue($connection, $reserve);
    expectValue(storedHold($connection, 1), $retry, 'Retry after rollback');
    expectValue('denied', queryValue($connection, 'SELECT reserve(1, 10, 7, 3, 1)'), 'Replay targets a foreign line');
    checkState($connection, account: 1, onHand: 1, held: 1, holds: 1);
    $release = "SELECT finish_hold(1, 10, 7, 'released')";
    expectValue('invalid', queryValue($connection, "SELECT finish_hold(1, 10, 7, 'active')"), 'Invalid transition');

    executeSql($connection, 'UPDATE order_lines SET buyer_id = 11 WHERE account_id = 1 AND line_id = 1');
    expectValue('denied', queryValue($connection, $release), 'Revoked buyer release');
    expectValue('denied', queryValue($connection, "SELECT finish_hold(1, 11, 7, 'collected')"), 'New buyer collection');
    expectValue('denied', queryValue($connection, $reserve), 'Revoked buyer replay');
    expectValue('denied', queryValue($connection, 'SELECT reserve(1, 10, 7, 2, 1)'), 'Revoked buyer using another owned line');
    expectValue('denied', queryValue($connection, 'SELECT reserve(1, 11, 7, 1, 1)'), 'New buyer replay');
    $other = queryValue($connection, 'SELECT reserve(2, 20, 7, 1, 1)');
    expectValue(storedHold($connection, 2), $other, 'Other tenant, same key');
    checkState($connection, account: 1, onHand: 1, held: 1, holds: 1);
    checkState($connection, account: 2, onHand: 1, held: 1, holds: 1);
}

function testReservations(): void
{
    $first = connectToFixture();
    $second = connectToFixture();
    $schema = 'reservation_'.bin2hex(random_bytes(12));
    executeSql($first, "CREATE SCHEMA $schema");
    try {
        executeSql($first, "SET search_path = $schema");
        executeSql($second, "SET search_path = $schema");
        executeSql($first, file_get_contents(__DIR__.'/reservation.sql'));
        testContention($first, $second);
        testReleaseVersusCollection($first, $second);
        testFailures($first);
    } finally {
        if (pg_transaction_status($first) !== PGSQL_TRANSACTION_IDLE) {
            executeSql($first, 'ROLLBACK');
        }
        pg_close($second);
        executeSql($first, "DROP SCHEMA $schema CASCADE");
        pg_close($first);
    }
}

try {
    testReservations();
    echo "Passed PostgreSQL reservation and release/collection races, negative control, rollback and tenant isolation.\n";
} catch (RuntimeException|LogicException $error) {
    fwrite(STDERR, $error->getMessage().PHP_EOL);
    exit(1);
}
