# Model a business decision

## Discover the rule with the people who use it

Ask a warehouse lead and a checkout specialist to walk through the last order they could not fill. Sketch what each person knew, what they requested, who could say yes, and what changed. Ask where they disagreed. “We had five in stock” and “We could only sell two” can both be true.

Try a concrete variation. Five lamps are on hand at one warehouse. Three are held for another order. A shopper requests three. Should checkout offer two, split the shipment, or decline the request? For this example the team agrees to decline the entire request and leave both counts unchanged. Record the example in their words and use it as an acceptance test. Mark unresolved choices as questions for the team.

## Map the language and ownership

A **subdomain** is a part of the business. Decide where deeper modeling earns its cost. A retailer competing on guaranteed pickup may treat inventory allocation as core, warehouse labeling as supporting, and routine accounts receivable as generic. Revisit those choices when the business changes.

A **bounded context** is the scope in which a model and its vocabulary hold. Draw a small context map showing which team owns each decision, which callers depend on it and where its meaning changes. These contexts can share a Laravel application. When two teams use “closed” for different facts, such as items returned and fines settled, give each its own decision. Check that accepting a return leaves unpaid debt visible.

| Context | Meaning and relationship |
| --- | --- |
| Catalog | Describes a product. Its availability badge can lag behind Inventory. |
| Checkout | Requests a hold for an order line and waits for Inventory’s decision before promising pickup. |
| Inventory | Owns quantities by warehouse and SKU, the code identifying a stocked item. Only Inventory can grant or release a hold. |

Build a **ubiquitous language** by using the agreed terms in conversations, PHP methods and tests. Prefer `reserve()`, `release()` and `collect()` over a general `setStatus()`. Ask what “available” means whenever it crosses a boundary.

Translate foreign terms at the integration boundary. For example, a supplier reports five units including two in transit, before local holds. Confirm the item, location, units and timestamp match. Import three on hand. Inventory deducts its own holds once. If the feed already deducts them, subtracting again understates stock. Confirm the feed semantics before choosing a formula. This translation is an example of an anti-corruption layer.

## Integrate changes within one context

When people change one model in parallel, check both parts of continuous integration at every level (Evans, *Domain-Driven Design*, ch. 14).

1. **Agree on meaning.** Regularly walk through an example that exposes a disagreement. If two names describe one decision, agree on one term and owner. If one word hides facts that can vary independently, name and test them separately.
2. **Test the combined work.** Check that the team merges code, mappings and tests frequently. In a repeatable build, run the agreed example through each affected path as an automated acceptance test. Separate branch results leave the combined behavior unverified.

Set a short limit on how long changes stay apart. Integrate before others can build on incompatible assumptions. If the pace of dependent work is unknown, keep any proposed interval conditional.

**Check** what Inventory's HTTP action calls “available” and its import worker calls “free”. With five on hand and three held, both must refuse a request for three if both promise stock. If the worker counts physical stock, five is correct.

