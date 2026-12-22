#!/usr/bin/env python3
"""W08: measure the Ship of Theseus Ledger's figures from git, so the page can be brought up to date in any session.

    python3 tools/project_pages/ledger_stats.py [--out ledger.json] [--prs N] [--stock-cache DIR] [--refresh-stock]

Prints (or writes) one JSON object; the refresh-project-pages skill copies its figures into pages/theseus.html and
pages/theseus.el.html (the data constants and the prose numbers). `git blame` of every file takes about half a minute;
the first run also builds the stock-Laravel line list (a few minutes, cached in --stock-cache).

Method (the one stated on the page; calibrated on 2026-12-13 against the page as first published, master 8507005):
  - A line is original when `git blame -w` says it was last written before the rebuild began (10 November 2026,
    Athens time). ORIGINAL (2f06ea6, 9 January 2025) is the original repository's last commit, the «before» column.
  - Code only (EXCLUDE): no docs or other Markdown, README, LICENSE, NOTICE, lock files, generated or binary files,
    test e-mails, SVG, text and example files, dotfiles; and of each file only the lines that are not blank, not only
    brackets / braces / punctuation and not comment-only.
  - Stock Laravel: a counted line whose text (trimmed) appears in a file of the same name in any Laravel skeleton
    5.x-13.x (laravel/laravel), the framework's published config, language files and views (laravel/framework) or
    the laravel/ui auth stubs. The hull and the headline share leave these lines out: 1 plank = 100 counted lines
    that are not stock.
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
BINARY = r'\.(png|jpe?g|gif|webp|ico|pdf|docx?|xlsx?|odt|zip|gz|woff2?|ttf|eot|map|min\.js|min\.css)$'
LOCKS = r'(^|/)(package-lock\.json|composer\.lock|yarn\.lock)$|\.lock$'
# Files whose lines are not counted as code at all.
EXCLUDE = re.compile(r'^(docs/|public/(build|manual|vendor|css|js|fonts|img|images)/|vendor/|node_modules/|storage/|bootstrap/cache/)'
                     r'|\.md$|(^|/)(LICENSE|NOTICE)$|_ide_helper(_models)?\.php$|\.phpstorm\.meta\.php$'
                     r'|\.(eml|svg|txt|example|testing)$|(^|/)\.(gitignore|gitattributes|dockerignore|editorconfig)$'
                     r'|' + BINARY + '|' + LOCKS)
# «Hand-written lines» in the then-and-now table: every text line except build output, vendored and generated files.
HANDWRITTEN_SKIP = re.compile(r'^(public/(build|manual|vendor|css|js|fonts|img|images)/|vendor/|node_modules/)'
                              r'|_ide_helper|\.(svg|map|eml)$|' + LOCKS)
TRIVIAL = re.compile(r'^[\s{}()\[\];,<>/?*-]*$')
COMMENT = re.compile(r'^\s*(//|#(?!\[)|/\*|\*|\*/|<!--|\{\{--)')
PACKAGE_CONFIG = ('config/ide-helper.php', 'config/imap.php')  # two packages' published config («also left out»)
SEED_FILES = ('database/seeders/KeepvaluesTableSeeder.php', 'database/seeders/DatabaseSeeder.php')
BUILD = re.compile(r'(Dockerfile|docker|composer\.json|package\.json|webpack\.mix|vite\.config|\.sh$|\.ya?ml$'
                   r'|\.env\.example$|phpunit\.xml$)')
# Where Laravel's own files come from: (repository, version tags, paths inside it).
STOCK_SOURCES = [
    ('laravel', r'^v(5|6|7|8|9|1[0-3])\.', r'.'),
    ('ui', r'^v', r'stubs/'),
    ('framework', r'^v(5|6|7|8|9|1[0-3])\.', r'(^config/|/resources/views/|^src/Illuminate/Translation/lang/)'),
]


def git(*args, cwd=None):
    return subprocess.run(['git', *args], capture_output=True, text=True, check=True, cwd=cwd).stdout


def counted(line):
    return bool(line.strip()) and not TRIVIAL.match(line) and not COMMENT.match(line)


def is_stock(path, line, stock):
    """True when the trimmed line appears in a Laravel file of the same name."""
    return line.strip() in stock.get(os.path.basename(path), ())


def kind(path, stock_line):
    """The kind of a surviving original line (raw lines, blank ones included) for the «dock, not deck» chart."""
    if re.search(r'(^|/)README', path):
        return 'README'
    if path.startswith('database/migrations/'):
        return 'DB schema'
    if path.startswith('database/seed'):
        return 'Seed data'
    if re.search(r'(^|/)lang/el/', path):
        return 'Greek strings'
    if BUILD.search(path):
        return 'Build, Docker'
    return 'Laravel boilerplate' if stock_line else 'Original product code'


def folder(path):
    """Where a surviving original line of own code is, as the page groups it."""
    if path.startswith('database/'):
        return 'database/'
    if path.endswith('.blade.php'):
        return 'Views'
    if path.startswith('app/'):
        return 'app/'
    if path.startswith('config/'):
        return 'config/'
    if re.search(r'(^|/)lang/', path):
        return 'Greek strings'
    return 'Build, other'


def tag_key(t):
    return tuple(int(x) for x in t[1:].split('.'))


def release_tags(tags):
    """The first and the last release of each major version (of each minor version for 5.x)."""
    first, last = {}, {}
    for t in sorted(tags, key=tag_key):
        p = t.split('.')
        series = p[0] + ('.' + p[1] if p[0] == 'v5' else '')
        first.setdefault(series, t)
        last[series] = t
    return sorted(set(first.values()) | set(last.values()), key=tag_key)


def build_stock(cache):
    """{file name: [trimmed lines]} of Laravel's own files, from blob-less clones kept in cache."""
    out = {}
    os.makedirs(cache, exist_ok=True)
    for repo, tags_rx, path_rx in STOCK_SOURCES:
        bare = os.path.join(cache, repo + '.git')
        if not os.path.isdir(bare):
            subprocess.run(['git', 'clone', '-q', '--bare', '--filter=blob:none',
                            'https://github.com/laravel/%s.git' % repo, bare], check=True)
        tags = [t for t in git('tag', cwd=bare).split() if re.match(r'^v\d+\.\d+\.\d+$', t) and re.match(tags_rx, t)]
        want = {}
        for t in release_tags(tags):
            for row in git('ls-tree', '-r', t, cwd=bare).splitlines():
                meta, p = row.split('\t', 1)
                _, typ, oid = meta.split()
                if typ == 'blob' and re.search(path_rx, p) and not re.search(BINARY + r'|\.svg$|' + LOCKS, p):
                    want.setdefault(oid, os.path.basename(p))
        oids = list(want)
        subprocess.run(['git', 'fetch', '-q', '--no-tags', 'origin', *oids], cwd=bare, capture_output=True)
        data = subprocess.run(['git', 'cat-file', '--batch'], cwd=bare, input=('\n'.join(oids) + '\n').encode(),
                              capture_output=True, check=True).stdout
        i = 0
        for oid in oids:
            end = data.index(b'\n', i)
            size = int(data[i:end].split()[2])
            body = data[end + 1:end + 1 + size]
            i = end + 2 + size
            if b'\0' not in body[:8000]:
                out.setdefault(want[oid], set()).update(
                    l.strip() for l in body.decode('utf-8', 'replace').splitlines() if l.strip())
    return {k: sorted(v) for k, v in out.items()}


