# What the checks prove

Start with the behavior a user can observe. For example, an authorized buyer cancels a packed order. The order and its hold change together. Repeating the request leaves the hold released. A different buyer cannot learn whether the order exists.

The [walkthrough](working-example.md) explains the example. The [contributor instructions](../CONTRIBUTING.md#reproduce-the-checks) list dependencies and commands. You can use the installed skill without the test project or the reference books.

## Choose a check

Run these commands from the repository root in an isolated development environment.

| Question | Command | Evidence |
| --- | --- | --- |
| Does the project setting work? | `php tests/run.php` | Defaults, valid and invalid files, refused overwrites and symlinks, stock calculations and a framework-free cancellation |
| Does the installation contain a usable skill? | `python3 tests/package.py` | Project installation paths, metadata, packaged links, policy preservation and refusal to overwrite local edits |
| Are the review exercises complete? | `php tests/evaluations/runner.php check` | Each scenario has two distinct variants and a separate answer key. No agent runs in this step |
| What does the database store? | `php tests/laravel/run.php` | After installing the locked test dependencies, SQLite checks current ownership, failure mapping, known rollback cases and a scoped catalog read through JSON rendering |
| What if two operations overlap? | `sh tests/postgres/check.sh` | Two connections to a disposable local PostgreSQL instance demonstrate contention before the winning transaction commits |

Use the [PostgreSQL setup](../tests/postgres/README.md) only with disposable data. The tests exercise one isolation level and a deliberately small schema. Run the corresponding checks against your application's actual engine, schema and isolation in a test environment.

## Read a passing result carefully

**Cancellation.** A test double observes a call to the writer. It cannot prove database rollback. The SQLite test forces a hold update to fail after the order update and checks both records. The PostgreSQL test checks that a competing dispatch changes what the waiting cancellation sees.

**Inventory.** A position with five units on hand and three held has two available. Releasing a two-unit hold leaves four available. Collecting that hold leaves two available. Check the surviving one-unit hold in each case. The [reservation fixture](../tests/postgres/reservation.sql) records the intent to notify another system. It does not deliver a message.

**Catalog.** The [batch reader](../tests/laravel/availability.php) starts with an authorized warehouse and a bounded list of product codes. Check the values and the shape of the response, even for an empty page or numeric keys. A two-query maximum allows a correct single-query implementation. Measure the complete route separately if the budget also covers authentication or product selection.

## Evaluate a coding agent

Use a disposable application with synthetic inputs. Try one [review pair](../tests/evaluations/README.md) in separate sessions, then use an [implementation exercise](../tests/evaluations/implementation.md) to check generated code. Keep the answer key outside the agent's project.

Record the agent version, model, selected level, skill revision and whether the skill was invoked explicitly. Check for false alarms on correct code as carefully as missed defects. Record a policy mismatch separately from a behavior failure. Run the proposed regression and inspect the resulting files before accepting a change.

## Compatibility and support

The current development branch is the community preview. Reports about other environments are welcome. Reproduce problems on the current revision when possible. The [validation workflow](../.github/workflows/validate.yml) runs a subset of the checks below per PHP version.

| Component | Tested scope |
| --- | --- |
| Configuration, stock arithmetic, cancellation core and evaluation fixtures | PHP CLI 8.2–8.6 |
| Isolated Eloquent examples | PHP 8.3–8.6 with Illuminate Database 13.49.0 and SQLite |
| Concurrency | Disposable PostgreSQL 18 at READ COMMITTED. No PostgreSQL dependency for skill users |
| Delivery | PHP installer, local Skills CLI 1.10.1 copies and [Boost custom skill sync](installation.md#laravel-boost). Compare the [installed bytes and ZIP](../CONTRIBUTING.md#compare-the-installers-and-build-a-candidate) separately from agent behavior |

Follow your application's installed PHP and Laravel versions. The examples describe a small contract. Review database, authentication and service-provider assumptions before transplanting any code.

## Commit failures and retries

The [SQLite tests](../tests/laravel/run.php) exercise both implementations. A deferred foreign key on a journal entry can fail during commit, after the callback returned successfully. Laravel can report transaction level zero while the original PDO handle still has an open transaction. The example checks the handle and rolls back that pending write. An independent connection must see the original order and hold. After correcting the fixture, a retry followed by a replay must produce one durable release.

An ordinary savepoint rollback must preserve the caller's healthy transaction. A separate trigger aborts the entire SQLite transaction and destroys the savepoint. If rollback cannot restore the original transaction depth, the example disconnects the broken connection. The test verifies the next operation against an independent reader. In a real caller let the error escape the outer transaction. Unwind the entire failed unit before any retry, including when a driver reports a deadlock.

## Current limitations

- **Uncertain outcomes.** A lost acknowledgment requires [reconciliation](../skills/laravel-ddd-solid/references/operations.md#concurrent-commands) using a fresh connection. A network failure during commit was not injected. The example assumes exclusive use of the connection during the operation. An after-commit callback that starts a separate unmanaged PDO transaction on the same handle can make ownership ambiguous. Isolate that work.
- **Host integration.** Both actions share one persistence implementation. Test a replacement store, real authorization, rolling schema changes and durable queue recovery against the host application's contracts. The stock example handles whole holds. Model partial collection and stale warehouse selection explicitly if your workflow allows them.
- **Client behavior.** A small local Codex exercise checked explicit selection, automatic discovery and an unrelated prompt. The baseline also identified the tested inventory defect. This does not establish a general accuracy improvement. Claude Code and Cursor installation checks cover file placement. Live reviews in those clients remain unverified.

## Design references

Use the [book principles and Laravel tradeoffs](../skills/laravel-ddd-solid/references/tradeoffs.md) to review the design against both the configured level and the underlying principle. For a permitted compromise, identify what the simpler Laravel design saves, which guarantee it gives up and what evidence would justify a stronger boundary. Try the [same operation under three policies](../tests/scenarios.md#explain-a-compromise).

Eric Evans's *Domain-Driven Design* informs the modeling guidance. Robert C. Martin's *Clean Code*, *Agile Software Development, Principles, Patterns, and Practices* and *Clean Architecture* inform the discussion of responsibilities, interfaces and dependencies. Bertrand Meyer's *Object-Oriented Software Construction* informs the discussion of extension and contracts. The levels and Laravel examples are this project's design choices. Review them by challenging the examples and their observable outcomes.
