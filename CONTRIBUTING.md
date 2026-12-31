# Contributing to Laravel DDD & SOLID

Make a change for one named behavior. Provide a synthetic example, a counterexample, expected outcomes and the levels affected. Preserve the app's public contract. Explain why the proposed structure is sufficient at each relevant level. Keep local project data, prompts containing personal details, credentials and copies of copyrighted texts out of the repository.

## Reproduce the checks

Use a clean checkout. Only maintainers running integration tests need Composer, Python or Docker. The installed skill requires none of them.

```sh
php tests/run.php
php tests/evaluations/runner.php check
python3 tests/package.py
composer --working-dir=tests/laravel validate --strict --no-plugins
composer --working-dir=tests/laravel install --no-plugins --no-scripts --no-interaction
php tests/laravel/run.php
sh tests/postgres/check.sh
```

- Use PHP CLI 8.2+ with process creation and temporary files. Package validation uses Python 3.10+ and PyYAML 6.0.5 in an isolated virtual environment. It prepares a clean project and checks metadata, packaged links, matching prompts and the installed helper.
- The Eloquent fixture requires PHP 8.3+, Composer 2 and PDO SQLite. Its lockfile belongs only to the fixture. The sample groups related classes and loads them explicitly. Adapt autoloading to the host app. A strict store and a shared balanced/light action run the same contract. Ownership is the only access rule, with one local hold per order. A replay has a distinct internal outcome. Callers can map both successes to the same response.
- The SQLite suite resolves the strict action from an Illuminate container. It also checks a read-only catalog projection through JSON rendering. The budget starts with an authorized warehouse and an existing list of visible SKUs. Test the actual route, provider registration and authentication separately in a host app.
- The [database checks](tests/postgres/README.md) require Docker, OpenSSL, native pgsql, PDO PostgreSQL and the test dependencies. Use disposable storage. Do not copy application environment files into the fixtures.
- Run the [paired agent trials](tests/evaluations/README.md) and [level-sensitive controls](tests/scenarios.md#level-sensitive-architecture-control) separately. CI runs deterministic checks only. Never send proprietary code to evaluation services.

## Phase and release review

1. Identify the affected business rule and levels. Check the shared guarantee first, then compare strict, balanced and light where relevant. Include a short rationale and an observable check. When attributing an idea to a source, verify the passage and name the edition and section. Distinguish the source from a local Laravel convention.
2. Run the relevant tests and obtain an independent challenge before showing the reviewer prior conclusions. Have the reviewer identify assumptions, counterexamples, missing authorization, failure behavior, unnecessary complexity, boundary leaks and unsupported mandates. Check real agent decisions and clean controls.
3. Record the candidate revision, reviewer, date, evidence, limitations and verdict for each decision. Keep the original finding, correction and retest. Mark uninspected claims unverified. Review exclusions explicitly. Later drafts may continue while approvals are blocked.
4. Sign off only with all applicable claims verified, exclusions justified, failed checks repaired and retested, no outstanding critical or high findings, no regression and independent review retained. A passing build cannot sign off a phase.
5. For an authorized release, use semantic versioning. The skill name, activation scope, configuration format and precedence, level guarantees, helper commands and bundled resource layout are public contracts. Use a major change for incompatible behavior, a minor change for compatible additions and a patch for compatible corrections. Record version, commit, evidence, limitations, migration and rollback notes in the changelog. Re-run checks on the final candidate. Publish only after owner authorization.

The [verification guide](docs/verification.md) explains the test boundaries. Keep contributor documentation and walkthroughs in `docs/`. Check links from a clean checkout. Every public page must stand on its own without access to a maintainer's files. For an installed resource, update the [package manifest](scripts/package.php) and test the installed copy. Never copy the whole repository into an agent discovery path.

## Install, update and roll back

Use a reviewed full commit ID from the source you trust. The automated installation steps require a revision containing `scripts/install.php`. For earlier snapshots use their own installation instructions. In the skill checkout set `revision` to that ID, then create an isolated snapshot at a new path outside the target app.

```sh
git worktree add --detach ../laravel-ddd-solid-pinned "${revision:?Set a reviewed full commit ID}"
git -C ../laravel-ddd-solid-pinned rev-parse HEAD
```

Check the output against the approved ID. Use that worktree in place of `../laravel-ddd-solid` in the [installation instructions](README.md#install-locally). Record the pinned ID in the application's change record alongside the installed files. Commit the application policy separately when the owner chooses to share it.

For updates, compare the pinned commits and the actual installed copy. Preserve any local modifications. Stage the new package in a temporary directory outside every agent discovery path. Verify the policy and run one read-only control in an isolated project. Replace the previous **skill directory only** in a reviewed application change. Keep one discoverable copy. For a rollback restore that directory from the prior application revision or reinstall the previous pinned artifact. Confirm the effective level and repeat the control. Leave the application's policy and business data untouched.

## Compare the installers and build a candidate

The only editable skill source is under `skills/laravel-ddd-solid/`. The root license and bundled license must agree. Keep the fixture lockfile pinned. Omit optional package author contact metadata when refreshing it. Preserve all licenses, versions and source references.

Run from a clean checkout with Python 3.10+, Node.js 22.20+, PHP CLI and a working temporary directory outside the checkout. The following commands install the validator in a disposable directory and the pinned test CLI under `tests/cli/`. They do not install the skill globally.

```sh
work=$(mktemp -d)
python3 -m venv "$work/validator"
"$work/validator/bin/pip" install --only-binary=:all: PyYAML==6.0.5
npm ci --prefix tests/cli --ignore-scripts --no-audit --no-fund
"$work/validator/bin/python" tests/package.py \
  --skills-cli tests/cli/node_modules/.bin/skills \
  --archive-dir "$work/package"
(cd "$work/package" && shasum -a 256 -c SHA256SUMS && cat REVISION)
```

The optional CLI check runs in temporary projects with telemetry disabled. It compares all three agent targets, exercises replacement of a locally edited copy and verifies rollback. The optional archive check requires the installed bytes to match Git and verifies the extracted ZIP against the PHP installation. Retain the ZIP, `SHA256SUMS` and `REVISION` together. Building them leaves tags and releases untouched.

## Report a problem

Use the issue form with a minimal synthetic example, affected revision, environment, selected level and expected and actual behavior. For an agent review say which invocation you tried, whether the skill loaded and which files changed. Avoid uploading an entire conversation. Use the [private reporting instructions](SECURITY.md) for security issues.