def load_stock(cache, refresh=False):
    path = os.path.join(cache, 'stock-lines.json')
    if refresh or not os.path.exists(path):
        json.dump(build_stock(cache), open(path, 'w', encoding='utf-8'), ensure_ascii=False)
    return {k: set(v) for k, v in json.load(open(path, encoding='utf-8')).items()}


def is_text_blob(body):
    return b'\0' not in body[:8000]


def blame(path, original):
    """[(is_original, line)] for every line of the file at HEAD."""
    out = git('blame', '-w', '--line-porcelain', 'HEAD', '--', path)
    res, sha = [], None
    for line in out.splitlines():
        if re.match(r'^[0-9a-f]{40} ', line):
            sha = line[:40]
        elif line.startswith('\t'):
            res.append((sha in original, line[1:]))
    return res


def show(rev, path):
    try:
        return subprocess.run(['git', 'show', '%s:%s' % (rev, path)], capture_output=True, check=True).stdout
    except subprocess.CalledProcessError:
        return b''


def tree(rev):
    return {r.split('\t', 1)[1]: r.split()[2] for r in git('ls-tree', '-r', rev).splitlines()}


def raw_lines(rev, skip=None, pattern=r'.'):
    total = 0
    for f in tree(rev):
        if re.search(pattern, f) and not (skip and skip.search(f)):
            body = show(rev, f)
            if is_text_blob(body):
                total += body.count(b'\n')
    return total


def pct(a, b):
    return round(100 * a / b, 1) if b else 0


