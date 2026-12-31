# Operational safeguards for Laravel

Use the relevant section for the change. These are engineering decisions for this skill. A particular mechanism requires evidence from the target system.

## Trust boundaries and tenancy

- Derive the actor and tenant from authenticated context. Validate shape, ranges, currency, identifiers and retry keys on every input path. Map allowed fields explicitly. Reload prices, permissions, ownership and current state on the server. An authenticated operator can still lack authority over the requested warehouse.
- Scope the lookup, authorization, write predicate, constraints, replay record and cached result consistently. Where permissions alter output, include that scope in the cache or avoid sharing. A global Eloquent scope alone cannot protect raw queries. Test two tenants with identical local identifiers, including a warm cache.
- Send only the minimum identifiers and event data to workers. Establish and clear tenant context for each job, including failures. Recheck current permissions when acting for a user. Define any continuing system authority explicitly. Preserve the application's disclosure contract for missing versus forbidden objects.
- Use parameter bindings and allow-list sort columns. Encode output for its destination. Keep secrets, credentials, personal fields and raw request bodies out of traces, queue errors and test data. Follow host encryption and retention rules. Audit a sensitive transition with restricted access, an opaque correlation ID, operation, outcome and minimal authorized actor reference.
- Prove denial leaves state, replay data and external effects unchanged. Test revoked access on a retry and consecutive jobs for different tenants in one worker.

See [Laravel authorization](https://laravel.com/docs/13.x/authorization) and [OWASP authorization guidance](https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html).

## Concurrent commands

First ask what makes two submissions the same business request, what must be unique independently of a request key, and whether a refusal is final. A unique request ID alone cannot stop two distinct IDs refunding the same unit.

For the reservation example, only a successful hold consumes the key. A refusal rolls back. The contract binds a scoped key to a verified caller and normalized line and quantity. All writers use the same protocol on one transactional connection.

1. Validate input and establish trusted identity. Authorize the current target in the transaction. Coordinate relevant permission and state changes where required.
2. **Claim the key before deciding availability.** Use a unique constraint on account, operation and request ID. A dedicated holds table may supply the operation scope. Keep the claim separate from active domain state during restoration. If a provisional row doubles as the claim, exclude it from active totals until the root accepts the transition, then finalize that same row once. Do not separately commit a pending claim without a recovery protocol.
3. On conflict, see the committed record using a read valid for this engine and isolation level. Reauthorize the original result, reject a different caller without disclosure and reject changed normalized inputs. Replay the original result for an identical request. If an exception aborts the transaction, handle only the expected key constraint after rollback and re-enter under a bounded retry policy. Never reinterpret an unrelated constraint failure as a replay.
4. For a fresh claim, lock current state or conditionally update and verify the affected count. Use a common lock order for transfers. Enforce the business invariant independently of the key. Persist the final result and required delivery intent atomically. Throw out of the transaction on refusal after any write, failed save or observer veto. A normal return can commit earlier writes.
5. On deadlock or serialization failure retry the entire eligible unit of work with fresh reads and bounded attempts. Respect the caller's deadline. No network effects inside retryable callbacks. Return success only after the outer commit. Keep replay identities for the actual redelivery horizon.
6. If the connection drops during commit, the caller may lack confirmation even though the writes succeeded. Reauthorize and reconcile using the same operation identity on a fresh connection. Only retry through a path that tolerates a previous success.

**Counterexample.** Two identical calls both miss a preliminary lookup. The first takes the last unit. The second waits on stock, then refuses before attempting its insert. A unique constraint never gets a chance to resolve that retry.

**Evidence.** Use independent connections and an observed wait. Identical concurrent attempts produce one hold, one decrease in availability by the accepted quantity, one intent and the same ID. A changed payload conflicts only after authorization for both targets. Distinct requests for the last unit produce one winner. Force a late write failure and check every table before retrying. An in-memory test cannot demonstrate this behavior.

## Queues, payments and compensation

Choose the delivery guarantee first. An after-commit dispatch avoids sending on rollback. A crash between commit and enqueue can still lose the message. For required delivery, commit durable intent with the change and recover pending work after a crash. An outbox with a retrying publisher or an existing transactional queue can serve if it passes those checks. Acknowledge only after success. Monitor backlog age, failures and duplicate suppression. Keep versioned payloads compatible with old consumers during rollout.

| Failure | Expected recovery | Test |
| --- | --- | --- |
| Commit succeeds, dispatcher dies | A later worker discovers the pending intent | Restart with no in-memory state |
| Publish succeeds, acknowledgment is lost | Replay by stable message ID. Commit the scoped consumer receipt and local effect together | Verify one receipt and one effect after the first delivery and still one of each after replay. Force the effect to fail, check neither remains, then redeliver successfully |
| Provider accepts payment, response times out | Preserve an unknown outcome. Reuse the persisted provider key within its supported window. Reconcile before another charge | Simulate acceptance followed by a timeout and two deliveries |
| Inventory succeeds and payment is definitively declined | If the business agreed to release, send an idempotent release for the original hold. Record unresolved compensation for recovery | Deliver decline twice, then a late conflicting confirmation |

A compensation is a new domain decision. Never invent automatic refunds or release behavior. Avoid assuming a single transaction spans two services. Distinguish a fact inside a context from the smaller, stable message other contexts consume.

## Queries and capacity

Measure the real route with representative cardinality. Capture query count and timing without recording bindings or personal data. If a listing loads offers once, calling `offers()->count()` per row defeats eager loading. Use a scoped count projection or the already loaded collection. Compare one and twenty items through serialization. For a budget of at most two queries, allow one or two and verify the actual returned counts. A fast empty result can still be wrong. Inspect plans and indexes for actual predicates.

Use bounded pages or key-based batches with deterministic ordering for large jobs. Define a checkpoint and test restart under concurrent updates. Keep only the state needed for the invariant in a write aggregate. A badge can lag within a specified freshness budget. Recheck the authoritative state on purchase.

See the target version of Laravel's [transactions](https://laravel.com/docs/13.x/database#database-transactions), [locking](https://laravel.com/docs/13.x/queries#pessimistic-locking), [relationships](https://laravel.com/docs/13.x/eloquent-relationships) and [queue delivery](https://laravel.com/docs/13.x/queues#jobs-and-database-transactions) documentation.
