#!/usr/bin/env python3
"""Check that a task's PR carries its documents (Z14, owner 2026-12-02).

The working rules (CLAUDE.md, workflow step 5; the close-task skill) ask every task's PR to update the report, the
tracker, the task log, HANDOFF and OWNER-TODO, so that master is current after each merge. This check makes that a
rule CI enforces instead of one a session may forget.

    python3 docs/plan/tools/check-task-docs.py --branch task/<ID>-<slug> --base origin/master [--pr N] [--draft] [--skip]

Which PRs and what is checked:
- branches not named task/<ID>-<slug>, draft PRs and PRs labelled skip-docs-check: nothing (a line says why);
- a PR that changes anything outside docs/ and OWNER-TODO.md (code, tests, CI, skills): the full set —
  docs/reports/<ID>.md exists, tasks.toml has the task with status «done» and a pr number, and the PR changes
  TASK-LOG.md and HANDOFF.md with a row for <ID>, and OWNER-TODO.md;
- a PR of documents only (a note, a step ticked off, a batch summary): OWNER-TODO.md or the task log changes.
Exit 0 = fine, 1 = something missing (listed), 2 = wrong use.
"""
import argparse
import re
import subprocess
import sys
import tomllib
from pathlib import Path

ROOT = Path(__file__).resolve().parents[3]
DOC_ONLY = re.compile(r'^(docs/|OWNER-TODO\.md$)')


def git(*args):
    return subprocess.run(['git', *args], cwd=ROOT, check=True, capture_output=True, text=True).stdout


HEAD = 'HEAD'


def changed_files(base):
    return [f for f in git('diff', '--name-only', f'{base}...{HEAD}').splitlines() if f]


def added_lines(base, path):
    out = git('diff', '--unified=0', f'{base}...{HEAD}', '--', path)
    return [line[1:] for line in out.splitlines() if line.startswith('+') and not line.startswith('+++')]


def task_entry(task_id):
    data = tomllib.loads(git('show', f'{HEAD}:docs/plan/tasks.toml'))
    tasks = data.get('task') or data.get('tasks') or []
    if isinstance(tasks, dict):
        tasks = [dict(id=k, **v) for k, v in tasks.items()]
    return next((t for t in tasks if t.get('id') == task_id), None)


def check(branch, base, pr=None, draft=False, skip=False, files=None, added=None, entry=None, exists=None):
    """Returns (problems, note). The keyword arguments after `skip` replace git / the file system in tests."""
    # R5za: two letters once an area's 26 are used up (R5z → R5za)
    m = re.match(r'^task/([A-Za-z]+[0-9]+[a-z]{0,2})-', branch)
    if not m:
        return [], f'not a task branch ({branch}): not checked'
    if draft:
        return [], 'draft PR: checked when it is marked ready'
    if skip:
        return [], 'label skip-docs-check: not checked (the PR says why)'
    tid = m.group(1)
    files = changed_files(base) if files is None else files
    added = added if added is not None else (lambda p: added_lines(base, p))
    exists = exists or (lambda p: subprocess.run(['git', 'cat-file', '-e', f'{HEAD}:{p}'], cwd=ROOT).returncode == 0)
    row = re.compile(rf'^\|[^|]*\|\s*{re.escape(tid)}\b[^|]*\|')
    problems = []

    if all(DOC_ONLY.match(f) for f in files):
        if 'OWNER-TODO.md' not in files and 'docs/plan/TASK-LOG.md' not in files:
            problems.append('a documents-only PR of a task updates OWNER-TODO.md (Last update) or the task log')
        return problems, f'{tid}: documents only'

    if not exists(f'docs/reports/{tid}.md'):
        problems.append(f'no report docs/reports/{tid}.md')
    entry = task_entry(tid) if entry is None else entry
    if not entry:
        problems.append(f'docs/plan/tasks.toml has no task «{tid}»')
    else:
        if entry.get('status') != 'done':
            problems.append(f'tasks.toml: {tid} has status «{entry.get("status")}», not «done»')
        if not entry.get('pr'):
            problems.append(f'tasks.toml: {tid} has no pr number')
        elif pr and int(entry['pr']) != int(pr) and 'docs/plan/tasks.toml' in files:
            problems.append(f'tasks.toml: {tid} has pr = {entry["pr"]}, this PR is #{pr}')
    for path in ('docs/plan/TASK-LOG.md', 'docs/plan/HANDOFF.md'):
        if not any(row.match(line) for line in added(path)):
            problems.append(f'{path}: no new row for {tid}')
    if 'OWNER-TODO.md' not in files:
        problems.append('OWNER-TODO.md not updated (at least its Last update line)')
    return problems, f'{tid}: code and documents'


def main():
    ap = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    ap.add_argument('--branch', required=True)
    ap.add_argument('--base', default='origin/master')
    ap.add_argument('--pr')
    ap.add_argument('--draft', action='store_true')
    ap.add_argument('--skip', action='store_true')
    ap.add_argument('--head', default='HEAD', help='the PR\'s commit (default: the checkout)')
    a = ap.parse_args()
    global HEAD
    HEAD = a.head
    problems, note = check(a.branch, a.base, a.pr, a.draft, a.skip)
    print(note)
    for p in problems:
        print(f'MISSING: {p}')
    if problems:
        print('\nThe close-task skill (.claude/skills/close-task/SKILL.md) lists each step. An exception: the label '
              'skip-docs-check, with the reason in the PR.')
    return 1 if problems else 0


if __name__ == '__main__':
    sys.exit(main())
