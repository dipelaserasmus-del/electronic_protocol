#!/usr/bin/env python3
"""W08: the project-page tools (PR Log page builder, ledger line rules). Run: python3 tests/project_pages/test_project_pages.py -v"""
import os
import sys
import unittest

sys.path.insert(0, os.path.join(os.path.dirname(__file__), '..', '..', 'tools', 'project_pages'))
import ledger_stats  # noqa: E402
import prlog_page  # noqa: E402

DOC = """# GitHub PR Log

Nov 16, 2026 · @someone.private

*Last updated: Sun 13 Dec 2026, 07:14 (Athens time)*

Intro paragraph.

## Project progress

&#91;embedded content: chart\\]

All 3 planned tasks are done.

## Working hours

&#91;embedded content: heatmap\\]

## Fri 13 Nov 2026

Work in [electronic\\_protocol](https://github.com/o/r) touched *two* PRs.

| PR | Time | Activity |
| --- | --- | --- |
| [#18](https://github.com/o/r/pull/18) S04: stop tracking .env, clear `APP_KEY` | 14:56 | Opened. Codex: 1 **P1** |
| GitHub account | 08:48 | GitHub sent a sudo verification code |

**Needs attention** (at the time)

- [ ] **#18 (P1):** the key-rotation steps don't refresh
  the config cache.
- [ ] **Account:** approve or decline the app's permission request.

## Thu 12 Nov 2026

**Needs attention:** nothing.
"""


class PrLogPage(unittest.TestCase):
    def setUp(self):
        self.page, self.days, self.dropped = prlog_page.build(DOC, 'en', '13 Dec 2026, 14:00')

    def test_days_only_charts_and_byline_left_out(self):
        self.assertEqual(self.days, 2)
        self.assertNotIn('someone.private', self.page)
        self.assertNotIn('Last updated', self.page)
        self.assertNotIn('embedded content', self.page)
        self.assertNotIn('planned tasks', self.page)

    def test_account_rows_and_items_left_out(self):
        self.assertEqual(self.dropped, 2)
        self.assertNotIn('sudo', self.page)
        self.assertNotIn('permission request', self.page)

    def test_markdown_subset(self):
        self.assertIn('<a href="https://github.com/o/r/pull/18">#18</a>', self.page)
        self.assertIn('<code>APP_KEY</code>', self.page)
        self.assertIn('electronic_protocol</a>', self.page)
        self.assertIn('<em>two</em>', self.page)
        self.assertIn('<b>P1</b>', self.page)
        self.assertIn("the key-rotation steps don't refresh the config cache.", self.page)
        self.assertIn('<td>14:56</td>', self.page)

    def test_languages_link_each_other(self):
        self.assertIn('href="prlog.el.html" lang="el"', self.page)
        el, _, _ = prlog_page.build(DOC, 'el', '13 Δεκ 2026, 14:00')
        self.assertIn('<html lang="el">', el)
        self.assertIn('href="prlog.html" lang="en"', el)

    def test_markup_in_text_is_escaped(self):
        page, _, _ = prlog_page.build(DOC.replace('touched *two* PRs', 'touched <script>x</script>'), 'en', 'now')
        self.assertNotIn('<script>x', page)


class LedgerRules(unittest.TestCase):
    def test_counted_lines(self):
        for line in ['', '   ', '}', '});', '// note', '# note', ' * doc', '<!-- c -->', '{{-- c --}}']:
            self.assertFalse(ledger_stats.counted(line), repr(line))
        for line in ['$x = 1;', 'return view("a");', '#[Test]', '<div class="a">']:
            self.assertTrue(ledger_stats.counted(line), repr(line))

    def test_excluded_paths(self):
        for path in ['docs/a.md', 'composer.lock', 'public/build/app.js', 'x.png', 'vendor/a.php']:
            self.assertTrue(ledger_stats.EXCLUDE.search(path), path)
        self.assertFalse(ledger_stats.EXCLUDE.search('app/Models/Protocol.php'))


if __name__ == '__main__':
    unittest.main()
