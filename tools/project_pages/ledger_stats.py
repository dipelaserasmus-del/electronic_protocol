#!/usr/bin/env python3
"""W08: measure the Ship of Theseus Ledger's figures from git, so the page can be brought up to date in any session.

    python3 tools/project_pages/ledger_stats.py [--out ledger.json] [--prs N]

Prints (or writes) one JSON object; the refresh-project-pages skill copies its figures into pages/theseus.html and
pages/theseus.el.html (the data constants and the prose numbers). Takes a few minutes: it runs `git blame` on every file.

Method (also stated on the page):
  - A line is original when `git blame -w` says it was last written before the rebuild began (10 November 2026,
    Athens time). ORIGINAL (2f06ea6, 9 January 2025) is the original repository's last commit, the «before» column.
  - Counted lines: tracked text files outside docs/ and the excluded paths below; not blank, not only brackets /
    braces / punctuation, not a comment-only line. 1 plank = 100 counted lines.
  - Stock Laravel: files that came with the Laravel skeleton (LARAVEL_STOCK) are left out of the «own code» share.
"""
import argparse
import collections
import datetime
import json
import os
import re
import subprocess
import sys
import tomllib
import zoneinfo

ORIGINAL = '2f06ea6'
REBUILD_START = datetime.date(2026, 11, 10)
ATHENS = zoneinfo.ZoneInfo('Europe/Athens')
EXCLUDE = re.compile(r'^(docs/|public/(build|manual|vendor)/|vendor/|node_modules/|storage/|bootstrap/cache/)'
                     r'|\.(lock|png|jpe?g|gif|webp|ico|pdf|docx?|xlsx?|zip|gz|woff2?|ttf|eot|svg|map|min\.js|min\.css)$'
                     r'|(^|/)(package-lock\.json|composer\.lock)$')
LARAVEL_STOCK = re.compile(r'^(config/|app/(Http/Kernel|Console/Kernel|Exceptions/Handler|Providers/)'
                           r'|artisan$|server\.php$|public/index\.php$|bootstrap/app\.php$|webpack\.mix\.js$'
                           r'|database/migrations/2014_|tests/(TestCase|CreatesApplication)\.php$)')
HANDWRITTEN_SKIP = re.compile(r'^(public/(build|manual|vendor|css|js)/|vendor/|node_modules/)'
                              r'|(^|/)(package-lock\.json|composer\.lock|yarn\.lock)$|\.(min\.js|min\.css|map|svg)$')
TRIVIAL = re.compile(r'^[\s{}()\[\];,<>/?*-]*$')
COMMENT = re.compile(r'^\s*(//|#(?!\[)|/\*|\*|\*/|<!--|\{\{--)')
KINDS = [  # (label, test on the path) for the original lines that are left; first match wins
    ('DB schema', re.compile(r'^database/migrations/')),
    ('Seed data', re.compile(r'^database/')),
    ('Greek strings', re.compile(r'^(resources/)?lang/')),
    ('Build, Docker', re.compile(r'(Dockerfile|docker|\.ya?ml$|package\.json|composer\.json|webpack|vite|\.sh$)')),
    ('README', re.compile(r'(^|/)README')),
    ('Laravel boilerplate', LARAVEL_STOCK),
    ('Original product code', re.compile(r'.')),
]


def git(*args):
    return subprocess.run(['git', *args], capture_output=True, text=True, check=True).stdout


def counted(line):
    return line.strip() and not TRIVIAL.match(line) and not COMMENT.match(line)


def is_text(path):
    try:
        with open(path, 'rb') as f:
            return b'\0' not in f.read(8000)
    except OSError:
        return False


def blame(path, original):
    """[(is_original, author_year)] for each counted line of the file at HEAD."""
    out = git('blame', '-w', '--line-porcelain', 'HEAD', '--', path)
    res, meta, sha = [], {}, None
    for line in out.splitlines():
        if re.match(r'^[0-9a-f]{40} ', line):
            sha = line[:40]
        elif line.startswith('author-time '):
            meta[sha] = int(line.split()[1])
        elif line.startswith('\t'):
            if counted(line[1:]):
                year = datetime.datetime.fromtimestamp(meta.get(sha, 0), ATHENS).year
                res.append((sha in original, year))
    return res


def lines_at(rev, pattern, skip=None):
    """Raw line count (as `wc -l`) of the text files matching pattern at rev."""
    files = [f for f in git('ls-tree', '-r', '--name-only', rev).splitlines()
             if re.search(pattern, f) and not (skip and skip.search(f))]
    total = 0
    for f in files:
        try:
            body = subprocess.run(['git', 'show', '%s:%s' % (rev, f)], capture_output=True, check=True).stdout
        except subprocess.CalledProcessError:
            continue
        if b'\0' not in body[:8000]:
            total += body.count(b'\n')
    return total, len(files)