Neighboring contexts can integrate on their own schedules. [Test the translation](#test-the-boundary) where they interact.

## Test the boundary

Map today's dependencies before drawing a proposed design. For each arrow, record who can change the contract, how long the consumer can wait and one concrete failure.

- **Customer and supplier.** If Checkout can negotiate changes with Inventory, agree on refusal codes and run Checkout's contract tests in Inventory's build before adding partial fulfillment.
- **Open host service and published language.** Inventory can offer one protocol to several consumers. Document the meaning of the exchanged facts separately. For example, specify whether a reserved quantity includes collected units. Publish only necessary fields. A renamed Eloquent attribute must not silently rename a public field.
- **Conform or translate.** Adopt an upstream model unchanged only where its meaning fits. Translate when “shipped” means label printed upstream but physical departure locally. Test that a printed label alone cannot close a hold.
- **Shared kernel or separate ways.** For a jointly maintained unit definition, agree on changes together and run both teams' tests. Avoid linking entire product models for a reporting convenience. Independent solutions can be cheaper when workflows never interact.

A bounded context is a language and ownership boundary. A PHP namespace, deployment or table alone cannot establish one. In a modular monolith, first protect the owning operation from writes by another module. Split deployment only for a demonstrated operational or organizational need.

## Compare entities and values

Ask what must be tracked over time and what can be replaced interchangeably in this context. Apply Evans, *Domain-Driven Design*, ch. 5, at every level.

- **Entity.** Compare a stable business key or assigned ID within its uniqueness scope. Include the parent for a local ID. Preserve identity across reloads and state changes. Matching descriptions can merge distinct entities. PHP `===` on objects can miss a reload. Two missing IDs never establish a match between drafts. Keep [request replay](operations.md#concurrent-commands) separate.
- **Value object.** Compare all and only the attributes that determine interchangeability. Ignore incidental row IDs and timestamps. Replace the whole value. Share it only if nested state is immutable too. A `readonly` property can still hold a mutable date. Use immutable components or defensive copies.

**Check** two deposits of the same [exact amount](craftsmanship.md#calculate-money-exactly) and currency into one account. Keep both deposits even when a report groups them together. Reload one after posting and match it by ID. Its amount equals a separately constructed amount in the same currency. Changing only the currency breaks equality. Replacing a shared amount on one draft must leave the other unchanged.

## Choose what must change together

An **invariant** must hold after every successful change. Here, `held` equals the sum of all active holds for that stock position, `0 <= held <= onHand` and `available = onHand - held`. A reservation requires a positive whole quantity no greater than the available count.

An **aggregate** groups the state needed to enforce those rules. Here the root is one stock position per warehouse and SKU. A hold is an internal entity whose identity survives state changes. Its ID need only be unique within that position. Keep unrelated products, order details and historical reports outside it. A quantity can be an immutable value object when operations share unit and range checks.

**Check who can retain a reference.** Outside the aggregate, look up only roots as domain entities. Use a child through its root for one operation. Never retain the child elsewhere, even if it is immutable. A display can keep detached values from a scoped query. An adapter may read child rows to restore the root. For a later command, resolve the authorized root again and check current membership. Removing hold 7 from one position must leave hold 7 in another untouched.

At every level, name the operation that may change the aggregate. Have the root accept or refuse the transition and derive all related changes from the same accepted facts. A caller can coordinate storage, but must have no independent choice of quantities, identities or final states. Guard alternate writers, including imports and jobs. A transaction can commit two inconsistent writes successfully.

**Check the whole result.** For one booking of three seats, storing a counter increase of three and a booking quantity of one violates the invariant. Reload the showing and compare reserved seats with the sum of active booking quantities. Repeat after refusal and replay. Enforce the invariant on the write path. This test does not require reloading every child on every production command.

Agree on the lifecycle before implementing it.

- Reserving increases the held count and creates an active hold.
- Releasing an active hold reduces the held count. Collecting it reduces both counts by the same quantity.
- A released or collected hold is final. Retrying the same release cannot return the units twice.

Persist the hold and count changes in one transaction. When two requests compete for the last unit, lock the stock position before checking availability or use a conditional write that detects a competing change. Test that only one succeeds.

**Challenge the lifecycle.** Start with five on hand and two active holds for one and two units. Race release against collection of the two-unit hold in both orders. Check the surviving one-unit hold, the final state of the other hold and the counts after commit.

| Winner | On hand | Held | Available |
| --- | --- | --- | --- |
| Release | 5 | 1 | 4 |
| Collection | 3 | 1 | 2 |

The loser and a retry must leave those counts unchanged. Force the second write to fail and check that both holds are active and all original counts remain.

## Place the behavior

- Keep a rule on the object whose state it protects. If no single warehouse owns the choice of fulfillment location, a stateless domain service can compare eligible warehouses. First exclude unauthorized locations and those unable to fill the whole request. Apply the agreed ranking and tie-break only to the rest. Recheck capacity at the write. A stale selection needs an agreed retry or refusal.
- If eligibility criteria must be reused or combined, name the predicate in business terms. A specification such as `EligibleForPickup` can describe a shared rule. Keep one-off comparisons simple.
- Choose [a repository returning roots or a contract exchanging snapshots](tradeoffs.md#data-crossing-persistence-boundaries) for a protected storage boundary. A read-only catalog projection can retrieve a count directly without reconstructing the aggregate.

## Choose how to create a valid object

Use a constructor for a simple known type. Prefer a method on the object that owns the creation rules. For example, the stock position creates a hold and updates its count together.

With no natural owner, use a dedicated factory to hide complex assembly **or** a runtime choice of concrete type, even when each constructor is simple. Return the type the caller needs. A fixed implementation may need only a binding. Change the selection and check that callers stay unchanged. Every creation path must satisfy all invariants in one operation or fail without exposing a partial result.

## Restore existing state

Read the root and its children from a consistent view scoped to the same owner. Preserve identities. Check for duplicate child IDs before indexing them and validate the final counts against active holds. Refuse inconsistent data for investigation. Replaying a creation command could mint a new identity, double-count stock or publish an old event again.

Round-trip a saved position containing both active and completed holds. Expect unchanged IDs, counts and states, with no pending events or writes. Then change only the stored held total. Loading should report inconsistency even if both counts are individually in range.

## Delete or retire an aggregate

Confirm whether the business means cancellation, archival or actual deletion. At every level the root controls the lifecycle. For deletion, remove the root and its exclusively owned members together. Preserve separate aggregates and required history. With soft deletion, ensure ordinary reads and writes cannot reach retired members through another path.

For example, deleting a draft survey removes its private questions, while a shared question template survives. Check that no question remains reachable, a different owner's survey is untouched and a failed child removal rolls back the entire change. Verify denial causes no writes.

## Fit the design to Laravel

- **light** — A [local method](light.md#keep-one-owner-for-each-decision) can own the transition using already loaded facts. Use an explicit transaction for the coordinated writes.
- **balanced** (default) — Let a named action coordinate authorization and persistence. Use the [Balanced extraction rule](balanced.md#when-to-isolate-a-rule) to decide which behavior belongs in plain PHP.
- **strict** — Keep the domain and application independent of Laravel. Implement their storage and transaction contracts in Laravel adapters and bind them in a service provider.

## Integrate and refine

Return an opaque reservation reference or a specific refusal to Checkout. On each later command, Inventory uses the reference to locate and authorize the position, then checks the hold through that root. A domain event such as `StockReserved` records an accepted change. If Catalog needs a durable update, store a minimal integration message alongside the change, publish after commit and handle duplicate delivery. Catalog can update its badge later. Here Checkout promises immediate confirmation, so it waits for Inventory. If the business accepts a pending outcome, define how callers learn the final result and recover after delays.

Review the model with the team when a counterexample appears. If customers can collect two of three lamps today, a single final state loses information. For a contract allowing partial collection and release of the remainder, track `original = stillHeld + collected + released`. Start with three held, collect two, replay the same pickup and release the remaining one. Expect two collected, one released and zero still held. Confirm which identity distinguishes a retry from a new pickup before implementing this change.

For a transfer between two positions, agree whether both balances must move together. If the owner requires atomicity and controls both writes in one transaction, acquire both in a stable order and test that a destination refusal rolls back the debit. A shared database alone gives no authority over another context. Across autonomous systems define in-transit ownership, reconciliation and allowed compensation before promising immediate finality. See [operational safeguards](operations.md).

## Further reading

- Eric Evans, [DDD Reference](https://www.domainlanguage.com/ddd/reference/)
- Vaughn Vernon, [Implementing Domain-Driven Design](https://www.informit.com/store/implementing-domain-driven-design-0321834577)
