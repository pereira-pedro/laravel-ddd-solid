# Reserve the last unit without losing a retry

Two requests arrive while one unit remains. If they are deliveries of the same authorized request, both callers should receive the same hold ID. If they represent two distinct purchases, only one may succeed. In either case, expect one active hold, one unit held and one intent to notify the next system.

## Why a stock lock alone can give the wrong answer

1. Checkout A begins a reservation. It claims the request key, takes the last unit and pauses before commit.
2. Checkout B retries the same request. A preliminary lookup cannot see A's uncommitted hold.
3. If B checks stock next, it waits for A, then sees zero available and refuses the request. The buyer now has a successful reservation and a refusal for the same operation.

The [PostgreSQL race test](../tests/postgres/run.php) includes this faulty order of operations as a negative control. A passing run must reproduce that incorrect refusal as well as demonstrate the corrected behavior.

## Put the request identity first

The [SQL fixture](../tests/postgres/reservation.sql) uses one stock position per account and one reservation operation. The server supplies the verified account and buyer. The integers stand for request identities already bound to that buyer. Verify the binding before calling the fixture. Allowing arbitrary account-wide keys would let a buyer distinguish a collision from an unused key. Inside one transaction, validate the inputs and authorize the requested line before attempting the claim. This excerpt from `reserve()` uses the hold itself as the claim.

```sql
INSERT INTO holds (account_id, request_id, buyer_id, line_id, units)
    VALUES (account, request, buyer, line, quantity)
    ON CONFLICT (account_id, request_id) DO NOTHING
    RETURNING * INTO hold;
```

**If another delivery owns the key**, load the committed hold in the next statement at `READ COMMITTED`. Verify that the buyer owns the original request and still has access to its line. Only then compare the line and quantity. Return the same ID for a match or a conflict for a changed payload. Someone without access to either line must get a denial without receiving the original result.

**If the claim is new**, apply the capacity check as part of the write.

```sql
UPDATE stock SET held = held + quantity
    WHERE account_id = account AND available >= quantity;
```

No updated row means the transaction must abort so the claim rolls back. Otherwise insert the notification intent in the same transaction. Return the ID after commit. A retry of the original request after collection still identifies that original hold. It cannot grant a new one.

## Place this rule in Laravel

| Level | Where to put the decision and the writes |
| --- | --- |
| [Strict](../skills/laravel-ddd-solid/references/strict.md) | The application owns the transaction requirement. The stock position enforces the rule. A Laravel adapter implements the claim, locking and storage contracts. |
| [Balanced](../skills/laravel-ddd-solid/references/balanced.md) | A named action coordinates Eloquent and the transaction. A plain PHP root keeps the hold and count consistent even with one caller. |
| [Light](../skills/laravel-ddd-solid/references/light.md) | A small action can coordinate the claim and writes. A model method can check capacity against locked state. |

Use one consistent approach across writers. The [Laravel examples](../skills/laravel-ddd-solid/references/laravel.md) show how to place a capacity check. The [stock balance](../skills/laravel-ddd-solid/examples/StockBalance.php) calculates quantities in isolation. It has no way to detect concurrent deliveries.

## Run and interpret the checks

From the repository root, `php tests/run.php` checks the arithmetic with PHP CLI 8.2+. To exercise real contention, follow the [disposable database prerequisites](../tests/postgres/README.md) and [install the test dependencies](../CONTRIBUTING.md#reproduce-the-checks), then run the following command.

```sh
sh tests/postgres/check.sh
```

The runner observes the waiting database connection before committing the first transaction. Inspect both the result and the stored effects.

| Second request | Expected result |
| --- | --- |
| Same buyer, key, line and quantity | Same hold ID, no second stock change |
| Same key, authorized but changed line or quantity | Conflict, original hold unchanged |
| Same key, access lost to either line | Denial, no original hold ID or mutation |
| Different key competing for the last unit | Insufficient stock, no losing claim |

The suite also [races release against collection](../tests/postgres/README.md#release-versus-collection). In a host application, add the actual warehouse and SKU scope, verify the isolation level and test every caller. The fixture records an intent. Test [delivery and recovery](../skills/laravel-ddd-solid/references/operations.md#queues-payments-and-compensation) separately.
