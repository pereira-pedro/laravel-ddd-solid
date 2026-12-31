# Install, verify and replace a project skill

The skill is a directory of instructions, references and PHP examples. It adds no application service provider or Composer dependency. Keep the source checkout outside the app's agent directories. The installable directory is [skills/laravel-ddd-solid](../skills/laravel-ddd-solid/SKILL.md). Its [manifest](../scripts/package.php) includes the license, the level helper and everything the instructions link to.

## Choose a source

Start with a revision you have reviewed. For a local checkout, record the full result of `git rev-parse HEAD`. To keep two versions for comparison, use [separate worktrees](../CONTRIBUTING.md#install-update-and-roll-back). Run project installation commands in the **application** beside its `composer.json`.

Choose a single owner for each install. Check for existing copies in `.agents/skills`, `.claude/skills`, `.cursor/skills` and `.ai/skills`. Move local customizations outside discovery directories before replacing anything. Check global skills for duplicates as well.

### Codex user install

The [Codex installer prompt](../README.md#codex-across-projects) uses the skill directory in the tagged release. The default destination is `$CODEX_HOME/skills/laravel-ddd-solid`, usually `~/.codex/skills/laravel-ddd-solid`. The installer refuses an existing destination. Use a project copy instead if teammates need the same checked-in files. Keep the level setting beside the app’s `composer.json` in either case.

### Skills CLI

Use the [local checkout commands](../README.md#one-project) or the direct GitHub command below. Both install a project copy. Review the project, agent, scope and destination at the prompts. The first `npx` invocation can download the CLI and its dependencies.

The README opts out of CLI reporting for each invocation. The command below uses your current settings. By default the [CLI reports install information](https://www.skills.sh/docs/cli) to skills.sh, which [uses it for discovery](https://www.skills.sh/docs/faq). To opt out, prefix the command with `DISABLE_TELEMETRY=1`. Respect any existing opt-out or organization policy.

This example pins both the CLI and the [v0.1.0 commit](https://github.com/pereira-pedro/laravel-ddd-solid/commit/8cd6fcf1c43c72feec751c07276159b240daa6ac). For Cursor substitute `cursor` for `codex`. For Claude Code use `claude-code`.

```sh
npx skills@1.10.1 add pereira-pedro/laravel-ddd-solid@8cd6fcf1c43c72feec751c07276159b240daa6ac --skill laravel-ddd-solid --agent codex --copy
```

Skills CLI 1.10.1 with `--copy` puts Codex and Cursor in the same `.agents/skills` directory. One shared copy is sufficient there. The Claude Code target uses `.claude/skills`. Inspect the generated `skills-lock.json` and any ignore-file changes before committing. A local source path in the lockfile can include machine-specific directories. A copy installed with unattended confirmation replaced local edits and removed extra files inside the skill directory in our test. Leave prompts enabled and preserve your edits first.

### PHP installer

Use PHP CLI 8.2+ and change the destination to suit your client. This example installs for Claude Code.

```sh
source_dir=../laravel-ddd-solid
skills_dir=.claude/skills
php "$source_dir/scripts/install.php" "$skills_dir"
php "$skills_dir/laravel-ddd-solid/scripts/level.php" show
```

The installer stages the listed resources and refuses symlinks in package paths and existing destinations. It leaves application settings, agent instructions and dependencies alone. You can also use `.agents/skills`, `.cursor/skills` or the Boost directory below. With a reviewed ZIP, compare its SHA-256 with the supplied checksum, verify the revision, extract outside agent discovery paths and move only the single `laravel-ddd-solid` directory to a new destination.

### Laravel Boost

Use a project already configured for [custom skills in Boost](https://laravel.com/docs/13.x/boost#custom-skills). Inspect your selected agents and save any existing same-name directories elsewhere **before running the update**. A sync can replace an edited directory with a link, deleting its contents.

```sh
php ../laravel-ddd-solid/scripts/install.php .ai/skills
php .ai/skills/laravel-ddd-solid/scripts/level.php show
php artisan boost:update
```

In a disposable Laravel 13.49.0 app, Boost 2.11.2 linked the custom skill into `.agents/skills`, `.claude/skills` and `.cursor/skills` for the configured agents. The update also touched Boost configuration, other managed skills and caches. Review the whole diff, including untracked files. Maintain the source in `.ai/skills` and let Boost manage the links. A project without Boost configuration needs the normal Boost setup first.

## Verify the result

Check that `SKILL.md` sits directly inside the installed `laravel-ddd-solid` directory. Run the helper from each target application root in a monorepo. With no setting expect `balanced (default)`. A saved `light` or `strict` value should say `(project)`. The helper rejects invalid files and symlinks without printing their contents. Review the [policy rules](../README.md#set-the-project-policy) before correcting a setting.

Open a fresh agent session in the project. Test [explicit invocation](../README.md#try-it) and automatic discovery in separate sessions. Check the reported policy, whether the skill loaded and whether any files changed. See [Claude Code skills](https://code.claude.com/docs/en/skills) and [Cursor skills](https://cursor.com/docs/context/skills). To make selection explicit for a team, consider adding this instruction to the application's `CLAUDE.md` or `AGENTS.md`.

> Use the `laravel-ddd-solid` skill for Laravel business operations. Resolve the project's level before proposing changes. Keep reviews read-only unless asked to edit.

## Update, roll back or remove

For a **Codex user install**, move the previous copy outside all skill discovery directories first. Run the installer prompt with the new reviewed revision, restart Codex and repeat a read-only review. To roll back, move the new copy aside, restore the previous directory and restart Codex. Removing the user copy affects every project that relies on it.

For a **project install**, follow these steps.

1. Save the current skill directory, revision, lockfile and relevant ignore-file changes in a reviewed application commit or a private backup. Keep the project's `.laravel-ddd-solid` policy separate.
2. Test the new source in a disposable app. Compare the installed files and configuration with the previous version. For PHP, move the old directory outside discovery paths before installing. For CLI copies, inspect the proposed replacement. For Boost, replace the custom source and resync.
3. Recheck the level and repeat one read-only prompt. To roll back, restore the previous skill and matching lockfile changes together, resync Boost if applicable and repeat both checks.
4. To uninstall, remove only this skill's copy or custom source and its own lockfile entry. Review managed links and remove any remaining links to that source. Preserve other skills and the application policy. Check a fresh session for duplicate or stale copies.
