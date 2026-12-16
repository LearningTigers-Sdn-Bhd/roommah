# Git and pull requests

Moved out of `AGENTS.md` so agents load it only when they branch, commit or merge. The rules are the same (D-048, D-050).

## Commit messages

[Conventional Commits](https://www.conventionalcommits.org/en/v1.0.0/), checked by `.githooks/commit-msg`.

```text
<type>(<scope>): <summary>

<body: what changed for users and why>
```

- **Types:** `feat`, `fix`, `refactor`, `perf`, `test`, `docs`, `style`, `build`, `ci`, `chore`, `revert`.
- **Scope:** the module in kebab case, such as `folio` or `night-audit`. Leave it out when there is no single area.
- **Summary:** imperative, lower case, no full stop, 72 characters or fewer.
- **Never mention phase or slice numbers.** Write `feat(folio): add refunds`, not `feat: finish phase 10`.
- One logical change per commit. A body is required for anything bigger than a small fix.
- Gemini agents do not add a `Co-Authored-By` line.

## How a change reaches `main` (D-048)

| Change                                                                                                                                        | How                                         |
| --------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------- |
| **Big:** a new feature, a frontend wave or slice, a big fix, a migration, money or tax logic, sign-in, permissions or security, a new package | Branch, pull request, CI passes, then merge |
| **Small, owner only:** docs, a typo, a config tweak, a small fix in one to three files with no migration                                      | Commit and push straight to `main`          |
| **Any change by another contributor**, big or small                                                                                           | Branch and pull request, always             |

When in doubt, treat it as big.

1. Branch from the latest `main`: `<type>/<kebab-summary>`, such as `feat/folio-refunds` or `fix/night-audit-cursor`.
2. Run the checks under **Before every commit and push** below, then push the branch.
3. Open a pull request to `main` with `gh pr create`. Fill in [the template](../.github/pull_request_template.md): what changed, why, how it was tested and what was not checked. Keep it short.
4. Wait until every CI check passes. Fix failures on the branch. A red or missing check blocks the merge.
5. Merge with **Create a merge commit**: `gh pr merge <number> --merge --delete-branch`. Every commit of the branch appears on `main`, followed by GitHub's `Merge pull request #N` commit, so each one must be clean and follow Conventional Commits. A whole pull request reverts with `git revert -m 1 <merge-hash>`. Never use Squash and merge or Rebase and merge, and never push the branch's commits to `main` by hand.
6. **Delete the branch after a successful merge**, on GitHub and locally. `--delete-branch` does the remote one; run `git branch -d <branch>` for the local one. Never delete a branch before its pull request is merged.

Never force-push `main`. Never commit secrets or guest data.

## Before every commit and push

Run these checks **after the last edit**, including handoff reports, audit notes and tracker updates. They apply to documentation-only commits too.

1. Run `npm run check` (Vite+ formatting and lint) and `composer lint:check` (Laravel Pint).
2. If either fails, fix the affected files with `npm run check:fix -- <paths>` or `vendor/bin/pint <paths>`. Fix remaining errors manually. Keep unrelated edits out of the commit.
3. Review the diff, stage the intended fixes and rerun both checks. Do not commit until both pass. Any later edit requires another check.
4. Before pushing, run both checks again on the committed version. If a check fails, commit the correction and recheck before pushing. Uncommitted fixes do not reach CI.
