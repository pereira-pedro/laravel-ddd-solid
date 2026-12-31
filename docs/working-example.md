# Cancel an order at three architecture levels

A buyer cancels a packed order. The server commits the change, but the client loses the response and sends the request again. How many times should the warehouse release the hold?

**Once.** The first call cancels the order and releases its hold together. The retry checks access again and reports the previous cancellation. This walkthrough shows how the same promise shapes three Laravel designs.

## Try the decision in plain PHP

Run the examples from the root of this repository. The first command needs PHP CLI 8.2 or newer. It reads the [order state and outcome definitions](../skills/laravel-ddd-solid/examples/cancellation/Decision.php) without booting Laravel.

```sh
php <<'PHP'
<?php
use LaravelDddSolid\Cancellation\OrderState;

require 'skills/laravel-ddd-solid/examples/cancellation/Decision.php';

foreach (OrderState::cases() as $state) {
    echo $state->value, ' -> ', $state->cancellation()->name, PHP_EOL;
}
PHP
```

The enum answers what the current state permits. Calling it twice leaves the order untouched. The caller must still check access and persist any changes.

| What the caller finds | Internal outcome | Expected effect |
| --- | --- | --- |
| Owned, packed order with an active hold | `Cancelled` | Mark the order cancelled and release the hold |
| Owned, already cancelled order | `AlreadyCancelled` | Leave both rows unchanged |
| Owned, dispatched order | `Refused` | Leave the dispatch and hold intact |
| Missing order, different buyer or different account | `Missing` | Reveal nothing about ownership and write nothing |

The action returns a [receipt for this attempt](../skills/laravel-ddd-solid/references/tradeoffs.md#commands-and-receipts). Reading the final state alone cannot distinguish `Cancelled` from `AlreadyCancelled`. The latter records what this call found. It does not identify which request originally cancelled the order.

A missing or inactive hold on a packed order is a **storage inconsistency**. The order update must roll back. Returning a normal refusal after that update could commit a cancellation without releasing anything.

## Follow one request

1. The endpoint validates the requested order ID. It builds `BuyerOrder` using the account and buyer from authenticated context. The example treats ownership as sufficient. If the application has additional permissions, check them against current facts before the decision, including on retries.
2. The operation starts a transaction. [OrderRecord](../skills/laravel-ddd-solid/examples/cancellation/OrderRecord.php) scopes the lookup to the account, buyer and order, then reads the state under lock. Dispatch must coordinate on that same row.
3. If dispatch won while the buyer waited, the operation sees `dispatched` and refuses. A copy of the order loaded before the wait could still say `packed`.
4. On a new cancellation, the writer requires exactly one order matching the observed state and exactly one active hold for that order and account. A failed write escapes the transaction. Map technical failures at the boundary without exposing SQL or bindings.
5. After commit, the endpoint can map both success outcomes to the same public response if its contract allows it. An unconfirmed commit requires [reconciliation](../skills/laravel-ddd-solid/references/operations.md#concurrent-commands) before repeating effects.

This example has one local hold per order. Releasing it changes an active flag. If Inventory also tracks a held quantity, the [stock position](../skills/laravel-ddd-solid/references/domain-modeling.md#choose-what-must-change-together) must update that total consistently with its holds. If a separate service owns Inventory, define how it acknowledges a release and recovers from interrupted delivery.

## Choose where the work belongs

| Project setting | Where to start | What to look for in review |
| --- | --- | --- |
| [Strict](../skills/laravel-ddd-solid/references/strict.md) | [CancelOrder](../skills/laravel-ddd-solid/examples/cancellation/Strict.php) owns the use case and its storage contract. [EloquentCancellations](../skills/laravel-ddd-solid/examples/cancellation/EloquentCancellations.php) supplies transactions and persistence. | Can the core run without Laravel? Check that only the adapter handles database details. |
| [Balanced](../skills/laravel-ddd-solid/references/balanced.md) | [CancelOrderAction](../skills/laravel-ddd-solid/examples/cancellation/LaravelAction.php) coordinates Eloquent and delegates eligibility to the enum. | Can HTTP and queue callers share the action without repeating the rule? |
| [Light](../skills/laravel-ddd-solid/references/light.md) | The same small action keeps both writes together. | Does each abstraction solve a current problem? A repository that only forwards these queries adds little here. |

The [project setting](../README.md#set-the-project-policy) guides the coding agent. Changing it does not switch between these classes at runtime.

## Run the checks

The [plain PHP suite](../tests/run.php) uses a test double to check the scope passed to storage and the number of writes across a successful cancellation and its retry. It needs process creation and temporary file access.

```sh
php tests/run.php
```

For the [Eloquent suite](../tests/laravel/run.php), use PHP CLI 8.3+, Composer 2 and PDO SQLite. Composer installs dependencies only in the test project. The tests use in-memory databases and a temporary SQLite file for independent reads.

```sh
composer --working-dir=tests/laravel install --no-plugins --no-scripts --no-interaction
php tests/laravel/run.php
```

Look at the case that blocks the hold update. It forces a failure after the order write and compares both tables with their original contents. A separate case changes the owner after cancellation and checks that the original buyer can no longer see the result.

For actual contention, follow the [disposable PostgreSQL instructions](../tests/postgres/README.md). The [dispatch test](../tests/laravel/postgres.php) observes cancellation waiting for dispatch to commit. SQLite alone cannot demonstrate that lock ordering. Both implementations here use the same Eloquent persistence code, so a replacement adapter needs its own contract tests.

## Review a change in your application

With the skill installed, ask your agent to trace one path before editing.

> Review our cancellation endpoint and worker at the configured level. Where do they authorize the buyer, decide eligibility and release the hold? Show what happens when dispatch wins and when the client retries. Keep files unchanged.

Before moving code, capture the current HTTP response and stored effects for success, denial and replay. Extract one shared decision, then rerun the same cases. Check that model observers or queue listeners cannot repeat the release. Test a commit failure on the target database and verify the connection is safe to reuse. The repository fixtures leave your application's routes, authentication and service provider registration to your own integration tests.
