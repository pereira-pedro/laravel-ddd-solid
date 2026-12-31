# Laravel DDD & SOLID

When a buyer retries a cancellation, will the warehouse release the hold twice? This [Agent Skill](skills/laravel-ddd-solid/SKILL.md) helps coding agents trace business rules through Laravel controllers, jobs and database writes. Your team chooses how much architectural separation to require. Every level asks the agent to check authorization, consistency, retries and tests.

**[Community preview v0.1.0](https://github.com/pereira-pedro/laravel-ddd-solid/releases/tag/v0.1.0).** Try a [worked example](docs/working-example.md) or [test a review scenario](tests/evaluations/README.md). See [what has been verified](docs/verification.md) before adapting the examples.

## Install locally

Start in the Laravel application directory containing `composer.json`. If you don't already have a [reviewed checkout](CONTRIBUTING.md#install-update-and-roll-back), clone the preview alongside the app.

```sh
git clone --branch v0.1.0 --depth 1 https://github.com/pereira-pedro/laravel-ddd-solid.git ../laravel-ddd-solid
```

Check the source before running it. Pick **one** installation method. Back up existing copies and local edits first.

With Node.js 22.20+ and the [Skills CLI](https://www.skills.sh/docs/cli), list the skill and install a project copy. These commands disable CLI telemetry. For Cursor replace `codex` with `cursor`. For Claude Code use `claude-code`.

```sh
export DISABLE_TELEMETRY=1
npx skills@1.10.1 add ../laravel-ddd-solid --list
npx skills@1.10.1 add ../laravel-ddd-solid --skill laravel-ddd-solid --agent codex --copy
```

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

From your application root, check the installed copy. Substitute the directory from the table if needed.

```sh
php .agents/skills/laravel-ddd-solid/scripts/level.php show
```

With no saved setting, expect `balanced (default)`. Select the skill in your agent and ask for a read-only review.

> State the active level and its source. Trace our reservation code. What happens when two buyers request the last unit? Show one regression test we could run. Keep files unchanged.

A useful answer identifies the decision, the competing write and the expected stored result. If the code is missing, the agent should explain what it needs to inspect. To try the problem without a Laravel app, [follow the stock race](docs/stock-reservation.md).

## Set the project policy

Place one lowercase word in `.laravel-ddd-solid` beside the application's `composer.json`. Commit it to share the choice. With no file, a user can request a level for one task. Otherwise the default is `balanced`.

| Level | How closely to follow the books | How to implement a cancellation |
| --- | --- | --- |
| [Strict](skills/laravel-ddd-solid/references/strict.md) | Apply every relevant rule by default. Justify narrow exceptions. | Keep the domain and use case independent of Laravel. An adapter implements the storage and transaction contract. |
| [Balanced](skills/laravel-ddd-solid/references/balanced.md) | Protect business decisions while using Laravel conventions for routine persistence. | A named action can use Eloquent. Keep the eligibility decision testable in plain PHP. |
| [Light](skills/laravel-ddd-solid/references/light.md) | Favor familiar Laravel code while keeping named rules, clear responsibilities and testable behavior. | A model method can decide from loaded facts. A short action can coordinate the two writes. |

Read [which book rules each level relaxes and why](skills/laravel-ddd-solid/references/tradeoffs.md). Each compromise includes its cost and a check for when to change the design. For example, a single Eloquent action can meet Balanced policy while only partially applying dependency inversion. Every level preserves authorization, one owner for each decision and consistent writes. [Compare the levels on the same review cases](tests/evaluations/principles.md).

To create a new setting, run `php .agents/skills/laravel-ddd-solid/scripts/level.php init strict`. The helper refuses an existing file. Edit the file to switch levels. No reinstall is needed. A saved level governs implementation. You can compare levels in a read-only review.

## Explore and contribute

- [Cancel an order](docs/working-example.md), [race two stock reservations](docs/stock-reservation.md) and [extract a controller decision](docs/controller-refactor.md). Each guide includes a counterexample and runnable checks.
- Read the guidance on [domain modeling](skills/laravel-ddd-solid/references/domain-modeling.md), [SOLID](skills/laravel-ddd-solid/references/solid.md), [Laravel](skills/laravel-ddd-solid/references/laravel.md), [clean code](skills/laravel-ddd-solid/references/craftsmanship.md) and [operational safeguards](skills/laravel-ddd-solid/references/operations.md).
- Run `php tests/run.php` in this repository. [Reproduce the full checks](CONTRIBUTING.md#reproduce-the-checks) or [compare agent responses](tests/evaluations/README.md). Report a false positive, missed defect or installation failure in Issues with a small synthetic example. [Report security concerns privately](SECURITY.md).

[Compatibility and limitations](docs/verification.md) · [Changelog](CHANGELOG.md) · [MIT license](LICENSE)
