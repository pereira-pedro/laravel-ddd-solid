# A stock reservation at three levels

A warehouse has five lamps on hand and three already held. Checkout may request two. A request for three must fail without a partial hold. Use the same rule for HTTP, CLI and queue callers. The [stock balance example](../examples/StockBalance.php) implements only this arithmetic. The following PHP fragments illustrate design choices and depend on the target application's types and schema.

## Shared guarantees

- Validate the requested quantity and order line. Use a Form Request for HTTP or equivalent validation at other entry points. Derive account and actor from verified context. Authorize the order and warehouse together. A route binding or submitted warehouse ID alone proves no permission.
- Apply the [concurrent command protocol](operations.md#concurrent-commands) inside a transaction. Authorize and claim the scoped request identity **before** checking stock. Resolve a duplicate by reauthorizing and comparing the normalized payload. A preliminary lookup alone can miss an in-flight winner and turn a valid retry into an insufficient-stock refusal.
- For a new claim, lock stock by authorized account, warehouse and SKU or use a conditional update and check the affected count. Enforce uniqueness of that position. Use a consistent strategy across all writers.
- Apply the [aggregate rule](domain-modeling.md#choose-what-must-change-together) through one operation. Check restored counts and identities before changing them. Derive the new balance and the hold from the same authorized position and accepted quantity. Test that a successful commit preserves the active total as well as the requested quantity.
- Persist the accepted change, replay result and any required delivery intent atomically. Roll back the claim on refusal. For disposable work dispatch after commit. For required delivery use [recoverable publication](operations.md#queues-payments-and-compensation).

## Light

An Eloquent position can be the root. Load and validate its current state under lock. Use integer casts for counts and the trusted buffer. The root calculates one immutable `ReservationChange` from the locked facts. Its `holdFor` helper copies the scoped position ID, verified request identity and accepted units into a detached hold value without I/O.

```php
public function reservationFor(VerifiedReservation $request): ReservationChange
{
    $balance = new StockBalance($this->on_hand, $this->held);
    $updated = $balance->reserve($request->units, buffer: $this->protected_units);

    return new ReservationChange($updated, $this->holdFor($request));
}
```

The verified request binds the key, buyer and order line to the authorized position. Calling the calculation twice must leave the model unchanged. In the same locked transaction the action applies the returned held count and persists its paired hold exactly once. Never reuse a preview from outside the lock. Abort on either failure and discard any mutated model. For model saves require a globally unique key and check vetoes. A scoped read does not carry its account predicate into a later model save. For tenant-local IDs or required affected-row checks, scope the write explicitly. Test the actual route, persisted counts and refusal.

## Balanced

One `ReserveStock` action coordinates the transaction. The count and its holds form a consequential invariant, so the [Balanced extraction rule](balanced.md#when-to-isolate-a-rule) applies even with one caller. A plain PHP position owns the transition and uses `StockBalance` for arithmetic. After authorization and duplicate handling, inside `DB::transaction`, the action can load the scoped position directly.

```php
$position = Stock::query()
    ->where('account_id', $actor->accountId)
    ->where('warehouse_id', $orderLine->warehouseId)
    ->where('sku', $orderLine->sku);

$stock = $position->lockForUpdate()->firstOrFail();
$root = $this->restorePosition($stock);
$root->reserve($verifiedReservation);
$this->persistPosition($stock, $root);
```

The verified reservation carries the authorized position, buyer, order line, units and request identity. The action maps locked records to integer counts, current hold values and trusted policy inputs. The plain PHP root restores from those facts and owns the transition. The action persists the resulting count and new hold together on that connection, scoped to the same position. Require one matching position update and a successful hold write. A query update bypasses per-model events, so preserve required effects explicitly. Abort on failure. Exercise the action through each delivery path. Keep transport-specific error mapping in the caller.

## Strict

The application receives typed input containing verified actor context, order line, quantity and retry identity. It defines the port and its data. `AuthorizedPosition` identifies the permitted account, warehouse and SKU. The immutable `StockSnapshot` carries that identity, counts, detached hold values and the trusted buffer. The adapter owns Laravel's transaction and lock mechanics.

```php
interface StockPositions
{
    public function lock(AuthorizedPosition $position): StockSnapshot;

    public function save(StockSnapshot $state): void;
}
```

1. Inside an injected transaction runner, load current permissions and the order line. Resolve an authorized position and acquire the scoped request claim. Keep provisional claims out of restored active holds. Resolve a replay or conflict before evaluating availability.
2. The adapter maps locked rows to a snapshot. The use case passes its values to the domain to [restore the position](domain-modeling.md#restore-existing-state). Keep the application snapshot type out of the domain. Only `StockPosition::reserve` decides the new count and matching hold.
3. Build a fresh snapshot from that decision. The adapter saves both changes for the same locked position. Commit retry and delivery records with them. Return a scoped result only after commit. Map database and vendor failures to outcomes the application understands.
4. Bind `StockPositions::class` to `EloquentStockPositions::class` in a Laravel service provider. Keep models, builders, HTTP objects and framework exceptions out of the application and domain. A container binding alone cannot fix a contract that returns a model.

An existing [domain repository](tradeoffs.md#data-crossing-persistence-boundaries) may instead load and save a plain PHP `StockPosition` to centralize restoration. Keep the root inside one operation. Test the domain without Laravel and run the same storage contract against each adapter. Verify commit, rollback and competition for the final unit using independent connections on the actual database engine.

## Incremental adoption

When an existing controller mixes all three concerns, first capture an observable failure case. Extract the one shared decision, move orchestration only as far as the owner’s level requires and keep response formats stable. Check implicit model observers, lazy relationships and queued model rehydration for hidden queries or effects. Document the remaining debt separately.

For Laravel 13 see [database transactions](https://laravel.com/docs/13.x/database#database-transactions), [pessimistic locking](https://laravel.com/docs/13.x/queries#pessimistic-locking), [queue dispatch and transactions](https://laravel.com/docs/13.x/queues#jobs-and-database-transactions) and [container bindings](https://laravel.com/docs/13.x/container#binding-interfaces-to-implementations). For other versions verify the corresponding APIs against the project's installed dependencies.
