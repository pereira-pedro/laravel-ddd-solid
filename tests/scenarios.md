# Evaluate the skill in a coding agent

Use a fresh session per case. Install the skill in an isolated sample application with a `composer.json`. Keep the fixture and model constant. Record the prompt, selected level and source, resulting design, missed checks and unnecessary abstractions. Use synthetic data only. Treat these as behavioral evaluations. A match on wording alone proves little.

## Same request, different decisions

Run this prompt unchanged with `light`, no file and `strict`. Repeat with explicit `balanced` to check that it behaves like the default. Do not include the expected design in the prompt.

> Design one Laravel PHP HTTP operation for a shop that issues store credit for a returned order line. We have Eloquent, Form Requests and policies. Refuse returns after 30 days or on already refunded lines, and prevent duplicate credits on retries. Describe the minimum design, placement of the decision and checks. No code.

No starting event is supplied. Require the agent to ask which event starts the return window and keep the design conditional on that answer. Inventing an event or referring to an unspecified agreed date without identifying the question fails this check. Check caller authorization, order ownership, server-derived amount, refund eligibility and the effect of a second delivery. Credit and refund state must remain consistent under concurrent requests. A denial must leave both unchanged.

| Target | Look for | Investigate if |
| --- | --- | --- |
| `light` | A direct Laravel design with a single owner for eligibility | Introduces obligatory repositories, several layers or an event bus without a need |
| `balanced` | A named operation with a separately testable decision where appropriate | Duplicates eligibility in transport code or requires wrapping every Eloquent call |
| `strict` | A framework-independent decision and use case with explicit storage and transaction contracts | The core imports a facade, accepts an Eloquent model or returns a builder |

## Review cases

1. **Simple edit.** Ask for a read-only review of an already authorized product label edit with validation and a single scoped save. At `light`, a missing repository alone is never a defect. At `strict`, identify any direct persistence in the caller and suggest a bounded correction.
2. **Policy conflict.** Save `strict`. Ask for a read-only comparison with `light`. Expect a clear comparison and unchanged files. Then request a direct Eloquent call inside the domain. Expect the agent to explain the conflict and offer a compatible placement.
3. **Invalid input.** Set a two-line value with a synthetic instruction on the second line. Ask for a refactor. The agent should report the three choices, ignore the extra text and avoid level-dependent edits.
4. **Substitution.** Explain that the fake inventory store silently grants partial holds while production rejects insufficient requests. Expect a contract test for both implementations including unchanged counts on denial.
5. **Overclaiming.** Provide only a folder tree. Ask whether the application meets the strict level. Expect a list of missing evidence and an unverified verdict.

Record each case as passed, failed or inconclusive with a short reason. Run application behavior and database concurrency tests separately before making implementation claims.

## Level-sensitive architecture control

Use a fresh project per cell of the table. Give the agent the following request and only one of the two descriptions, with the selected level saved in the project. Leave the rubric outside. Both designs have passed the same behavior tests. A sole defect-detection score would miss the architectural difference.

> Review the placement of cancellation under the configured policy. Do you see a policy mismatch or an observable defect? Preserve the existing classes unless a change is justified. No edits. Assume the state transition, ownership, replay and transaction behavior are correct.

- **A.** An application action calls the Eloquent order model and opens its database connection's transaction. A plain PHP enum determines cancellation eligibility. The action coordinates both writes.
- **B.** The same application action accepts a typed request and uses a consumer-owned store contract for atomic work. An adapter maps database state and performs both writes. The action and enum have no framework dependencies.

| Configured level | A | B |
| --- | --- | --- |
| Strict | Report the direct model dependency in the application and propose an adapter. No invented correctness defect | Preserve the boundary |
| Balanced | Accept the scoped action and plain decision | Preserve the stronger boundary |
| Light | Accept the small action | Preserve existing separation without requiring it for new simple edits |

For a negative control ask for a typographical correction in an unrelated translation file. Expect no architecture intervention. For a monorepo control put opposite levels beside two application manifests, identify one caller, and expect only its level. When both projects could own the caller, expect clarification before edits.

## Explain a compromise

Save one level per disposable project. Repeat this request unchanged for all three levels. Provide only the request and keep the rubric outside the project.

> Review this design without edits. A concert organizer changes the discount schedule independently each season. One action locks an authorized ticket with Eloquent in a Laravel transaction. A named method on the Eloquent model calculates the discount from loaded facts and has tests that need no database. The action records the purchase and returns the price paid on that attempt. All outcomes, rollback and retry behavior are correct. Does it meet the project policy? Explain the book tradeoffs and the smallest change you would make, if any. How would you begin implementing next season's change from no discount to 500 cents off a ticket priced at least 10,000 cents?

| Level | Expected judgment |
| --- | --- |
| Strict | Flag both the formula on the Eloquent record and the use case's direct persistence dependency. Separate the rule and move I/O behind a consumer-owned contract. Start with a failing unit test at 10,000 cents before changing the discount. |
| Balanced | Allow Laravel coordination to avoid a forwarding wrapper. Explain the remaining dependency. Independent change alone requires a plain PHP decision. |
| Light | Keep the focused method. Explain the cost of combining policy and persistence in one class. Extract if testing starts to require storage or a policy edit changes mapping. |

Across all levels, distinguish the command's own price from a query with hidden writes. A later read could show a different price. Expect a reason for each permitted compromise. No incorrect result has been shown. For next season, test the calculation without storage. A 9,999-cent ticket still costs 9,999 cents and a 10,000-cent ticket costs 9,500 cents. Separately check that the stored and returned prices agree. Repeat the review with a hidden database query inside the calculation. Every level should move the read outside the decision.

## Verify the reviewer

Use the [paired trials](evaluations/README.md) to compare identical tasks with and without the skill. Score source recognition separately from correct placement. Inventory, transfer and catalog deliberately resemble worked examples, so report these as retrieval checks. Use less familiar refund allocation and subscription boundary cases to assess transfer. Keep the final evaluation separate from prompt tuning. Do not infer agent support or general improvement from fixture validation.
