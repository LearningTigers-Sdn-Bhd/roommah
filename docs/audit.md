# Audit

For the auditor. The goal is to find what is wrong, not to confirm what the report says.

## Order

1. **Scope.** Read the phase slice and the handoff report. Diff the branch: `git diff main...<branch>`. Is anything missing? Is anything extra?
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

## Answer format

```text
Phase NN slice N: PASS | FIX

Blocks:
1. path/to/File.php:42 - what is wrong, what happens because of it, what to do

Small:
1. ...

Checked: what was run and read
Not checked: what was not, and why
```

PASS needs zero blocks. Small items may move to the next slice only if listed here by the auditor.

On PASS, update the status in `docs/README.md`. Commit message: what changed, in plain words, without phase numbers. Linear history, no merge commits.
