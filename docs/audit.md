# Audit

For the auditor: any strong AI model that did not build the code. The goal is to find what is wrong, not to confirm what the report says.

Start with: "You are the auditor. Read `docs/audit.md` and audit phase NN."

## How we work

- The executor builds every slice of a phase and pushes straight to `main`. You audit the whole phase after its last slice. The owner chose this over the branch and slice-by-slice rules in `AGENTS.md`.
- Read `AGENTS.md`, the phase file, its handoff reports and `docs/decisions.md` first.
- estatell is read-only, at `../estatell/estatell`. We compare with commit `352deaf75`.
- Work alone in the folder. Tests share one database, so do not run them while the executor is running its own.

**Proof**

- A finding needs a file and line, what goes wrong for a user, and a failing test or exact steps. Anything else is a suspicion: label it so.
- Paste real output. A bare PASS is not an answer.
- Always list what you could not check.

**Fixing**

1. Fix verified findings during the audit. Report the fixes and final verdict to the owner after CI passes.
2. Fix with the smallest change. A bug fix gets a test that fails without it.
3. Run `composer ci:check` and `composer audit`.
4. After any final report or tracker edits, follow **Before every commit and push** in `AGENTS.md`. Commit, push and confirm that GitHub CI passes for your commit.

Ask the owner before you change a price, tax, balance or refund result.

## Order

1. **Scope.** Diff from the last commit before the phase: `git diff <commit>..HEAD`. Is anything missing? Is anything extra?
2. **Run the checks yourself.** Do not trust pasted output.

```bash
vendor/bin/pint --test
vendor/bin/phpstan analyse --memory-limit=1G
php artisan test --compact
composer audit
grep -rniE 'bukku|loyverse|wastays|\bqne|posorder|posoutlet' app config database routes tests
grep -rn 'estatell' app config database routes
```

3. **Read the code** against the list below.
4. **Compare with estatell.** Open the source Action and its tests. Did a rule get lost? Lost rules are the most common porting mistake.
5. **Attack it.** Another property's id, no permission, the same request twice, two users at once, a negative amount, a closed business date.
6. Answer.

## Check

**Blocks the slice**

- [ ] Missing property scope, permission or validation
- [ ] A price, tax, balance or refund that differs from estatell without being flagged
- [ ] A ledger row updated or deleted. An automatic posting with no idempotency key
- [ ] A constraint or lock that estatell has and this does not
- [ ] An open security item for this phase
- [ ] A float used for money
- [ ] Cut-list code
- [ ] A failing, skipped or weakened test
- [ ] Anything changed in `resources/js` or `resources/css`
- [ ] A package that is not approved

**Must fix, small**

- [ ] File over 300 lines, or a split that only moved the mess
- [ ] Wrong module direction
- [ ] N+1 query, missing index
- [ ] Dead code, unused columns, duplicate helpers
- [ ] `app()` in business code, logic in a controller or model
- [ ] Frontend contract missing from the report

## Bugs we keep finding

Try these in every phase.

- **An error page instead of an answer.** Send `abc` and `99999999999999999999` as an id, a list where text belongs, and `1e99999999` as a number. Expect 404 or a field error, never 500.
- **A database rule that does not match its enum.** A case the form allows but a CHECK constraint refuses.
- **A missing lock.** Two people save related settings at once, and one uses an old value.
- **Missing data that reads as zero.** Something was not loaded, so a charge silently becomes free.
- **Queries that grow.** More rows on a page must not mean more queries.

## Answer format

```text
Phase NN: PASS | FIX

Blocks:
1. path/to/File.php:42 - what is wrong, what happens because of it, what to do

Small:
1. ...

Checked: what was run and read
Not checked: what was not, and why
```

PASS needs zero blocks. Small items may move to the next phase only if listed here by the auditor.

On PASS, update the status in `docs/README.md`. Commit message: what changed, in plain words, without phase numbers. A pull request merges with **Squash and merge** only after its CI passes (D-048, D-049). One commit per pull request, no merge commits.

## Writing the next phase prompt

The owner pastes your prompt into the executor, so it must stand alone. Read the phase file and the estatell source first, then include:

1. The files to read, and that estatell is read-only.
2. Each slice: what to build, the rules to keep from estatell, what to leave out, and the traps you found.
3. The tests each slice must have, with the bugs above.
4. These overrides of `AGENTS.md`: build every slice in order without waiting for an audit, one commit per slice, push straight to `main`.
5. After writing the handoff, run `npm run check` and `composer lint:check`. Fix failures, stage corrections and rerun both before committing. Repeat both checks on the committed version before pushing. Check the latest GitHub run once and fix failures. Wait for CI only after the last slice.
6. Backend only. No `resources/js` or `resources/css`. No phase or slice numbers in commit messages.

Give the prompt in chat. Do not commit it.
