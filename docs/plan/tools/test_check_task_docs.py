"""Tests of check-task-docs.py (Z14): which PRs are checked and what each kind must carry.

    python3 -m unittest discover -s docs/plan/tools -p 'test_*.py'
"""
import importlib.util
import unittest
from pathlib import Path

spec = importlib.util.spec_from_file_location('check_task_docs', Path(__file__).with_name('check-task-docs.py'))
mod = importlib.util.module_from_spec(spec)
spec.loader.exec_module(mod)

CODE = ['app/Services/X.php', 'docs/reports/R9a.md', 'docs/plan/tasks.toml', 'docs/plan/TASK-LOG.md',
        'docs/plan/HANDOFF.md', 'docs/plan/PROGRESS.md', 'OWNER-TODO.md']
ROWS = {'docs/plan/TASK-LOG.md': ['| 2026-12-02 10:00 | R9a | #300 | something |'],
        'docs/plan/HANDOFF.md': ['| 2026-12-02 10:00 | R9a | #300 | something |']}
DONE = {'id': 'R9a', 'status': 'done', 'pr': 300}


def run(branch='task/R9a-thing', files=CODE, rows=ROWS, entry=DONE, report=True, **kw):
    return mod.check(branch, 'origin/master', kw.pop('pr', 300), files=files,
                     added=lambda p: rows.get(p, []), entry=entry,
                     exists=lambda p: report and p.endswith('R9a.md'), **kw)


class CheckTaskDocs(unittest.TestCase):
    def test_complete_code_pr_passes(self):
        self.assertEqual(run()[0], [])

    def test_not_a_task_branch_draft_or_label_is_not_checked(self):
        for kw in ({'branch': 'docs/a-note'}, {'branch': 'claude/x'}, {'draft': True}, {'skip': True}):
            problems, note = run(files=['app/X.php'], rows={}, entry={}, report=False, **kw)
            self.assertEqual(problems, [], kw)
            self.assertIn('not checked' if 'draft' not in kw else 'draft', note)

    def test_code_pr_without_documents_lists_each_missing_one(self):
        problems, _ = run(files=['app/X.php'], rows={}, entry={'id': 'R9a', 'status': 'todo'}, report=False)
        text = '\n'.join(problems)
        for part in ('docs/reports/R9a.md', 'not «done»', 'no pr number', 'TASK-LOG.md: no new row',
                     'HANDOFF.md: no new row', 'OWNER-TODO.md not updated'):
            self.assertIn(part, text)

    def test_task_missing_from_tracker(self):
        problems, _ = run(entry={})
        self.assertTrue(any('has no task «R9a»' in p for p in problems))

    def test_row_of_another_task_does_not_count(self):
        rows = {p: ['| 2026-12-02 10:00 | R9ab | #301 | x |', '| 2026-12-02 | Z13 | #220 | mentions R9a |']
                for p in ROWS}
        problems, _ = run(rows=rows)
        self.assertEqual(len([p for p in problems if 'no new row' in p]), 2)

    def test_wrong_pr_number_when_this_pr_edits_the_tracker(self):
        problems, _ = run(pr=301)
        self.assertTrue(any('pr = 300, this PR is #301' in p for p in problems))
        # a later PR of an earlier task (tracker not touched) keeps that task's first PR number
        self.assertEqual(run(pr=301, files=[f for f in CODE if f != 'docs/plan/tasks.toml'])[0], [])

    def test_documents_only_pr(self):
        self.assertEqual(run(files=['OWNER-TODO.md', 'docs/reports/R9a.md'])[0], [])
        self.assertEqual(run(files=['docs/plan/TASK-LOG.md', 'docs/OLD-VERSION.md'])[0], [])
        problems, note = run(files=['docs/manual/user/index.md'])
        self.assertIn('documents only', note)
        self.assertEqual(len(problems), 1)

    def test_skills_and_ci_count_as_code(self):
        problems, note = run(files=['.claude/skills/x/SKILL.md'], rows={}, report=False)
        self.assertIn('code and documents', note)
        self.assertTrue(problems)

    def test_ids_of_the_plan(self):
        for branch, tid in (('task/Z14-docs', 'Z14'), ('task/FS04-rules', 'FS04'), ('task/R5z-x', 'R5z'), ('task/R5za-envelope-once', 'R5za'),
                            ('task/P02-wsl-note', 'P02')):
            self.assertTrue(run(branch=branch, files=['OWNER-TODO.md'])[1].startswith(tid))


if __name__ == '__main__':
    unittest.main()
