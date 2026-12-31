# Book principles and Laravel tradeoffs

The three levels describe how this project applies the books to Laravel. Use the selected level to judge a design. Preserve any stronger boundaries already in place.

| Level | Starting point | What needs justification |
| --- | --- | --- |
| [Strict](strict.md) | Apply every relevant DDD, Clean Code and SOLID rule by default. Keep the domain and use cases independent of Laravel. | Explain any exception you use. Laravel convenience alone cannot justify a framework dependency in the core. |
| [Balanced](balanced.md) | Isolate independently changing, consequential or shared rules in plain PHP. Use Laravel for coordination and persistence. | Identify which framework dependency remains and why it leaves the rule independent. |
| [Light](light.md) | Start with Laravel requests, policies, models and small actions. Make the business rule visible by name. | Show that a local decision has one owner, needs no hidden I/O and can be tested independently of storage. |

Every level preserves [shared language as the model changes](domain-modeling.md#integrate-changes-within-one-context), context ownership, [entity identity and value equality](domain-modeling.md#compare-entities-and-values), [aggregate boundaries and invariants](domain-modeling.md#choose-what-must-change-together), [exact monetary calculations](craftsmanship.md#calculate-money-exactly), authorization, truthful failures and [substitution guarantees](solid.md#l--liskov-substitution). Keep queries free of mutations. Never weaken a business promise, tenant boundary, rollback or retry guarantee to simplify placement.

## Where Laravel changes the design

### Active Record and business rules

Martin, *Clean Code*, ch. 6, “Active Record”, p. 101, separates business rules from records that expose data and handle persistence. Grade the **same decision** identically against the book at every level. Use this review scale even when placement violates project policy.

| Where the decision lives | Book adherence |
| --- | --- |
| A separate domain object decides from values supplied by the caller | **Meets**. Assess the caller's [dependency on Laravel](#dependency-inversion) separately. |
| A named Eloquent method decides from loaded facts without I/O | **Partial**. The calculation is isolated from queries but still belongs to the record. |
| The model mixes the rule with storage access, including a lazy lookup | **Does not meet**. Move loading outside the decision. |

Then judge **project policy**. Keeping the rule on a record avoids a second representation. Policy and persistence can now change the same class, weakening domain isolation (Evans, ch. 4) and single responsibility (Martin, *Agile Software Development*, ch. 8).

- **Strict** keeps every business rule in the domain. Access Eloquent through infrastructure adapters.
- **Balanced** permits a named method on loaded facts only while none of the [extraction conditions](balanced.md#when-to-isolate-a-rule) apply. A lender's independently changing fee schedule belongs in plain PHP even with one caller.
- **Light** can keep that calculation on the model using loaded dates. Extract it into plain PHP if testing requires storage, a policy change forces mapping changes or callers duplicate the rule.

**Check** the same fee twice after loading. An accessor that queries loan history during calculation fails every level. Load the history outside the decision. Then check whether changing the fee still requires editing the record class.

### Dependency inversion

Martin, *Agile Software Development*, ch. 11 and *Clean Architecture*, ch. 22. **Strict** requires consumer-owned contracts for application I/O. **Balanced and Light** allow an action to use Eloquent and Laravel transactions directly when a wrapper would simply repeat the same API.

The action remains coupled to Laravel. Test it with real persistence. Introduce a consumer-owned contract before a provider's types or failures dictate business policy.

### Data crossing persistence boundaries

Review **who depends on whom** and **what crosses in each direction** separately. Either a snapshot contract or a domain repository can keep dependencies pointing inward. The use case owns the transaction and asks the root to decide. Storage must never initiate a business transition.

- **Detached data.** Prefer this for new Strict contracts. The adapter maps rows to simple values defined by the core. The core restores the root and exports detached results. This meets Martin's [boundary data guidance](https://www.informit.com/articles/article.aspx?p=2832399), ch. 22. The extra mapping keeps storage from holding a live entity.
- **Domain repository.** Evans, ch. 6, describes repositories returning whole roots. Sharing complex restoration across callers can justify this exception. The adapter invokes domain restoration, hands the root to the use case and reads it back only to save. Never retain it, mutate it independently or attach lazy framework state. Passing an entity departs from Martin's simple-data rule. Report **partial** Clean Architecture adherence and explain the choice at every level.
- **Local Eloquent.** Balanced and Light may keep records in the action to avoid a forwarding layer. The action remains Laravel-dependent even when it passes detached facts to an isolated rule. Apply the [Active Record limits](#active-record-and-business-rules) if the model decides.

**Check** nested data. A `readonly` wrapper can still contain mutable models. Change the root after export and verify the snapshot stays unchanged. After commit, mutate the old root in a test. A fresh load must ignore the unsaved change.

### Separation of delivery and application responsibilities

Martin, *Clean Architecture*, ch. 22. **Strict** uses a use case even for a simple edit. **Balanced and Light** allow a [single scoped controller edit](light.md#a-single-edit-and-a-multi-write-transition) when authorization and validation leave no separate business decision. This avoids an action that would only forward a save.

The write is tied to HTTP. Move shared work into one operation when another caller needs it. Give new eligibility rules a decision owner and protect related writes together.

### Commands and receipts

For command–query separation, see Martin, *Clean Code*, ch. 3, pp. 45–46, Meyer, *Object-Oriented Software Construction*, §23.1, pp. 751–752 and 758–759, and Evans, *Domain-Driven Design*, ch. 10, “Side-Effect-Free Functions”. Apply these judgments at all three levels.

- **Meets.** A query leaves observable state unchanged. It can return a new immutable value. An entity command makes the change without returning domain data. Exclusive access can protect a query and a separate mutation together.
- **Does not meet.** A predicate that writes or an entity that changes itself and returns domain data violates the rule. Correct results alone cannot justify combining them. Separate the [calculation and mutation](craftsmanship.md#read-a-function-from-the-callers-perspective).
- **Partial.** An application command may return a minimal receipt when its caller needs the outcome of that exact attempt. Explain why a separate query is inadequate. Reading the latest state after unlocking can report someone else's change. A protected read or a result keyed to the operation may suffice instead.

The receipt is a project exception. Evans illustrates service confirmation in ch. 5. This does not grant the same exception to entity methods. Keep unrelated reads out of the receipt. Report success only after the outer commit and [reconcile an uncertain outcome](operations.md#concurrent-commands) before retrying.

## Clean Code adaptations

The following choices apply at every level unless the row specifies otherwise. At Strict, explain why the narrower book rule would be a poor fit for this particular operation.

| Rule | What changes and why | Safeguard |
| --- | --- | --- |
| Very small functions, ch. 3 | Favor one task at one abstraction level over a fixed line limit. Splitting a short transaction into forwarding methods can obscure which steps must succeed together. | Extract independent decisions and lower-level details. Keep authorization and failure paths visible. |
| Few inputs and no output arguments, ch. 3 | A fixed framework or public signature can require extra inputs or a by-reference output. Preserve compatibility at the boundary and keep the [internal operation explicit](craftsmanship.md#choose-parameters-and-return-values). | Report partial adherence for the imposed signature. Test the mapping and check that an old output cannot leak into a later result. Revisit when the contract can change. |
| Avoid returning null, ch. 7 | A typed nullable lookup may express one expected absence, such as no visible order. This avoids an exception for an ordinary miss. | Interpret it at the boundary. Keep storage failures distinct. This exception covers neither [null inputs](craftsmanship.md#choose-parameters-and-return-values) nor empty collections. |
| Test-first development, ch. 9 | **Strict** starts each decision change with the [smallest failing unit test](craftsmanship.md#check-one-behavior-at-a-time). **Balanced and Light** allow the project's sequence to accommodate Laravel feature tests and fixtures. | All levels keep fast decision tests. Testing afterward loses early design feedback and misses the book's test-first rule, even when the test catches the old defect. |
| Adapter-only behavior, chs. 8–9 | When only a real adapter can expose the failure, use a focused integration test. **Strict** still requires the failure first. | This slower check gives direct evidence of effects such as rollback. Record the departure from unit-first testing. Keep any independent policy in the fast suite. |
| Prefer polymorphism and enforce decisions structurally, ch. 17, G23 and G27 | One exhaustive enum decision can express a small fixed lifecycle more clearly than a subclass per state. | Exercise every state. If variants change independently or the branches spread to other callers, centralize the decision and reconsider polymorphism. |
| Currency, ch. 17, G26 and note 11 | Prefer integer units, optionally inside a money type. When native integers would overflow, an exact decimal type can preserve the required range. | This adds a dependency with its own precision and rounding defaults. Verify the largest intermediate value and the agreed rounding boundary. |

## How to report a compromise

Name the principle, the design choice, its benefit and the check that protects the caller. Distinguish an allowance under the selected level from full adherence to the book rule. If the limit is exceeded, report a policy mismatch and the smallest correction. Only claim a behavior defect when the evidence shows one.

> Balanced permits this action to use Eloquent so one transaction can coordinate the writes without a forwarding repository. Application dependency inversion is partial. Verify that changing the date mapping leaves the fee tests untouched and that a failed second write rolls back both changes.

## Reading guide

- Eric Evans, *Domain-Driven Design*, chs. 2, 4–6, 10 and 14. Use the chapter topics for language, isolation, services, aggregates, side effects and context boundaries.
- Robert C. Martin, *Agile Software Development, Principles, Patterns, and Practices*, first edition, chs. 8–12. See also the [five SOLID checks](solid.md).
- Robert C. Martin and contributors, *Clean Code*, first edition, chs. 3, 6, 7, 9 and 17.
- Robert C. Martin, *Clean Architecture*, first edition, [ch. 22 on the Dependency Rule](https://www.informit.com/articles/article.aspx?p=2832399).
- Bertrand Meyer, *Object-Oriented Software Construction*, second edition, §§3.3, 16.1 and 23.1 on extension, compatible contracts and command–query separation.
