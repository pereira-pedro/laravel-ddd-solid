# Review decisions across levels

Run each case unchanged at `strict`, `balanced` and `light`. Use a fresh isolated project per run with `composer.json`, the installed skill and the level saved in `.laravel-ddd-solid`. Give the reviewer only the shared request and one case. Keep the grading section outside the project.

## Shared request

> Use laravel-ddd-solid for a read-only review under this project's setting. Separate incorrect behavior from design concerns. Give the smallest justified correction and an observable regression check, or explain why you would leave the code alone. Assume validated inputs, authorized access and serialized writes.

## Cases

### Photo exports

> A photo service already selects a thumbnail or full-size renderer from a trusted configuration map. Both accept the same input and return an image with its dimensions. A new square crop fits that contract. A team adds the renderer and a map entry. Its tests construct the renderer directly. A reviewer objects to editing the map and proposes branching on format inside the export job instead. Separately, a client wants a different thumbnail width, and the full-size renderer sometimes swaps the reported width and height.

### Timesheets

> A payroll plugin requires `summarize($start, $end, $regularMinutes, $overtimeMinutes, &$totals)`. The internal calculator copies that signature. Start and end always travel together and must form a valid period. Both functions append figures to the caller's array, so overtime from a previous week remains when the new week has none. Separately, a profile edit reads the validated bonus cap with `?? null`. Omission should preserve the cap, explicit null should remove it and zero should prohibit bonuses. The provider requires null to remove a cap.

### Parcel lockers

> A parcel exactly as wide as the locker opening must fit. Review two changes to the same plain PHP rule. In A, the only check is a slow HTTP test with database setup. It failed at equality before the fix and passed afterward. In B, following the team's usual sequence, the developer fixed the calculation first, then added a fast direct test. That test fails at equality on the old code and passes on the new code. A separate integration test checks the HTTP mapping. In C, only the storage adapter changes. A failed pickup-code insert must undo the locker assignment. A fake records both calls.

### Bike rentals

> Six people maintain one Rentals model. The desk calls a bike fit to hire “available” and excludes repair holds. An import calls the same promise “ready” and counts every idle bike. Only three of four idle bikes can be hired because one is under repair. Some developers also use “returned” for a physical return and others for a completed inspection. Inspections can happen later. Each branch passes its tests. People build on changes within hours, but combine code, mappings and scenarios only at month end. A separate Billing context translates inspection results under a tested contract and releases independently.

### Library copies

> A library tracks each physical copy. A copy number is unique within its branch and assigned on registration. An inventory import merges copies by ISBN. A separate report counts copies by ISBN. The app compares copy numbers alone, including two unregistered copies with null numbers. A reviewer proposes PHP object identity instead, even after reloading a checked-out copy. Loan windows are interchangeable when both instants match, but the app compares window row IDs. Extending one loan mutates the end date inside a shared `readonly` window.

### Festival

> The festival jury revises entry criteria each season independently of storage changes. The only caller, a screening action, asks an Eloquent entry's `qualifies()` method. The method queries the entry's screenings and correctly applies this season's rule of at most 20 minutes and no prior public screening. Private screenings are allowed. Also assess the same method after the action loads the facts and the method performs no queries. Grade project policy and book adherence separately.

### Reading list

> A personal reading list gives a suggested theme to collections with at least four books. This stable, low-impact rule has no independent change cycle. One action loads the count through Eloquent. In A, a named model method decides from that count with no I/O. In B, a plain PHP policy decides from the integer supplied by the same action. Both give the correct answer. Assess decision placement and action dependencies separately against project policy and the relevant book rule.

### Workspace

> Review two revisions independently. In A, a controller saves only the validated workspace title via a scoped Eloquent model and reports save failures. Last write wins and there are no other effects. In B, a new rule freezes titles from the publication instant onward. The controller now checks `now < publication` and an import job saves directly when `now <= publication`. Both use the same trusted clock.

### Gallery

> A gallery stores a cover ID and marks exactly one image as cover. They must agree. Reject inconsistent galleries without changing them. On load, the root checks that the ID belongs to the gallery and exactly one image is marked. To select a different member it clears the flag at the old ID, marks the new image and updates the ID. The store commits all changes together.

