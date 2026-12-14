import { execFileSync } from 'node:child_process';
import { lstatSync } from 'node:fs';
import { join } from 'node:path';

const cutoff = Date.now() - 30 * 60 * 1000;

function git(cwd, ...args) {
    return execFileSync('git', ['--no-optional-locks', ...args], {
        cwd,
        encoding: 'utf8',
        stdio: ['ignore', 'pipe', 'pipe'],
    });
}

function hasRecentEdits(root) {
    const status = git(
        root,
        'status',
        '--porcelain=v1',
        '-z',
        '--no-renames',
        '--untracked-files=all',
        '--ignore-submodules=all',
    );
    return status.split('\0').some((entry) => {
        if (!entry) return false;
        const file = lstatSync(join(root, entry.slice(3)), {
            throwIfNoEntry: false,
        });
        return file !== undefined && file.mtimeMs >= cutoff;
    });
}

const current = git(process.cwd(), 'rev-parse', '--show-toplevel').trimEnd();
const records = git(current, 'worktree', 'list', '--porcelain', '-z');
const candidates = [];
let skipped = 0;

for (const record of records.split('\0\0')) {
    if (!record) continue;
    const [location, ...fields] = record.split('\0');
    const root = location.slice('worktree '.length);
    if (
        root === current ||
        fields.includes('bare') ||
        fields.some((field) => field.startsWith('prunable'))
    )
        continue;

    try {
        if (!hasRecentEdits(root)) continue;
        const branch = fields.find((field) =>
            field.startsWith('branch refs/heads/'),
        );
        candidates.push(
            branch ? branch.slice('branch refs/heads/'.length) : root,
        );
    } catch {
        skipped++;
    }
}

if (candidates.length) {
    console.log('Recent edits in other worktrees:', JSON.stringify(candidates));
    console.log(
        'If the tasks are independent, offer docs/parallel-workflow.md. Default to normal unless the owner opts in.',
    );
} else {
    console.log('No recent edits detected in the other worktrees checked.');
}
if (skipped) console.warn('Unable to inspect worktrees:', skipped);
