# Balanced — one operation, one decision

Use a named action for a nontrivial operation. Let it coordinate Eloquent and Laravel transactions when a wrapper would only forward calls. This [relaxes application dependency inversion](tradeoffs.md#dependency-inversion). Test the action with real persistence and the isolated decision without Laravel. A straightforward authorized edit with no separate business decision can stay in its controller.

## When to isolate a rule

Move a rule into a plain PHP value, policy or aggregate if **any one** of these applies.

- It changes independently of storage or delivery. A lender can revise the late fee schedule even if only one action calculates fees.
- It protects a consequential invariant. Identify the invalid state and the harm a bypass would cause, such as charging more than a remaining balance.
- Multiple callers need the same decision. Use one owner and check the same boundary cases through each caller.

If none applies, a simple local rule may stay in a named Eloquent method on loaded facts. Test it without database access and report the [Active Record compromise](tradeoffs.md#active-record-and-business-rules).

Pass verified facts into the decision. An existing method on a plain PHP type can be enough. Keep changes to related state under the [aggregate root](domain-modeling.md#choose-what-must-change-together). Let the action obtain facts, using a narrow consumer-owned contract when a provider's types or failure modes would otherwise shape policy. One provider can justify this boundary. Calling a gateway through an interface inside a calculation still performs I/O. Keep unrelated stable queries direct.

**Check** that the lender can change the grace period without editing a database mapping and that changing how loan dates are loaded leaves the decision tests intact. The action may still depend on Eloquent. Report that dependency separately from the independence of the policy.

## Cancellation shared by HTTP and a worker

The order owns one local hold. Releasing it changes its active flag. There is no separate stock counter here. In the [inventory aggregate](domain-modeling.md#choose-what-must-change-together), release must also change the held count in the same commit.

1. Validate each input format. Map verified account and buyer plus the requested order ID to [BuyerOrder](../examples/cancellation/Decision.php). In this example ownership is sufficient. When a role can be revoked independently, check that current permission too.
2. Both callers invoke [CancelOrderAction](../examples/cancellation/LaravelAction.php). It loads the owned order under lock, evaluates current state, and [persists cancellation and release](../examples/cancellation/OrderRecord.php) on one connection. Dispatch must use compatible locking. Neither caller should decide from its earlier snapshot.
3. Put the state transition in the plain PHP enum. The same packed, dispatched and already-cancelled cases can be tested without booting Laravel. The model translates the stored value and fails closed on unknown states. The action maps missing and inaccessible rows to the same result.
4. Keep HTTP status, retry policy and worker acknowledgment in the caller. Let a missing hold or failed update escape the transaction. Translate expected storage errors outside it. A failed write must never appear as an absent order or a successful cancellation.

Compare both callers from fresh, equivalent state. Then cancel by HTTP and retry through the worker. The public responses may differ by contract, but the hold must move from active to released exactly once across both deliveries. If the commit was unconfirmed, reconcile against current authorized state before repeating an effect.

A separate repository that simply forwards each query would add a second place to edit every lookup. If a partner inventory service replaces local holds, revisit the **business guarantee** first. A remote request cannot join this database transaction. Define ownership, pending and refused outcomes, reconciliation and an idempotent protocol, then design a caller-owned contract for that interaction.

## Review decisions

| Concern | Smallest useful design | Counterexample and check |
| --- | --- | --- |
| Context and language | Translate a supplier's quantity into the local definition at import | Stock still in transit must never increase immediately sellable inventory. Exercise both terms |
| Cohesion and extension | Keep the deadline and eligible states in one named policy. Pass a configured duration where only data varies | A controller and a worker each hard-code 30 days. Move the decision once and compare the boundary instant |
| Substitution and contracts | Give a payment provider a narrow authorization command and a defined unknown outcome | A fake that interprets timeouts as refusals hides recovery work. Run the same examples through both adapters |
| Consistency | Let the action coordinate claim, lock, writes and durable intent using [operational safeguards](operations.md) | An observer sending a message before commit leaks a failed change. Abort the last write and observe no delivery |
| Privacy and load | Use scoped Eloquent projections for catalog reads. Return data with no lazy dependencies | A serializer fetching offers per product violates a two-query budget. Render one and twenty items under two tenants |
| Legacy change | Capture old responses, move only the repeated rule to a value, then move duplicate orchestration into the action | A new action plus two old listeners can double-credit a return. Inspect observers and test the actual worker retry |
| Review | State the concrete cost of leakage or duplicated logic | A direct Eloquent query in the action alone is acceptable. A domain decision reading the session prevents a queue caller from applying it consistently |

Keep a direct, authorized edit small. Preserve an existing inward boundary when present. Escalate a design concern when decision code starts depending on multiple providers, retries diverge or adapters need an independently verified contract. Do not silently change the project's level.