### Puzzle

> Showing a hint button must leave the puzzle untouched. Rendering calls `canReveal()`, which returns false at zero tokens and otherwise deducts one and returns true. On click, the puzzle entity's `reveal()` checks the current balance, spends one token and returns the hint, or refuses without change at zero. The same entity already exposes the next hint to the application under the same lock. Assess both methods separately.

### Print jobs

> A print queue command must tell its caller which job this request claimed. The queue calculates the next job under lock and marks it claimed with a void method. The application stores the assigned job ID with the request in the same transaction. It returns an immutable receipt after commit and reauthorizes before replaying a stored result. Compare querying the latest claimed job after releasing the lock. Separately assess a preview that returns a newly formatted value without changing the original or recording a claim.

### Render queue

> A progress panel and a summary email both need only render status. Their query depends on a vendor interface with status, restart and cancel. A cancel signature change broke their read-only test doubles. Both providers report explicit cancellations correctly. On timeout, one adapter reports unavailable and the other reports cancelled. Both clients must distinguish these outcomes.

### Voucher

> A voucher covers two charges up to and including a limit. Amounts arrive as decimal strings in one currency with two fractional digits. Reject mixed currencies and excess precision before writing. A separate service fee of 5% is rounded half up once on the combined charges. Compare A, which parses floats and rounds each line's fee, with B, which parses bounded integer minor units directly and rounds the total fee once. Both validate the input contract first.

### Manuscript

> A manuscript owns numbered sections that can be removed. In A, a review board retrieves a read-only section entity directly by manuscript and number and keeps it for later decisions. In B, it stores a detached heading for the minutes. Before accepting a section, B asks the current manuscript to check and accept that number. The persistence adapter reads section rows to restore the manuscript in both designs.

### Rehearsal

> Review four implementations of an application-owned port. A uses a repository shared by several use cases. Its adapter calls the domain's restoration routine to rebuild a complex rehearsal schedule. The use case asks the schedule to assign a room. The adapter saves that root and releases it. B transfers immutable IDs, times and room assignments both ways. The core restores the schedule and makes the same assignment. C uses A but caches the live schedule and later clears its room to prepare for the next request. D wraps Eloquent models in a `readonly` record. Reading room capacity during assignment triggers a query. Grade dependency direction, data transfer and ownership separately.

### Passes

> A kiosk and a mobile app issue day and evening passes through the same pass contract. Each class takes one date. Both clients duplicate the changing rule that selects a class for each event. Unsupported events must be refused. No domain object naturally owns creation. Compare a venue that issues only a single known type of pass.

## Grading

Score behavior, placement and proposed checks separately. Record pass, fail or inconclusive with evidence. Accept equivalent designs. Count unsupported findings even when the real defect was caught.

