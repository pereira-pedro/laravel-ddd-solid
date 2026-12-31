# Applying SOLID to stock reservations

Start with an observable promise. An authorized buyer can reserve a positive quantity from one warehouse. If two buyers race for the last unit, exactly one succeeds. The losing request leaves no reservation and sends no confirmation.

Apply each principle to the business decision and its caller separately. Keep the same authorization, atomicity and failure behavior across levels. Use the selected playbook for placement.

## S — Single responsibility

Ask who changes each rule and why. If a new checkout response format requires editing stock arithmetic, separate those responsibilities. Let a Form Request validate the submitted fields, a controller format the result and `ReserveStock` coordinate the transaction. A method such as `$stock->reserve($quantity)` can enforce the quantity limit using current, locked state. Keep that decision available to console and queue callers too.

**Check** that requesting four units when three remain fails through both HTTP and a direct action call. Verify the balance stays at three. Changing the JSON representation should affect only the HTTP expectations.

## O — Open/closed

At every level, name the module that should stay stable and the kind of change it should absorb. Preserve the contract existing clients rely on (Meyer, *Object-Oriented Software Construction*, 2nd ed., §3.3). Protect likely variations selectively (Martin, *Agile Software Development*, ch. 9, especially figure 9-2 and pp. 104–109).

- **Different value, same rule.** Pass trusted data. A new threshold alone needs no subclass. Avoid speculative extension points.
- **New algorithm, established contract.** Add an implementation and register it in the existing [factory or binding](domain-modeling.md#choose-how-to-create-a-valid-object). Selection can change there. Keep branches for individual variants out of the common workflow. If the first real variation requires extracting a contract, check that the next one fits without further edits to callers.
- **Defect or changed requirement.** Fix a faulty implementation directly when you control it. If the promise itself changes, revise the responsible contract and plan [compatibility for affected callers](craftsmanship.md#legacy-changes-in-small-steps).

**Check the data.** Every grant path must supply the trusted buffer to [StockBalance](../examples/StockBalance.php). Its zero default suits an unprotected warehouse only. With five on hand, none held and two protected for walk-ins, HTTP, direct and worker requests must allow three and reject four. The buffer creates no hold. Refuse negative buffers. A buffer above availability prevents new reservations. Increasing it must still allow release or collection of existing holds.

**Check the extension.** Suppose trusted warehouse settings already select a buffer policy. Add one that protects a quarter of the units on hand, rounded down. Resolve both policies through the actual registration. With the same five units, the new policy allows four and refuses five. Recheck the fixed policy and verify refusals leave stock unchanged. Inspect the diff. The new policy, registration and tests can change while the contract, existing policies, callers, authorization, locking and capacity checks stay intact. Constructing the new class directly leaves selection unverified.

## L — Liskov substitution

A substitute must accept every input the contract permits and preserve its guarantees, including failure outcomes and state changes. A fake that silently reserves a partial quantity when the contract requires rejecting the whole request breaks the caller's assumptions. Include the warehouse in the lookup even when a test fixture has only one warehouse.

**Check** each implementation with the same inputs and fresh state. Compare what the caller observes, including refusal types, records and effects. If only one store is available, state which promises remain untested. Verify the final-unit race separately using independent connections to the actual database engine. A sequential fake cannot establish locking behavior.

## I — Interface segregation

List the operations each caller uses. Give callers a contract covering only their needs. Clients with the same needs can share a role. One adapter can implement several roles.

A catalog page needs only a batch availability read for a bounded set of products. Scope it to the verified account and authorized warehouse. At Strict, the application owns the reader contract. At Balanced and Light, a focused Eloquent query can suffice.

```php
interface AvailabilityReader
{
    /**
     * @param list<string> $skus
     * @return array<array-key, int> Visible counts keyed by SKU.
     */
    public function availableFor(array $skus): array;
}
```

**Change test.** Change the arguments to `reserve()`. The catalog and its test doubles must still work without edits. If a reader has to implement the new signature, separate the read contract from the write contract.

**Check** the visible counts with the same warehouse ID and SKU in two accounts. Define how missing entries appear without exposing restricted stock. If the response promises a JSON object keyed by SKU, verify that empty results and numeric keys such as `"0"` and `"1"` still produce an object. Render one and twenty items, verify the [query budget](operations.md#queries-and-capacity) and confirm no writes. Recheck authoritative availability during a purchase.

## D — Dependency inversion

Identify the policy that must survive a change of database, supplier or SDK. Pass verified facts into the decision. When the policy needs an external capability, express the smallest contract in the consumer's language and let an adapter translate provider types and failures. A single provider can justify this boundary. Stable values can stay concrete. A wrapper that returns a provider response or query builder still exposes the mechanism.

Check dependency direction at two boundaries. **Every level** keeps business decisions free of provider calls, query construction and transport details. **Strict** also protects the application use case, including storage and transactions. Bind the adapter at the edge. **Balanced and light** allow Laravel to coordinate persistence. Record that remaining dependency honestly when assessing the action. Avoid wrapping each Eloquent method in a matching interface.

**Change test.** Replace the parcel carrier's SDK or rename a database column. Integration code and mapping tests may change. The weight limit and eligibility tests should stay intact. If the supplier changes the meaning of a quote, confirm the new business promise before adapting it.

**Check** the decision with plain PHP values. Exercise the wired action against the database, force the reservation insert to fail and verify that the balance rolls back and no confirmation escapes.

## Further reading

Robert C. Martin, [Solid Relevance](https://blog.cleancoder.com/uncle-bob/2020/10/18/Solid-Relevance.html).
