# Light — keep local rules local

Start with the existing route, request, policy and Eloquent model. A named model method keeps a small transition next to its state. Report the [Active Record compromise](tradeoffs.md#active-record-and-business-rules) when the model owns the rule. Test the decision without database access.

## Keep one owner for each decision

Let a local method decide from verified arguments and already loaded facts. Check accessors and relationships for hidden queries. A predicate must be safe to repeat. A method that changes state should name the transition and derive all related changes together. For an aggregate, route every writer through [its root](domain-modeling.md#choose-what-must-change-together), including imports. A short action can load, authorize and persist the result.

A fee schedule can change even with a single caller. Keep the calculation independent of how dates are loaded. A focused method on the model can suffice if the calculation is isolated and testable. Extract a plain PHP decision when changing policy also means editing storage mechanics or when testing it requires a database. Keep provider calls outside the rule. Use a small consumer-owned role if a changing SDK would otherwise dictate business outcomes.

## A single edit and a multi-write transition

A product label edit with one authorized caller, a globally unique model key and no other effects may stay in a controller. Assume account-scoped binding, a policy authorizing this product, validated length and content, and stable permission, ownership and existence. Overwrites are allowed here. A submission matching the loaded label may be a no-op even if someone else changed it meanwhile.

```php
$product->label = $request->validated('label');
if (! $product->save()) {
    throw new RuntimeException('Label update refused.');
}

return response()->noContent();
```

Check the actual policy and binding. A route parameter alone proves no access. If a transfer, revocation or deletion can race this edit, re-read the scoped row under lock and reauthorize against protected facts, or include those constraints in an atomic update and verify the outcome. Preserve established responses for missing, forbidden and invalid requests. If stale edits must conflict, use a scoped version-checked write. If the submitted value must take effect even after a concurrent edit, decide from a fresh locked row and verify the result.

Cancellation is more involved. A buyer may cancel only a packed order. Dispatch competes and the hold must be released exactly once. Use the same [small action](../examples/cancellation/LaravelAction.php) and [locked model operations](../examples/cancellation/OrderRecord.php) as balanced here. In this example ownership is the access rule. The [state enum](../examples/cancellation/Decision.php) is useful because the transitions are already named. In an application with a single stock rule, a [model method](laravel.md#light) can be enough. Keep one owner for each decision.

Test the smallest safe change through its actual caller. For the label edit, compare the response and changed fields and ensure another account's product is untouched. For cancellation, force the hold update to fail after the order update. Both rows must retain their original values. Translate expected database failures only after leaving the transaction.

## Review decisions

| Concern | Smallest useful design | Counterexample and check |
| --- | --- | --- |
| Context and invariants | Give Inventory the only method that grants a hold, even in one Laravel app | A catalog controller writes a displayed, stale count. Reload under lock and race two buyers for one unit |
| Cohesion and extension | Keep the current threshold as data and name the transition | A new subclass per warehouse adds noise. Change the threshold and test both sides of the limit |
| Substitution and contracts | Prefer direct collaboration for a stable local operation. Require substitutes to preserve the caller's inputs, outcomes and effects | A fake that accepts partial quantities conceals a production refusal. Require the same unchanged counts on denial |
| Transaction and recovery | Use a short action around coordinated writes, with explicit [replay and delivery guarantees](operations.md) | Catching a failed hold release inside the transaction can leave the order cancelled. Simulate the missing hold |
| Authorization and performance | Scope both the lookup and any cached summary. Load only what the route renders | A cache keyed solely by warehouse can mix accounts. Warm it for one tenant and read it as another |
| Modernization | Characterize the current route and centralize the decision before another path can bypass it | A directory migration obscures a one-line policy repair. Compare the response, data and events before and after |
| Review | Tie criticism to a real outcome, duplication or maintenance cost | A single valid edit has no missing-interface defect. A second path bypassing the policy is actionable at any level |

## When to move a decision

A second caller repeating the eligibility check, diverging retry logic, an observer hiding external I/O or a rule that requires a full HTTP test to explain it are reasons to extract one decision or name one action. Start with the narrow fix. Recommend balanced as an owner decision when the pattern recurs across operations. Keep stronger existing boundaries and leave the configuration untouched.