def tally(files, stock):
    """Count today's lines. files: {path: [(is_original, line)]}. Pure, so the tests can feed it."""
    c = collections.Counter()
    kinds, left = collections.Counter(), collections.Counter()
    for f, rows in files.items():
        names = stock.get(os.path.basename(f), ())
        prev_stock = bool(names)  # a blank line goes with the line above it
        excluded = bool(EXCLUDE.search(f))
        for is_old, line in rows:
            st = line.strip() in names if line.strip() else prev_stock
            if line.strip():
                prev_stock = st
            if is_old:
                c['old_raw'] += 1
                kinds[kind(f, st)] += 1
                c['ctrl_old'] += f == 'app/Http/Controllers/ProtocolController.php'
                c['readme_old'] += f == 'README.md'
            if excluded or not counted(line):
                continue
            c['old' if is_old else 'new'] += 1
            if st:
                continue
            if f.startswith('app/'):
                c['app_ns'] += 1
                c['app_old'] += is_old
            if is_old:
                c['old_ns'] += 1
                left[folder(f)] += 1
                c['pkg_old'] += f in PACKAGE_CONFIG
                c['seed_two'] += f in SEED_FILES
            else:
                c['new_ns'] += 1
    return c, kinds, left


def measure(stock, prs=None):
    start = datetime.datetime.combine(REBUILD_START, datetime.time(), ATHENS).timestamp()
    log = [l.split() for l in git('log', '--format=%H %at', 'HEAD').splitlines()]  # author time, as the page
    original = {sha for sha, ts in log if int(ts) < start}
    head_tree = tree('HEAD')

    files = {}
    for f in git('ls-files').splitlines():
        if re.search(LOCKS, f):
            continue
        try:
            with open(f, 'rb') as fh:
                if not is_text_blob(fh.read(8000)):
                    continue
        except OSError:
            continue
        files[f] = blame(f, original)
    c, kinds, left = tally(files, stock)

    # The original author's own code at ORIGINAL, by the same rules.
    orig_tree = tree(ORIGINAL)
    author = 0
    for f in orig_tree:
        if not EXCLUDE.search(f):
            body = show(ORIGINAL, f)
            if is_text_blob(body):
                author += sum(1 for l in body.decode('utf-8', 'replace').splitlines()
                              if counted(l) and not is_stock(f, l, stock))
    identical = sum(1 for p, oid in orig_tree.items() if head_tree.get(p) == oid)

    # Commits: per year (Athens time), per day of the rebuild, per weekday × hour (1 = Monday).
    years, days, grid = collections.Counter(), collections.Counter(), collections.Counter()
    last_commit = None
    for _, ts in log:
        t = datetime.datetime.fromtimestamp(int(ts), ATHENS)
        years[t.year] += 1
        if t.date() >= REBUILD_START:
            days[t.date().isoformat()] += 1
            grid[(t.isoweekday(), t.hour)] += 1
            last_commit = max(last_commit or t, t)
    first, last = REBUILD_START, max((datetime.date.fromisoformat(d) for d in days), default=REBUILD_START)
    day_list = [days[(first + datetime.timedelta(n)).isoformat()] for n in range((last - first).days + 1)]
    rebuild = sum(day_list)

    data = tomllib.load(open('docs/plan/tasks.toml', 'rb'))
    tasks, sizes = data.get('tasks', []), data.get('sizes', {})
    done = [t for t in tasks if t.get('status') == 'done']
    hours = 0.0
    for t in tasks:
        if t.get('status') == 'on-hold':
            continue
        o, m, p = t.get('est') or sizes.get(t.get('size'), (0, 0, 0))
        hours += (o + 4 * m + p) / 6

    def count(rx, rev_tree):
        return sum(1 for f in rev_tree if re.search(rx, f))

    test_methods = len(re.findall(r'(public function test\w*\(|#\[Test\])', git(
        'grep', '-h', '-E', r'public function test|#\[Test\]', 'HEAD', '--', 'tests')))
    e2e = len(re.findall(r'^\s*test\(', git('grep', '-h', '-E', r'^\s*test\(', 'HEAD', '--', 'e2e/tests'), re.M))
    md_files = git('ls-files', '*.md').splitlines()
    words = 0
    for f in md_files:
        try:
            words += len(open(f, 'rb').read().split())  # as `wc -w`
        except OSError:
            pass
    ctrl = 'app/Http/Controllers/ProtocolController.php'
    old, new, old_ns, new_ns, pkg = c['old'], c['new'], c['old_ns'], c['new_ns'], c['pkg_old']

    return {
        'head': git('rev-parse', '--short=7', 'HEAD').strip(),
        'head_date': git('log', '-1', '--format=%cI', 'HEAD').strip(),
        'last_commit_athens': last_commit.strftime('%Y-%m-%d %H:%M') if last_commit else None,
        'original': ORIGINAL,
        # The hull: const N, OLD.
        'planks': round((old_ns + new_ns) / 100), 'old_planks': round(old_ns / 100),
        # const cmp2 rows [original, rebuild, share %] and the headline share.
        'lines': {
            'everything': [old, new, pct(old, old + new)],
            'stock_left_out': [old_ns, new_ns, pct(old_ns, old_ns + new_ns)],
            'packages_config_left_out': [old_ns - pkg, new_ns, pct(old_ns - pkg, old_ns - pkg + new_ns)],
            'own_code_total': old_ns + new_ns,
            'stock_original_lines': old - old_ns,
            'packages_config_original_lines': pkg,
            'app_original': c['app_old'], 'app_total': c['app_ns'], 'app_share': pct(c['app_old'], c['app_ns']),
            'original_author_lines': author,
            'author_replaced_pct': round(100 - 100 * old_ns / author) if author else 0,
            'seed_two_files': c['seed_two'],
        },
        'original_raw_lines_left': c['old_raw'],              # «N lines in today's tree still date from before …»
        'original_by_kind': dict(kinds.most_common()),        # const kinds (raw lines, blank ones included)
        'original_left_by_folder': dict(left.most_common()),  # const left (own code, stock left out)
        'protocol_controller_original_lines': c['ctrl_old'],
        'readme_original_lines': c['readme_old'],
        'identical_files': [identical, len(orig_tree)],
        'commits_per_year': dict(sorted(years.items())),      # const years
        'original_commits': len(log) - rebuild,
        'rebuild_commits': rebuild,
        'rebuild_days': len(day_list),
        'commits_per_day_from': REBUILD_START.isoformat(), 'commits_per_day': day_list,  # const days
        'commits_per_day_avg': round(rebuild / len(day_list)) if day_list else 0,
        'commit_grid_raw': ' '.join('%d:%02d:%d' % (d, h, n) for (d, h), n in sorted(grid.items())),  # const raw
        'tasks': {'total': len(tasks), 'done': len(done),  # const ph = by_phase (every task, on hold too)
                  'by_phase': dict(sorted(collections.Counter(t.get('phase', '?') for t in tasks).items())),
                  'done_by_phase': dict(sorted(collections.Counter(t.get('phase', '?') for t in done).items())),
                  'by_size': dict(collections.Counter(t.get('size') for t in tasks)),
                  'on_hold': sorted(t['id'] for t in tasks if t.get('status') == 'on-hold'),
                  'agent_hours_not_on_hold': round(hours, 1)},
        'compare': {  # const cmp: [before, now]
            'hand_written_lines': [raw_lines(ORIGINAL, HANDWRITTEN_SKIP), raw_lines('HEAD', HANDWRITTEN_SKIP)],
            'files_in_repo': [len(orig_tree), len(head_tree)],
            'php_lines_in_app': [raw_lines(ORIGINAL, pattern=r'^app/.*\.php$'), raw_lines('HEAD', pattern=r'^app/.*\.php$')],
            'blade_views': [count(r'^resources/views/', orig_tree), count(r'^resources/views/', head_tree)],
            'phpunit_test_lines': [raw_lines(ORIGINAL, pattern=r'^tests/.*\.php$'),
                                   raw_lines('HEAD', pattern=r'^tests/.*\.php$')],
            'test_methods': test_methods,
            'browser_tests': e2e,
            'markdown_files': [count(r'\.md$', orig_tree), len(md_files)],
            'markdown_words': words,
            'evidence_reports': count(r'^docs/reports/[^/]+\.md$', head_tree),
            'screenshots': count(r'^docs/reports/img/.*\.(png|jpe?g)$', head_tree),
            'ci_workflows': count(r'^\.github/workflows/.*\.ya?ml$', head_tree),
            'protocol_controller_lines': [len(show(ORIGINAL, ctrl).splitlines()), len(show('HEAD', ctrl).splitlines())],
            'pull_requests': prs,
        },
    }


def is_shallow(cwd=None):
    return git('rev-parse', '--is-shallow-repository', cwd=cwd).strip() == 'true'


def main(argv=None):
    ap = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    ap.add_argument('--out')
    ap.add_argument('--prs', type=int, help='number of the newest pull request (from the GitHub API)')
    ap.add_argument('--stock-cache', default=os.path.expanduser('~/.cache/theseus-ledger'),
                    help='where the Laravel clones and the stock line list are kept')
    ap.add_argument('--refresh-stock', action='store_true', help='rebuild the stock line list (new Laravel tags)')
    a = ap.parse_args(argv)
    if is_shallow():
        sys.exit('This checkout has only the last part of the history (a shallow clone, as in the cloud sandbox): every old line '
                 'would count as new.\nFirst: git fetch --unshallow origin')
    stock = load_stock(a.stock_cache, a.refresh_stock)
    os.chdir(git('rev-parse', '--show-toplevel').strip())
    text = json.dumps(measure(stock, a.prs), ensure_ascii=False, indent=1)
    if a.out:
        open(a.out, 'w', encoding='utf-8').write(text + '\n')
    print(text)


if __name__ == '__main__':
    sys.exit(main())
