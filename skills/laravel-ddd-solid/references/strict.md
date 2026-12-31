# Strict — protect the policy boundary

Apply each relevant DDD, Clean Code and SOLID principle. Keep Laravel at the edges even for a single caller. A [business rule on an Eloquent record](tradeoffs.md#active-record-and-business-rules) violates Strict even if it runs without SQL. Explain any [narrow Clean Code adaptation](tradeoffs.md#clean-code-adaptations) against the actual contract. A straightforward operation can still use a short use case.

## Decide where a change belongs

Start with the invariant and its owner. The root controls changes to its members. A use case obtains current facts, expresses the required transaction and asks the domain to decide. Its adapter may guard a write against stale state or check the same domain precondition. Never give it a second implementation of the rule. For a decision spanning several candidates with no natural owner, use a stateless domain service. Keep side effects out of predicates.

In this profile the application depends on the domain. The domain must be usable without importing the use case, its commands or its response types. Convert application input to domain terms and translate the decision back in the use case. Trace parameter types, return values, exceptions and helpers. A Laravel-free test alone cannot catch a domain class importing an application command.

For a simple authorized label correction, a typed command, a short use case and a scoped write contract may suffice. Keep the HTTP response and Laravel binding at the edge. Preserve the contract for conflicts and missing records. Add a domain type only if it expresses a real constraint. Check that changing the delivery format or storage driver leaves the use case unchanged.

**Challenge the boundary.** Inspect both arguments and results, including nested values. Translate builders, lazy collections and vendor errors at the adapter. Prefer detached facts. If a [repository exchanges a live root](tradeoffs.md#data-crossing-persistence-boundaries), explain why and test that storage cannot keep or change it after the operation.

## Walk a cancellation through the code

An authenticated buyer can cancel a packed order once. Dispatch and cancellation compete. Repeating an authorized cancellation reports the previous transition without releasing twice. A missing order and one owned by someone else are indistinguishable here. Confirm these rules with the host project before applying them.

The order owns one local hold and no separate stock counter. If Inventory maintains quantities, its release must also update the held count through that aggregate.

1. Delivery validates the requested ID, derives account and buyer from trusted context and maps them to [BuyerOrder](../examples/cancellation/Decision.php). In this example ownership is the entire authorization rule. Add a current permission check inside the operation if revocation can occur separately.
2. [CancelOrder](../examples/cancellation/Strict.php) owns the transaction requirement. Under lock, `OrderState::cancellation()` predicts the outcome without mutation. Only a new cancellation calls `cancelAndRelease(): void`. The use case returns an [application receipt](tradeoffs.md#commands-and-receipts) because the caller needs to distinguish cancelling now from finding an already cancelled order. The final state alone cannot tell them apart. After dispatch, refusal leaves both records unchanged.
3. [EloquentCancellations](../examples/cancellation/EloquentCancellations.php) translates the port into a Laravel transaction and [scoped persistence](../examples/cancellation/OrderRecord.php). Fail a missing hold or mismatched update so both writes roll back. Dispatch must participate in the same locking protocol. Map expected database failures at this boundary. A refusal is a different result.
4. Bind the interface to the adapter in a service provider. Map the outcome to the existing HTTP or job contract at delivery. The example groups related declarations for reading. Use the application's autoload layout in production.

A controller may depend on a request, a policy and a response builder. A direct controller update that bypasses the selected use case is still a placement violation. Check the use case for a Form Request parameter, an Eloquent return type, a global helper or a database exception crossing the boundary. Move the specific dependency outward.

## Prove the boundary

1. Run the core without Laravel. A spy can check that the same buyer, account and order reach the locked read and that a replay requests no second write.
2. Resolve `CancelOrder` through the application's registered provider. Dispatch a real request or job against isolated storage to catch an unregistered or wrong binding. Constructing the adapter manually skips this check.
3. Give each store the same starting data and run the same use case. Compare caller-visible outcomes, stored records and effects for success, denial, replay and a failed second write. Two actions using one adapter test two entry points. They cannot establish that a replacement adapter works.

## Review decisions

| Concern | Apply it here | Counterexample and check |
| --- | --- | --- |
| Context ownership | Let Orders decide cancellation and ask Inventory to release if it owns holds. This example assumes a single owner and database | A direct update to another context's tables bypasses its rules. Test the public release contract and compensation on failure |
| Aggregate | Keep one order's allowed transitions together. Use a typed identifier or value where invalid combinations matter | Rebuilding the customer's entire order history to decide one cancellation introduces unrelated contention. Measure rows loaded |
| Cohesion and extension | Keep the outcome stable across HTTP and worker callers. Extract a policy when verified rules vary by agreement | A subclass per status or a flag in the controller scatters the transition. Add a rule without changing the response mapper |
| Substitution and contracts | Test every adapter against the same observable outcomes. Keep unrelated writes out of a reader's [query contract](solid.md#i--interface-segregation) | A fake that releases twice on replay or reports success on missing storage cannot substitute for the real adapter |
| Integration | Use an explicit time or provider boundary only when the decision requires it. Record durable intents in the same commit | An external refund inside a database retry can run twice. Simulate a crash after provider acceptance |
| Privacy and load | Return a scoped summary, select only needed fields, authorize every retry | Returning a builder leaks both a dependency and the ability to broaden scope. Test tenant isolation and query budget |
| Migration | Keep the existing route and response mapper, introduce a use case for this transition, then replace one write path | Do not move unrelated controllers or duplicate events. Compare before and after results for old clients and workers |

For each escaped dependency cite the specific signature or call and the smallest boundary correction. Exercise [concurrency checks](operations.md#concurrent-commands) separately.
