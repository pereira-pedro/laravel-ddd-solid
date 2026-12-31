# PostgreSQL reservation contract

For both suites, install the [test dependencies](../../CONTRIBUTING.md#reproduce-the-checks) and run `sh tests/postgres/check.sh` from the repository root. This starts an isolated PostgreSQL 18.7 container with temporary storage, a random loopback port and an ephemeral password. It stops the container on exit. The [Eloquent test](../laravel/postgres.php) holds an uncommitted dispatch, observes cancellation waiting, commits dispatch and requires refusal with the hold still active in both implementations.

## Run only the reservation contract

Run this test from the repository root with PHP CLI 8.2+ and the native `pgsql` extension. Provide a disposable local PostgreSQL database named `skill_test` and a dedicated role with permission to connect and create schemas in that database. Set `PGUSER` and supply authentication through your local libpq setup. Replace the port below with the disposable server's port.

```sh
PGHOST=127.0.0.1 PGPORT=5432 PGDATABASE=skill_test php tests/postgres/run.php
```

Never use an application database. The runner requires an explicit loopback endpoint and database name. Run without `PGSERVICE` because a [service profile](https://www.postgresql.org/docs/18/libpq-pgservice.html) can override connection settings. The runner creates a random schema for each run, restricts both connections to it and drops that schema on exit.

The [SQL fixture](reservation.sql) models a single stock position per account. The server verifies the account and buyer and binds each request identity to that buyer before calling the fixture. The integer keys stand in for those verified identities. The fixture cannot hide collisions if untrusted callers can freely choose account-wide keys. Each committed hold doubles as the reservation retry record, including after release or collection. The outbox records one reservation intent per hold. The test only checks durable intent, leaving publication and consumer deduplication to application tests.

Two independent transactions run at `READ COMMITTED`. The first holds the last unit without committing. The second runs asynchronously. The runner checks `pg_blocking_pids` before releasing the first transaction and fails if it cannot observe contention within five seconds.

Identical deliveries must return the same hold ID. A changed line or quantity must conflict only when the buyer still has access to both the original and the submitted line. Test both directions. A caller who owns the original cannot target another buyer's line, and a caller who lost access to the original cannot retrieve its result by submitting an owned line. A distinct request must lose the last unit without retaining its claim. The negative control intentionally checks for an earlier hold before locking stock and reproduces the incorrect refusal on replay. The remaining cases cover invalid units, account isolation and rollback when the outbox insert fails.

## Release versus collection

Start with five units on hand and two active holds for two units and one unit. Race release and collection of the two-unit hold in both orders. The waiting writer must refuse the conflicting transition after the winner commits. Repeating the winner leaves the state unchanged. A revoked buyer cannot see the earlier result.

| First commit | On hand | Held | Available |
| --- | --- | --- | --- |
| Release | 5 | 1 | 4 |
| Collection | 3 | 1 | 2 |

The database constrains held units to the range from zero to on hand. The runner compares that counter with the sum of active hold quantities, including after a forced failure between updating stock and finishing the hold. It checks a second account with the same request key. This fixture assumes whole holds, one position per account and authorization by original buyer plus current line ownership.

This is a storage contract test. Verify the same behavior through each application's adapters, policies and callers on its own database engine and isolation level.
