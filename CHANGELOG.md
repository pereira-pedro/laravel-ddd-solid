# Changelog

## [0.1.0](https://github.com/pereira-pedro/laravel-ddd-solid/releases/tag/v0.1.0) — 2026-12-31

First community preview. The release includes the installable skill, its checksum and a `REVISION` file identifying the exact source commit. See [verification and limitations](docs/verification.md) for the scope of the tests.

### Design and review guidance

- Expanded the [Open/Closed Principle](skills/laravel-ddd-solid/references/solid.md#o--openclosed) with a test for extending an existing policy through its registration. The [photo export review](tests/evaluations/principles.md#photo-exports) distinguishes a new algorithm from a setting change and a defect.
- Added guidance on [function parameters, returned results and null](skills/laravel-ddd-solid/references/craftsmanship.md#choose-parameters-and-return-values). A [timesheet review](tests/evaluations/principles.md#timesheets) covers fixed signatures, stale output and partial updates.
- Separated [fast unit tests for business decisions](skills/laravel-ddd-solid/references/craftsmanship.md#check-one-behavior-at-a-time) from real adapter checks. The [parcel locker review](tests/evaluations/principles.md#parcel-lockers) distinguishes test quality from test order.
- Added [continuous integration within a bounded context](skills/laravel-ddd-solid/references/domain-modeling.md#integrate-changes-within-one-context) and a [bike rental review](tests/evaluations/principles.md#bike-rentals) covering conflicting terms and changes that pass separate tests.
- Clarified [entity identity and value equality](skills/laravel-ddd-solid/references/domain-modeling.md#compare-entities-and-values) at every level. Added a [library review case](tests/evaluations/principles.md#library-copies) covering local IDs, reloads and shared dates.
- Clarified [which data crosses storage boundaries](skills/laravel-ddd-solid/references/tradeoffs.md#data-crossing-persistence-boundaries). Strict prefers detached data for new contracts and documents the tradeoff when a repository exchanges aggregate roots.
- Limited the [command result exception](skills/laravel-ddd-solid/references/tradeoffs.md#commands-and-receipts) to application receipts. The Light reservation example now calculates a paired balance and hold without mutating its model.
- Separated the [Active Record assessment](skills/laravel-ddd-solid/references/tradeoffs.md#active-record-and-business-rules) from each level's rules for placing business decisions on Eloquent models.
- Documented [which book rules each level relaxes and why](skills/laravel-ddd-solid/references/tradeoffs.md). Reviews distinguish project policy from book adherence. Strict now starts behavior changes with a failing test. All levels check aggregate deletion and retirement.
- Added checks for monetary precision, access to internal entities and interface segregation. Clarified when a factory can hide a runtime choice between simple types.
- Clarified who owns a business decision, how to keep hidden writes out of queries, and when to isolate a rule with one caller. Added [review cases](tests/evaluations/principles.md) that exercise the same decisions at all three levels.
- Added level-specific design guidance, a shared operational checklist, legacy modernization and calibrated reviews.
- Corrected the reservation sequence so a concurrent retry can recover the committed result before an availability refusal. Scope writes and reauthorize the original resource before disclosing a replay or conflict.
- Added cancellation examples, isolated Eloquent contracts, PostgreSQL races, paired agent scenarios and package validation.
- Clarified aggregate restoration, dependency direction and unconfirmed commits after reviewing the primary texts. The shared cancellation action now translates database failures without exposing the underlying exception.
- Added an optional warehouse buffer to `StockBalance::reserve()`. Existing one-argument calls keep the same behavior. Added scoped batch-read checks, competing release and collection tests, and independent implementation trials for each level.
- Documented Claude Code, Cursor and Codex installation, the [cancellation walkthrough](docs/working-example.md), [verification and limitations](docs/verification.md) and the [upgrade and rollback process](CONTRIBUTING.md#install-update-and-roll-back).

The skill name, project setting, default level and CLI remain compatible with earlier manual installations. No application migration is required. Test dependencies are isolated from the installed package.

### Distribution and examples

- Moved the skill from the checkout root to `skills/laravel-ddd-solid/`. The PHP installer stays at `scripts/install.php`. Added local Skills CLI and Boost instructions, installation parity and rollback checks, and a reproducible ZIP with revision and checksum.
- Fixed both cancellation paths after a deferred SQLite constraint fails at commit. Discard a broken connection when a nested rollback loses its savepoint. Recheck durable state from another connection after retry and replay.
- Added a [stock reservation race](docs/stock-reservation.md) and an [incremental controller refactor](docs/controller-refactor.md).

**Migration from a manual checkout.** Preserve any edits outside agent discovery paths. Replace the old root copy with the single nested skill using the [installation guide](docs/installation.md). Installed resource paths, level precedence and application dependencies stay the same. To roll back, restore the previous skill directory and matching lockfile changes together. Leave the app policy in place.