def main(argv=None):
    ap = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    ap.add_argument('--out')
    ap.add_argument('--prs', type=int, help='number of the newest pull request (from the GitHub API)')
    a = ap.parse_args(argv)
    os.chdir(git('rev-parse', '--show-toplevel').strip())

    start = datetime.datetime.combine(REBUILD_START, datetime.time(), ATHENS).timestamp()
    original = {sha for sha, ts in (l.split() for l in git('log', '--all', '--format=%H %ct').splitlines())
                if int(ts) < start}
    head = git('rev-parse', '--short=7', 'HEAD').strip()
    head_date = git('log', '-1', '--format=%cI', 'HEAD').strip()
    files = [f for f in git('ls-files').splitlines() if not EXCLUDE.search(f) and is_text(f)]

    own = old = own_nostock = old_nostock = 0
    years = collections.Counter()
    kinds = collections.Counter()
    left = collections.Counter()
    for f in files:
        rows = blame(f, original)
        stock = bool(LARAVEL_STOCK.search(f))
        for is_old, year in rows:
            own += 1
            if not stock:
                own_nostock += 1
            if is_old:
                old += 1
                years[year] += 1
                kinds[next(k for k, rx in KINDS if rx.search(f))] += 1
                if not stock:
                    old_nostock += 1
                    top = f.split('/')[0] + '/' if '/' in f else 'other'
                    left[top] += 1

    # Commits of the rebuild per Athens day, and per weekday × hour (1 = Monday).
    days = collections.Counter()
    grid = collections.Counter()
    for ts in git('log', '--since=%s' % REBUILD_START.isoformat(), '--format=%ct').split():
        t = datetime.datetime.fromtimestamp(int(ts), ATHENS)
        if t.date() >= REBUILD_START:
            days[t.date().isoformat()] += 1
            grid[(t.isoweekday(), t.hour)] += 1
    first, last = REBUILD_START, max((datetime.date.fromisoformat(d) for d in days), default=REBUILD_START)
    day_list = [days[(first + datetime.timedelta(n)).isoformat()] for n in range((last - first).days + 1)]

    tasks = tomllib.load(open('docs/plan/tasks.toml', 'rb')).get('tasks', [])
    phases = collections.Counter(t.get('phase', '?') for t in tasks if t.get('status') == 'done')

    def count(rx, rev='HEAD'):
        return sum(1 for f in git('ls-tree', '-r', '--name-only', rev).splitlines() if re.search(rx, f))

    php_app = lines_at('HEAD', r'^app/.*\.php$')[0]
    php_app_orig = lines_at(ORIGINAL, r'^app/.*\.php$')[0]
    tests = lines_at('HEAD', r'^tests/.*\.php$')[0]
    tests_orig = lines_at(ORIGINAL, r'^tests/.*\.php$')[0]
    test_methods = len(re.findall(r'(public function test\w*\(|#\[Test\])', git('grep', '-h', '-E',
                       r'public function test|#\[Test\]', 'HEAD', '--', 'tests')))
    e2e = len(re.findall(r"^\s*test\(", git('grep', '-h', '-E', r'^\s*test\(', 'HEAD', '--', 'e2e/tests'), re.M))
    words = 0
    md_files = [f for f in git('ls-files', '*.md').splitlines()]
    for f in md_files:
        try:
            words += len(open(f, encoding='utf-8').read().split())
        except OSError:
            pass
    ctrl = 'app/Http/Controllers/ProtocolController.php'

    def flen(rev, path):
        try:
            return len(git('show', '%s:%s' % (rev, path)).splitlines())
        except subprocess.CalledProcessError:
            return 0

    report = {
        'head': head, 'head_date': head_date, 'original': ORIGINAL,
        'planks': round(own / 100), 'old_planks': round(old / 100),
        'lines': {'own': own, 'original_left': old, 'share_original': round(100 * old / own, 1) if own else 0,
                  'own_without_stock': own_nostock, 'original_without_stock': old_nostock,
                  'share_without_stock': round(100 * old_nostock / own_nostock, 1) if own_nostock else 0},
        'original_by_year': dict(sorted(years.items())),
        'original_by_kind': dict(kinds.most_common()),
        'original_left_by_folder': dict(left.most_common()),
        'commits_per_day_from': REBUILD_START.isoformat(), 'commits_per_day': day_list,
        'commit_grid_raw': ' '.join('%d:%02d:%d' % (d, h, n) for (d, h), n in sorted(grid.items())),
        'done_tasks_by_phase': dict(sorted(phases.items())),
        'compare': {
            'hand_written_lines': [lines_at(ORIGINAL, r'.', HANDWRITTEN_SKIP)[0], lines_at('HEAD', r'.', HANDWRITTEN_SKIP)[0]],
            'files_in_repo': [count(r'.', ORIGINAL), count(r'.')],
            'php_lines_in_app': [php_app_orig, php_app],
            'blade_views': [count(r'\.blade\.php$', ORIGINAL), count(r'\.blade\.php$')],
            'phpunit_test_lines': [tests_orig, tests],
            'test_methods': test_methods,
            'browser_tests': e2e,
            'markdown_files': [count(r'\.md$', ORIGINAL), len(md_files)],
            'markdown_words': words,
            'evidence_reports': count(r'^docs/reports/[^/]+\.md$'),
            'screenshots': count(r'^docs/reports/img/.*\.(png|jpe?g)$'),
            'ci_workflows': count(r'^\.github/workflows/.*\.ya?ml$'),
            'protocol_controller_lines': [flen(ORIGINAL, ctrl), flen('HEAD', ctrl)],
            'pull_requests': a.prs,
        },
    }
    text = json.dumps(report, ensure_ascii=False, indent=1)
    if a.out:
        open(a.out, 'w', encoding='utf-8').write(text + '\n')
    print(text)


if __name__ == '__main__':
    sys.exit(main())
