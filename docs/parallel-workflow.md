# Optional parallel development with pull requests

**Use this guide only when the owner explicitly selects it for a named task.** Reading it or finding it in the docs index changes nothing. Otherwise follow the [normal slice workflow](README.md#loop-for-each-slice) and [project rules](../AGENTS.md). The choice ends with the assignment.

Use this for independent phases or for one implementation when local resources are limited. One executor can use it alone. Parallel work is useful when each branch can build and pass tests against the same base.

## When an agent recommends this option

Agents following [AGENTS.md](../AGENTS.md#optional-parallel-workflow) check at implementation start, on resume and at handoff. You can run the same read-only check from the repository root.

```sh
node scripts/check-parallel-work.mjs
```

The check lists other local worktrees with an uncommitted file modified in the past 30 minutes. It skips the current checkout, clean checkouts and ignored files. A match suggests possible activity. It cannot confirm a running agent, detect remote-only work or distinguish a paused task from a finished one. Long tests and deletion-only changes can go unnoticed. A clean branch still awaiting review is not evidence of an active job.

The agent checks dependencies before offering the option. If the tasks compete for the same change, coordinate that change first. If you decline or give no answer, the normal workflow continues. You can also request this workflow explicitly when the check finds nothing. No background process or Git hook runs.

## Start an assignment

Give each executor a separate copy of this instruction. Replace the bracketed fields.

```text
For [phase or task], use docs/parallel-workflow.md for this assignment only.
Read AGENTS.md and [phase file or acceptance criteria].
Your scope is [owned modules and shared integration points].
Use branch [feat/short-name], worktree [unique path] and test database [unique name].
Start from [approved base SHA]. Complete the assigned slices in order.
I authorize concurrent independent assignments and one audit after the assigned
slices. Commit each slice separately. Run focused tests and mandatory local
checks. Do not merge or push main. Hand off to [auditor].

I authorize pushing only your feature branch to origin and opening or updating
its PR against main. Use PR CI for the full suite and dependency audit.
```

For local-only work, replace the final paragraph of the prompt with “Keep the branch local and run the full checks locally.” Without permission to publish, keep work local. The auditor needs separate authorization to integrate and push `main`.

The owner's selection changes only scheduling, when the full checks run and how the branch is delivered. It replaces conflicting instructions to wait after every slice or push directly to `main` for this assignment. All other project rules, approvals, security requirements and quality checks still apply.

## Before starting in parallel

1. Check [phase dependencies](README.md#phases) and the acceptance criteria. If B needs an unmerged change from A, finish and integrate A first or split off the independent part of B.
2. Record the common base SHA, branch, worktree, test database, shared files and auditor for each assignment. Agree on ownership of shared routes, permissions, migrations and contracts. Serialize edits that require the same decision.
3. Inspect `git worktree list` and existing branches. Create a fresh checkout with `git worktree add -b <branch> <path> <base-sha>` or resume the verified existing checkout. In Codex Desktop, follow the worktree location and attachment rules. Confirm the root and branch with `git rev-parse --show-toplevel` and `git branch --show-current`.
4. Keep dependencies, environment, generated files, cache keys, queues and test data separate. Set `APP_ENV=testing` and the dedicated `DB_DATABASE` in the test process. Check connection URL overrides and cached config. Verify `SELECT current_database()` inside the test runner before migrations or database resets. A worktree's `.env` alone can leave Pest using the shared database from `phpunit.xml`.
5. On a shared machine, stagger expensive checks. Batch related reads and edits. If a job must stop, verify its PID and working directory first. Never stop processes by a global name match.

## Executor checklist

| When               | What to do                                                                                                                                                                                                                                                  |
| ------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| During development | Reproduce defects with focused tests. Run the affected feature, unit, regression and architecture tests. Keep concurrency, permission and cross-property coverage where applicable.                                                                         |
| At each slice      | Write the [handoff](handoff/TEMPLATE.md) with actual local results and label deferred checks as pending CI. Follow [Before every commit and push](../AGENTS.md#before-every-commit-and-push), including after documentation edits.                          |
| Before committing  | Verify the worktree and branch. Stage explicit paths or selected hunks. Inspect `git diff --cached --name-status`, `git diff --cached` and `git diff --cached --check`. Rerun `npm run check` and `composer lint:check`. Make a scoped Conventional Commit. |
| Before publishing  | Review the full diff against the recorded base. Repeat both required checks on the committed version. Push only the approved branch. Batch commits at a meaningful checkpoint and open one PR for the assignment.                                           |
| During review      | Fix failing tests and audit findings on the same branch. Add regression coverage, repeat local checks and push corrections. Report blockers, missing checks and any external acceptance still pending.                                                      |

Do not stage the entire checkout, include unrelated edits, weaken tests, bypass hooks or start extra workers without coordination. Leave the tracker, integration and final verdict to the auditor.

## What CI covers

Roommah's [tests workflow](../.github/workflows/tests.yml) runs for pull requests and pushes to `main`. A feature-branch push alone before a PR exists does not trigger this workflow. Once the PR is open, batch follow-up changes to avoid repeatedly cancelling checks for that PR.

The workflow runs `composer ci:check` and `composer audit`. The [Composer scripts](../composer.json) cover frontend formatting and lint, TypeScript, Pint, PHPStan and the full test suite. Check the run for the current revision. A previous green run, cancelled job or missing run is insufficient. If CI is unavailable, run both Composer commands in the isolated local environment and report the missing remote verification.

Include the base and head SHAs, scope, handoff links, shared files, migrations and rollback evidence, local results, CI link and unverified items in the PR description or local handoff. Keep credentials and customer data out of all evidence.

## Auditor and integration

1. Follow the review criteria in [audit.md](audit.md). Check the actual diff, source parity, permissions, financial behavior, concurrency and test quality. Reproduce critical cases independently. Return **FIX** for blockers.
2. Review one integration at a time. Fetch the latest `main` and check for other people's uncommitted work. Preserve it. If the base advanced, prepare a fresh integration branch from the latest base, replay the reviewed commits in order and resolve shared-file conflicts there. Keep the executor's original branch intact.
3. Verify the combined revision before integration. Use a PR for the updated branch when authorized, or run the full checks locally. Repeat verification after any change, including tracker edits. Record the exact tested SHA and any external checks still outstanding.
4. After **PASS**, merge the pull request with **Squash and merge** once its CI passes on the current revision (D-048, D-049). Never push the commits to `main` by hand, force-push or create a merge commit. If the base moved again, repeat step 2. Confirm the remote SHA and its CI result after pushing. Close any superseded PR only after verifying its changes landed.

For the next assignment, use the normal workflow unless the owner opts in again.
