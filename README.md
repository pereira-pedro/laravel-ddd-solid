# Laravel DDD & SOLID

Two Laravel actions lock the same order. One can still cancel it after dispatch. **[Can you spot which one?](docs/review-challenge.md)** Try the review before installing anything.

Laravel DDD & SOLID is an [Agent Skill](skills/laravel-ddd-solid/SKILL.md) for Codex, Claude Code and Cursor. It helps agents design and review business rules across controllers, queued jobs and Eloquent transactions. Your team chooses when a model method is enough, when a rule deserves plain PHP and when the use case should be independent of Laravel.

[Community preview v0.1.0](https://github.com/pereira-pedro/laravel-ddd-solid/releases/tag/v0.1.0) · [Compare the designs](docs/working-example.md) · [See what was tested](docs/verification.md)

## Install locally

Choose **one** installation method. Review the [skill source](https://github.com/pereira-pedro/laravel-ddd-solid/tree/v0.1.0/skills/laravel-ddd-solid) first. Check for existing user and project copies and back up any local edits.

### Codex across projects

Paste this into Codex to make the skill available across projects.

```text
$skill-installer install https://github.com/pereira-pedro/laravel-ddd-solid/tree/v0.1.0/skills/laravel-ddd-solid
```

Open a fresh Codex session in your Laravel app and [try a read-only review](#try-it). Skip the project install below. Each app still controls its own architecture level.

### One project

Start beside the Laravel application's `composer.json`. You can [install directly from GitHub with the Skills CLI](docs/installation.md#skills-cli) or use a reviewed checkout. For a local checkout, clone the preview alongside the app.

```sh
git clone --branch v0.1.0 --depth 1 https://github.com/pereira-pedro/laravel-ddd-solid.git ../laravel-ddd-solid
```

With Node.js 22.20+ and the [Skills CLI](https://www.skills.sh/docs/cli), list the skill and install a project copy. For Cursor replace `codex` with `cursor`. For Claude Code use `claude-code`.

```sh
DISABLE_TELEMETRY=1 npx skills@1.10.1 add ../laravel-ddd-solid --list
DISABLE_TELEMETRY=1 npx skills@1.10.1 add ../laravel-ddd-solid --skill laravel-ddd-solid --agent codex --copy
```

These commands opt out of CLI telemetry.

Alternatively, use PHP CLI 8.2+ from the application. This installer refuses existing destinations.

```sh
php ../laravel-ddd-solid/scripts/install.php .agents/skills
```

| Client | Skills CLI copy | PHP installer destination | Explicit invocation |
| --- | --- | --- | --- |
| Codex | `.agents/skills` | `.agents/skills` | `$laravel-ddd-solid` |
| Cursor Agent | `.agents/skills` | `.cursor/skills` or `.agents/skills` | Select `laravel-ddd-solid` with `/` in chat |
| Claude Code | `.claude/skills` | `.claude/skills` | `/laravel-ddd-solid` |

Installation was checked for all three clients. Only Codex has been exercised in live reviews. See the [limits of these checks](docs/verification.md#current-limitations).

For **Laravel Boost** install into `.ai/skills` first and [check for conflicts before syncing](docs/installation.md#laravel-boost). The [installation guide](docs/installation.md) covers shared directories, agent instructions, lockfiles, updates and removal.

## Try it

Open a fresh session in your Laravel app. In Codex, use this prompt with a pull request or local diff. In other clients, select the skill as shown above and omit the `$` mention.

> $laravel-ddd-solid Review this diff without editing. State the active level and its source. Trace one changed business rule across its callers. Separate behavior defects from design preferences. Give the smallest justified fix and one regression test, or explain why you would approve it.

With no saved setting, expect `balanced (default)`. A useful review names the decision, the affected code and a test with an observable result. If you have no diff handy, [try the cancellation challenge](docs/review-challenge.md).

To check the level yourself with PHP CLI 8.2+, run the command for your installation from the app root.

**Project copy** · Substitute the directory from the table if needed.

```sh
php .agents/skills/laravel-ddd-solid/scripts/level.php show
```

**Codex user copy**

```sh
php "${CODEX_HOME:-$HOME/.codex}/skills/laravel-ddd-solid/scripts/level.php" show
```

## Set the project policy

Place one lowercase word in `.laravel-ddd-solid` beside the application's `composer.json`. Commit it to share the choice. With no file, a user can request a level for one task. Otherwise the default is `balanced`.

| Level | How closely to follow the books | How to implement a cancellation |
| --- | --- | --- |
| [Strict](skills/laravel-ddd-solid/references/strict.md) | Apply every relevant rule by default. Justify narrow exceptions. | Keep the domain and use case independent of Laravel. An adapter implements the storage and transaction contract. |
| [Balanced](skills/laravel-ddd-solid/references/balanced.md) | Protect business decisions while using Laravel conventions for routine persistence. | A named action can use Eloquent. Keep the eligibility decision testable in plain PHP. |
| [Light](skills/laravel-ddd-solid/references/light.md) | Favor familiar Laravel code while keeping named rules, clear responsibilities and testable behavior. | A model method can decide from loaded facts. A short action can coordinate the two writes. |

Read [which book rules each level relaxes and why](skills/laravel-ddd-solid/references/tradeoffs.md). Each compromise includes its cost and a check for when to change the design. For example, a single Eloquent action can meet Balanced policy while only partially applying dependency inversion. Every level preserves authorization, one owner for each decision and consistent writes. [Compare the levels on the same review cases](tests/evaluations/principles.md).

To create a new setting, replace `show` in your helper command with `init strict`, `init balanced` or `init light`. The helper refuses an existing file. Edit the file to switch levels. No reinstall is needed. A saved level governs implementation. You can compare levels in a read-only review.

## Explore and contribute

- [Cancel an order](docs/working-example.md), [race two stock reservations](docs/stock-reservation.md) and [extract a controller decision](docs/controller-refactor.md). Each guide includes a counterexample and runnable checks.
- Read the guidance on [domain modeling](skills/laravel-ddd-solid/references/domain-modeling.md), [SOLID](skills/laravel-ddd-solid/references/solid.md), [Laravel](skills/laravel-ddd-solid/references/laravel.md), [clean code](skills/laravel-ddd-solid/references/craftsmanship.md) and [operational safeguards](skills/laravel-ddd-solid/references/operations.md).
- Run `php tests/run.php` in this repository. [Reproduce the full checks](CONTRIBUTING.md#reproduce-the-checks) or [compare agent responses](tests/evaluations/README.md). Report a false positive, missed defect or installation failure in Issues with a small synthetic example. [Report security concerns privately](SECURITY.md).

[Compatibility and limitations](docs/verification.md) · [Changelog](CHANGELOG.md) · [MIT license](LICENSE)
