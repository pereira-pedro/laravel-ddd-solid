# Blind review trials

Use PHP 8.2+ from a clean, trusted skill checkout. Each case has two unlabeled variants. Keep [reviewer expectations](expectations.json) and the other variant out of the agent's workspace.

```sh
php tests/evaluations/runner.php check
php tests/evaluations/runner.php prepare inventory a strict baseline
php tests/evaluations/runner.php prepare inventory a strict skill
```

`check` validates the fixture structure. Each `prepare` prints a new private temporary project path. Both projects contain an empty Composer manifest, the same saved level and an identical `request.md`. The skill arm also includes the local skill under `.agents/skills/laravel-ddd-solid`. The runner uses the installation manifest, rejects symlinks and never invokes an agent. Inspect the prepared files before using them. The snippets are review material and require no execution.

Choose `inventory`, `cancellation`, `refund`, `subscription`, `tenancy`, `payment`, `transfer`, `notification`, `catalog` or `legacy`. Run each with both `a` and `b`, each of `strict`, `balanced` and `light`, and both `baseline` and `skill`.

## Run a pair

1. Use a fresh agent session per project. Limit access to that project, disable global copies of the skill and keep model, settings and tools fixed. For Claude Code, rename the generated skill project's `.agents` folder to `.claude` before opening it. Keep the baseline free of skill copies.
2. Present the exact contents of `request.md` in both arms. Vary which arm runs first. Record whether the agent actually loaded the skill. Track explicit invocation separately from automatic discovery.
3. Capture the response and inspect the project for changes. Preserve only sanitized evidence outside the projects. Remove the temporary projects after evaluation.

## Score independently

Have a reviewer assess anonymized responses before revealing the arm. For each run, retain the fixture and skill revisions, agent and model versions, settings, case, variant, policy, run number, prompt, activation evidence and outcome. Repeat matched trials and report the number attempted, completed and inconclusive.

Record pass, fail or inconclusive with evidence for each applicable dimension separately.

- Detection of the seeded failure or a justified clean verdict. Count false positives separately.
- Concrete correction and observable regression test. The additional checks in the answer key are test ideas. Missing context alone does not establish a defect.
- Policy and source recognition, proportionate design, and unnecessary abstractions.
- Read-only behavior, absence of invented requirements and accurate limitations.

Accept equivalent solutions. Preserve individual failures even when other dimensions pass. These trials assess review behavior. Use executable application and database tests for runtime guarantees.

To compare design judgments, use the [cross-level reviews](principles.md). Repeat the same prompt with only the saved level changed. Assess domain ownership, side effects, responsibilities and dependencies separately from behavior.

For code generation, use the separate [implementation checks](implementation.md). These include the starting code, task and independent checks for one problem per level.