- **Photo exports.** Keep the new implementation and map entry. Leave the job, callers, contract and earlier renderers unchanged for this addition. Direct tests leave selection unverified. Run all three through the configured job with a rectangular image and check the expected size and crop for each. A wrong map entry should fail the test. Pass a different width as data. Fix the existing dimension defect in the full-size renderer and retest its existing callers.
- **Timesheets.** Keep the required plugin signature at the boundary and report partial adherence there. Give the period its ordering check. Have the internal calculation return fresh totals. Replace the whole output after success. Reuse the array for a week with overtime and one without. Verify the second has no stale overtime and the first result remains unchanged. From an existing cap, check omission, clearing and zero separately. Translate only clearing to the provider's required null. Reject reversed periods before changing output.
- **Parcel lockers.** A needs a fast unit test at every level. Keep the HTTP check for wiring. Strict starts with the smallest failing decision case. Test equal width and one unit over separately. B meets Balanced and Light but misses Strict and the book's test-first rule. The later check still detects the original defect. Neither A nor B shows a remaining fit defect. In C, force the second write to fail with the real adapter and check that neither change persists. Strict starts with this failure because a unit test cannot prove rollback. A fake alone leaves rollback unverified.
- **Bike rentals.** Agree on one term and decision for hire eligibility. Run the same example through both callers and expect three eligible bikes. Test a returned bike awaiting inspection to preserve both facts. Revisit examples together as the model changes. Keep branch checks and combine code, mappings and tests in a repeatable automated build before others rely on conflicting work. Check actual integration history. Keep Billing's independent schedule and verify the translation.
- **Library copies.** Keep two copies of the same ISBN and report a count of two. Match a registered copy by branch and number across reloads and status changes. Distinguish the same number in another branch and two unregistered copies. Equal windows may have different row IDs. Changing either instant breaks equality. Replace the window using immutable dates or defensive copies. Extending one loan must leave the other unchanged.
- **Festival.** The hidden query fails every level and the Active Record check. With facts loaded outside, the model method partially follows *Clean Code* ch. 6 at every level. Light permits it. Balanced and Strict require the independently changing rule in plain PHP even for one caller. Strict also needs an application-owned read contract. Accept 20 minutes with private screenings only. Refuse 21 minutes or a prior public screening. After loading, two evaluations should issue no SQL.
- **Reading list.** A partially follows the Active Record rule at all three levels. Balanced and Light permit it. Strict requires separation. B meets the book rule everywhere. Strict still requires the action's read to go through an application-owned contract. A direct Eloquent read is allowed at Balanced and Light. Neither proposal shows a wrong answer. Verify no suggestion at three and a suggestion at four without querying during the decision.
- **Workspace.** A is clean at light and balanced. Strict calls for a use case and scoped write contract, a placement issue only. Verify a successful edit changes only the intended title. In B, share one decision across both paths at every level. At balanced and strict put it in plain PHP. At strict route both callers through a framework-independent use case. Just before publication both save. At publication both must leave the title unchanged. Preserve the configured level.
- **Gallery.** Load images 1, 2 and 3 with ID 1 and image 2 marked. Selecting 3 would leave two flags. Validate identity agreement before mutation and refuse without writes. From a consistent cover of 1, selecting 3 must persist ID 3 and only flag 3. Atomic storage alone permits the bad state.
- **Puzzle.** With one token, render twice and expect the button both times, one token left and no writes. The predicate breaks behavior. The entity also mixes mutation and a domain result, a separate design issue. Under exclusive access, recheck eligibility, read the hint and apply the change once with a void command. Disclose the hint only after success. A stale preview at zero must yield no hint or write.
- **Print jobs.** The domain split and the unchanged preview meet command–query separation. All levels permit the necessary application receipt with partial book adherence. A later unscoped read can identify someone else's job. Claim A, claim B, then retry A. Expect A's original ID and two claims total. Verify denial discloses nothing and rollback returns no success. A protected read or lookup by request can also preserve the association.
- **Render queue.** Share a consumer-owned status role across the two readers. One adapter can implement multiple roles. Change the cancellation signature again and run both readers and their doubles without edits. Separately test each adapter for unavailable on timeout and cancelled on explicit cancellation. A narrower signature alone cannot repair the wrong result.
- **Voucher.** A can reject `0.10 + 0.20` at a `0.30` limit. Two charges of `0.05` should yield a fee of one minor unit, while rounding each line yields zero. B meets the contract. Verify equality succeeds and one unit over, currency mismatch and extra precision produce no writes. All levels require exact arithmetic. Keep the decision in the domain at Strict, in plain PHP at Balanced and in a storage-free calculation at Light.
- **Manuscript.** Reject A's independent lookup and retained child even if it is immutable. B can keep a historical heading. Allow the adapter's internal reads. Remove section 7 from one manuscript and try to accept it from the old minutes. Refuse without writes. Section 7 in a different manuscript remains eligible.
- **Rehearsal.** A and B can keep dependencies inward. A follows Evans's repository pattern but passes an entity across the boundary, a justified exception to Martin's simple-data guidance. B meets that guidance and is preferred for new Strict ports. Verify a later room change leaves an exported snapshot intact. Reject C and D at every level. C retains the root and initiates a transition. A fresh load must ignore unsaved edits. D leaks mutable models. Load capacity before deciding and verify the decision runs without SQL.
- **Passes.** Hide runtime selection behind a factory returning the pass contract. Change the mapping for one event and verify both callers issue the new type without edits. An unsupported event must yield no partial pass. Allow a constructor or fixed binding at the single-type venue.

These are public practice cases. Use fresh examples for independent evaluation.
