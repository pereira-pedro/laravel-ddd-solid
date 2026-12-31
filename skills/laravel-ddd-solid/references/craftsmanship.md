# Craftsmanship and safe modernization

Use concrete changes to assess maintainability. Apply these checks to the generated code and the proposal itself, including examples and tests.

## Read a function from the caller's perspective

- **One level of abstraction.** Describe the function in one sentence. In a use case, name the business steps. If calculating a fee is interrupted by parsing provider fields or constructing SQL, move the mechanics to the boundary. Extract a function when its name explains a distinct decision or hides detail. Avoid a chain of wrappers that just repeat the next call.
- **Command–query separation.** Call `canRenew()` twice with the same facts. Expect the same answer, unchanged state, no writes, fees or jobs. Keep hidden reads of time, session and storage out of calculations. A new immutable value can be the whole result.
- **Mutations.** Treat a preview as advisory. Under the same lock, recheck eligibility, calculate the new due date and let the loan apply the change with `renew(): void`. Keep the rule in one place. A stale yes must never authorize a write. Explain any [application receipt](tradeoffs.md#commands-and-receipts) separately.
- **Complexity.** Use guard clauses for independent refusals and name compound conditions in business terms. If branches answer different questions, separate their decisions. Preserve the order of authorization, validation and effects. Compare success, denial and boundary cases before and after the change.

## Choose parameters and return values

At every level, read the call before the declaration. See *Clean Code*, chs. 3 and 17 (Martin, F1–F3) and ch. 7 (Feathers).

- **Keep inputs few.** Prefer zero to two. Reconsider three and avoid longer lists. Check whether callers can swap arguments of the same type. Group only values that form a concept, such as a date range that enforces start before end. An untyped options array hides the roles. Treat variadic inputs handled identically as one list. Count alone proves no behavior defect.
- **Return the result.** Replace an output like `&$totals` with a returned value. For related figures, consider an immutable result such as `Quote`. Filling a caller's mutable object still uses an output argument without `&`. Calculate twice and check that inputs and prior results stay unchanged. A [command](tradeoffs.md#commands-and-receipts) can change its own receiver.
- **Give absence a meaning.** Avoid passing `null` by default. When an API explicitly expects it, translate the named operation at that boundary. The [nullable lookup allowance](tradeoffs.md#clean-code-adaptations) applies to returns only. Return an empty collection for a successful list query with no matches.

**Check a partial update.** Suppose omitting a delivery note keeps it, explicit `null` clears it and a string replaces it. Check `array_key_exists('note', $validated)` before applying defaults. Both `isset` and `??` conflate omission with null. Test each case against an existing note. At Strict, map the intent to typed input. Balanced and Light can call the appropriate operation directly where their placement rules allow.

## Decisions visible in a diff

| Symptom | Smallest useful change | Evidence |
| --- | --- | --- |
| `process($data, true)` could collect or cancel | Use the operation's business verb and separate incompatible inputs. Name time zones, currency and units | A reader can state what changes without following a flag through callers |
| One method validates HTTP, prices a refund and formats JSON | Keep parsing and rendering at the edge. Name the eligibility or allocation decision | A pricing change leaves the response mapper alone |
| A status setter can silently bypass a transition | Name the transition and control creation of valid state. A read projection can stay a data record | Dispatch followed by cancellation cannot release stock |
| Two callers carry the same 30-day rule | Agree on the clock, start event and boundary. Move that decision to one owner | HTTP and queued execution agree at the exact boundary using current facts |
| Equal-looking formulas have different owners | Keep policies separate when they change for independent reasons | A shipping discount change does not change tax |
| A catch-all returns success or null | Distinguish refusal, unavailable dependency and an unknown remote outcome. Map only expected failures at the boundary | A failed insert rolls back. A timeout does not become a confirmed payment |
| A comment narrates an opaque expression | Name the decision. Retain the reason for an unusual lock order or rounding rule | Changing a name requires no parallel update to a prose algorithm |
| A private helper depends on the container or current time | Supply the verified fact or an explicit dependency where behavior varies | Tests select the boundary instant without global state |
| A test mocks every internal call | Exercise one outcome at a public seam with controlled inputs and observable effects | A safe extraction leaves the test green. Removing a required write makes it fail |

Give each new type an actual responsibility. Delete unused paths introduced by the change. Preserve meaningful failure context without leaking sensitive input. Prefer a simple, cohesive operation over arbitrary line-count limits. For interface choices use [SOLID](solid.md).

## Calculate money exactly

At every level, confirm the currency, input scale and result scale separately. Never silently truncate extra digits. Parse decimal strings directly into integers at the agreed scale (often minor units). Guard against overflow when scaling, adding or multiplying. If the required range exceeds native integers, consider an [exact decimal type](tradeoffs.md#clean-code-adaptations). Avoid floats even in casts and intermediate arithmetic. Reject mixed currencies unless an explicit conversion rule applies.

Confirm **when** and **how** to round. At 5% rounded half up, two lines of 10 minor units yield 2 if rounded separately and 1 if rounded on the total. Ask which rule applies. For an inclusive cap of 30, accept 10 + 20 and reject 10 + 21 without writes. Test excess precision and currency mismatch.

## Check one behavior at a time

**At every level**, give an isolated decision a fast unit test through its public behavior. Run it often without HTTP, storage or network access. With five on hand and three held, expect `reserve(2)` to return a balance with zero available. Check refusal of three separately. Keep feature tests for wiring.

**Strict** applies Martin's three laws of test-driven development (*Clean Code*, ch. 9) to each decision change. Design the call from the client's perspective (Evans, *Domain-Driven Design*, ch. 10, “Intention-Revealing Interfaces”).

1. Before editing production code, write or reproduce a failing unit test.
2. Write only enough test code to expose the next failure. Run it and verify the reason. A missing method counts if it is the very operation being introduced. A broken test runner or autoloader proves nothing about the change.
3. Make only the change needed to pass that test. Confirm it passes, refactor and rerun. Repeat for the next behavior.

**Balanced and Light** may follow the [project's test sequence](tradeoffs.md#clean-code-adaptations). For a test added later, check that it fails for the intended reason on an isolated copy of the old behavior and passes on the change. Passing results alone leave test order unverified.

Review speed, independence, repeatability, automatic pass or fail and timing separately (*Clean Code*, ch. 9, F.I.R.S.T., and ch. 17, T5 and T9). Give each case its own state. Control time and data, run cases in any order and check exact boundaries. Related assertions belong together.

**Check the real adapter separately.** A double can show that a caller requested a write once. It cannot demonstrate rollback or database locking. If only the adapter can expose a defect, [Strict starts with a focused failing integration test](tradeoffs.md#clean-code-adaptations). For cancellation, force the hold update to fail after the order update. Check that both rows retain their original values and the caller receives a safe failure without a raw database cause. Exercise an unauthorized request separately.

For a behavior-preserving refactor, start with passing characterization tests. Respect read-only scope and mandatory project constraints. If execution is unavailable, report the blocker and expected result. Leave unobserved outcomes unverified.

Preserve the strength of the promise in the assertion. “Exactly once” requires one effect after success and still one after replay. A check for at most one also passes when nothing happened. Compare stored records by tenant, identity and owner so updating the wrong row cannot pass a count-only check.

## Legacy changes in small steps

1. Trace route, job, command, policy, implicit observers, serialization and committed effects. Record contractual outcomes, including denial. Mark unintended legacy behavior separately so characterization tests do not enshrine a defect.
2. Run the same caller contract before and after the extraction on equivalent fixtures. Compare status, body, relevant headers, records and effects. If the old route concealed inaccessible resources as missing, a new internal `Denied` outcome must still map to the same public response as `Missing`. Preserve the distinction internally where needed. Check stale and invalid requests separately.
3. Extract one decision behind the existing entry point. Move callers one at a time with the same contract tests. Keep one writer for each effect. A shadow comparison must not charge, enqueue or persist twice.
4. Expand schemas and message formats compatibly. Deploy tolerant readers. Before a resumable backfill, account for writes by old clients and workers. Synchronize changes, capture and replay them, or pause writes during a controlled cutover. Prevent stale batches from overwriting newer values. Test a write after its batch, reconcile values and counts, then switch. Monitor failures. Keep old formats usable until old workers drain and rollback is safe.
5. Recheck the actual diff for changed public contracts, duplicated decisions, dead abstractions and hidden I/O. Report remaining debt separately. Keep migrations or unrelated cleanup outside a read-only review.

## Review calibration

Grade consequence using reachability, likelihood and impact. Follow a project's severity vocabulary where provided. The selected level affects placement findings. It cannot by itself increase the impact of a defect. Separate a failing test double from a demonstrated production failure.

- **Critical** — A replay can expose another account's records or cause an irreversible duplicate payout. Identify the reachable path and missing guard first.
- **High** — A late write failure can leave a partial stock transfer. Name both rows, the swallowed failure, the transaction exit and the rollback test.
- **Medium** — The worker applies an older eligibility rule than the HTTP action. Give an input on which the answers diverge.
- **Low or advisory** — A misleading name or unused layer obstructs a concrete change. Avoid speculative findings.

Example finding — **High, new, MoveStock action**. A capacity refusal is caught inside the transaction after the debit. Returning normally commits the debit alone. Catch outside the transaction and force the destination refusal in a test. Both balances must remain unchanged.

A framework type in a strict application signature is a policy mismatch even when behavior passes. A controller using a Form Request is ordinary delivery code. At light, one scoped edit with validated data can be sufficient. Give a clean control the same scrutiny, and report no supported defect when warranted.
