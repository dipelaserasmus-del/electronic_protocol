#!/usr/bin/env python3
"""GR02: the manual (docs/manual, English, and docs/manual/el, Greek) as the pages of the repository's GitHub wiki.

Usage, from the repository root:
    python3 tools/manual_wiki.py --out <folder>     write the wiki's pages into <folder> (emptied first, .git kept)
    python3 tools/manual_wiki.py --check            build in a temporary folder; report any problem; exit 1 if any

A wiki has no folders: every page is named after its first heading, in its own language (`Αναζήτηση`, `Search`);
two pages with the same title get their part after a dash (`Ο κάδος – Διαχειριστής`). Links between the manual's
pages become links to wiki pages (anchors kept), pictures are shown from the repository (raw.githubusercontent.com,
master), links to other repository files go to GitHub. Home (both editions), _Sidebar and _Footer are written too.
W05: the pages in docs/wiki/ (optional; pages about the project, not the manual) are added as they are, named the same
way, and Home and _Sidebar link them under «Το έργο · The project».
The repository stays the source: the CI job «Publish the manual to the wiki» (.github/workflows/wiki.yml) runs this
after each merge to master. Guide: docs/MANUAL-WIKI.md; ΑΡΙΑΔΝΗ's repository holds a copy of this file.
"""
import argparse
import os
import pathlib
import re
import shutil
import subprocess
import sys
import tempfile
import urllib.parse

ROOT = pathlib.Path('docs/manual')
EXTRA = pathlib.Path('docs/wiki')   # W05: the wiki's pages about the project (optional)
def repository_from_url(url):
    """`owner/name` of a GitHub remote address (https or ssh), else None."""
    m = re.search(r'github\.com[:/]([^/\s]+/[^/\s]+?)(?:\.git)?/?$', url or '')
    return m.group(1) if m else None


def repository():
    """The repository the pages link back to: CI's own (GITHUB_REPOSITORY), else this checkout's `origin` (GR03: ΘΗΣΕΑΣ
    and ΑΡΙΑΔΝΗ use this same file), else ΘΗΣΕΑΣ's."""
    if os.environ.get('GITHUB_REPOSITORY'):
        return os.environ['GITHUB_REPOSITORY']
    try:
        url = subprocess.run(['git', 'remote', 'get-url', 'origin'], capture_output=True, text=True, timeout=10).stdout
    except (OSError, subprocess.SubprocessError):
        url = ''
    return repository_from_url(url.strip()) or 'dipelaserasmus-del/electronic_protocol'


REPO = repository()
BLOB = f'https://github.com/{REPO}/blob/master/'
RAW = f'https://raw.githubusercontent.com/{REPO}/master/'

# (folder inside docs/manual, edition label, its parts' names for telling same-titled pages apart)
EDITIONS = [
    ('el', 'Ελληνικά', {'user': 'Χρήστης', 'admin': 'Διαχειριστής', 'sysops': 'Διακομιστής', '': 'Εγχειρίδιο'}),
    ('', 'English', {'user': 'User', 'admin': 'Administrator', 'sysops': 'System operator', '': 'Manual'}),
]
PARTS = ['user', 'admin', 'sysops']


def pages():
    """[(path relative to docs/manual, edition folder, part)] for both editions."""
    found = []
    for folder, _, _ in EDITIONS:
        base = ROOT / folder if folder else ROOT
        for p in sorted(base.rglob('*.md')):
            rel = p.relative_to(ROOT).as_posix()
            if not folder and rel.startswith('el/'):
                continue
            inner = p.relative_to(base).as_posix()
            found.append((rel, folder, inner.split('/')[0] if '/' in inner else ''))
    return found


def extra_pages():
    """W05: [(path relative to docs/manual, wiki page name, text)] of docs/wiki/*.md; none when the folder is missing."""
    if not EXTRA.is_dir():
        return []
    found = []
    for p in sorted(EXTRA.glob('*.md')):
        text = p.read_text(encoding='utf-8')
        found.append(('../wiki/' + p.name, wiki_name(title(text) or p.stem), text))
    return found


def title(text):
    m = re.search(r'^#\s+(.+)$', text, re.M)
    return re.sub(r'[`*_]', '', m.group(1)).strip() if m else None


def wiki_name(text):
    """A page name GitHub's wiki keeps as it is: letters, digits, spaces (shown for `-`), dashes and commas."""
    text = text.replace(':', ' –').replace('(', ' – ').replace(')', '').replace('.', ' ').replace('/', ' ')
    text = re.sub(r"[^\w\s,–-]", '', text, flags=re.UNICODE)
    return re.sub(r'\s+', '-', text.strip())


def names(found):
    """{path: wiki page name}; a title used twice gets its part's name."""
    texts = {rel: (ROOT / rel).read_text(encoding='utf-8') for rel, _, _ in found}
    titles = {rel: title(texts[rel]) or pathlib.Path(rel).stem for rel, _, _ in found}
    counts = {}
    for t in titles.values():
        counts[wiki_name(t).lower()] = counts.get(wiki_name(t).lower(), 0) + 1
    labels = {folder: parts for folder, _, parts in EDITIONS}
    result = {}
    for rel, folder, part in found:
        t = titles[rel]
        if counts[wiki_name(t).lower()] > 1:
            t = f'{t} – {labels[folder][part]}'
        result[rel] = wiki_name(t)
    taken = {}
    for rel, name in result.items():
        if name.lower() in taken:
            raise SystemExit(f'Two wiki pages named {name}: {taken[name.lower()]} and {rel}')
        taken[name.lower()] = rel
    return result, texts


def split_code(text):
    """[(is_code, chunk)]: fenced code blocks are left alone."""
    out, cur, code, fence = [], [], False, None
    for line in text.split('\n'):
        m = re.match(r'^\s*(```+|~~~+)', line)
        if not code and m:
            out.append((False, '\n'.join(cur)))
            cur, code, fence = [line], True, m.group(1)[:3]
            continue
        cur.append(line)
        if code and line.strip().startswith(fence) and len(cur) > 1:
            out.append((True, '\n'.join(cur)))
            cur, code = [], False
    out.append((code, '\n'.join(cur)))
    return out


def link_target(url, rel, pagenames, problems):
    if url == '' or url.startswith('#') or url.startswith('/') or re.match(r'^[a-z][a-z0-9+.-]*:', url, re.I):
        return url
    path, _, frag = url.partition('#')
    suffix = '#' + frag if frag else ''
    resolved = os.path.normpath(os.path.join(os.path.dirname(rel), urllib.parse.unquote(path)))
    if resolved in pagenames:
        return pagenames[resolved] + suffix
    if resolved.startswith('img/'):
        if not (ROOT / resolved).exists():
            problems.append(f'{rel}: no picture {url}')
        return RAW + 'docs/manual/' + resolved
    if resolved.endswith('.md') and not resolved.startswith('..'):
        problems.append(f'{rel}: link to a missing page {url}')
        return url
    in_repo = os.path.normpath(os.path.join('docs/manual', resolved))
    if in_repo.startswith('..'):
        problems.append(f'{rel}: link outside the repository {url}')
        return url
    if not pathlib.Path(in_repo).exists():
        problems.append(f'{rel}: link to a missing file {url}')
    return BLOB + in_repo + suffix


def convert(rel, text, pagenames, problems):
    first_heading = re.compile(r'^#\s+.+\n+', re.M)
    text = first_heading.sub('', text, count=1)   # the wiki shows the page's name as its title
    out = []
    for code, chunk in split_code(text):
        if not code:
            chunk = re.sub(r'(\]\()([^)\s]+)(\))',
                           lambda m: m.group(1) + link_target(m.group(2), rel, pagenames, problems) + m.group(3), chunk)
        out.append(chunk)
    return '\n'.join(out)


def home(pagenames, extras=()):
    def link(rel, text=None):
        return f'[{text or pagenames[rel].replace("-", " ")}]({pagenames[rel]})'

    lines = ['Το εγχειρίδιο σε δύο εκδόσεις, ελληνική και αγγλική, με τις ίδιες σελίδες. '
             'The manual in two editions, Greek and English, with the same pages.', '',
             '| | Ελληνικά | English |', '|---|---|---|']
    rows = [('', 'README.md'), ('Χρήστες · Users', 'user/index.md'), ('Διαχειριστές · Administrators', 'admin/index.md'),
            ('Διακομιστής · System operators', 'sysops/index.md')]
    for label, rel in rows:
        lines.append(f'| {label or "Αρχή · Start"} | {link("el/" + rel)} | {link(rel)} |')
    if extras:
        lines += ['', '**Το έργο · The project:** ' + ' · '.join(f'[{name.replace("-", " ")}]({name})' for _, name, _ in extras)]
    where = ('`docs/manual` (και `docs/wiki`)', '`docs/manual` (and `docs/wiki`) folders') if extras else ('`docs/manual`', '`docs/manual` folder')
    lines += ['', f'Οι σελίδες παράγονται από τον φάκελο {where[0]} του αποθετηρίου: διορθώσεις γίνονται εκεί. '
              f'The pages are generated from the repository\'s {where[1]}: make changes there.', '']
    return '\n'.join(lines)


def sidebar(pagenames, extras=()):
    lines = []
    for folder, label, _ in EDITIONS:
        prefix = folder + '/' if folder else ''
        lines.append(f'**{label}**')
        lines.append('')
        for rel in ['README.md'] + [p + '/index.md' for p in PARTS]:
            name = pagenames[prefix + rel]
            lines.append(f'- [{name.replace("-", " ")}]({name})')
        lines.append('')
    if extras:
        lines += ['**Το έργο · The project**', ''] + [f'- [{name.replace("-", " ")}]({name})' for _, name, _ in extras] + ['']
    return '\n'.join(lines)


FOOTER = ('Παράγεται από το [`docs/manual`](https://github.com/{0}/tree/master/docs/manual): οι αλλαγές γίνονται εκεί, '
          'όχι εδώ. · Generated from [`docs/manual`](https://github.com/{0}/tree/master/docs/manual): change it there, '
          'not here.\n').format(REPO)


def build(out):
    out = pathlib.Path(out)
    out.mkdir(parents=True, exist_ok=True)
    for child in out.iterdir():   # emptied, except the wiki repository's own .git
        if child.name == '.git':
            continue
        shutil.rmtree(child) if child.is_dir() else child.unlink()
    found = pages()
    pagenames, texts = names(found)
    problems = []
    for rel, _, _ in found:
        (out / (pagenames[rel] + '.md')).write_text(convert(rel, texts[rel], pagenames, problems), encoding='utf-8')
    extras = extra_pages()
    taken = {name.lower() for name in pagenames.values()} | {'home', '_sidebar', '_footer'}
    for rel, name, text in extras:
        if name.lower() in taken:
            raise SystemExit(f'Two wiki pages named {name}: docs/wiki/{rel[8:]} and a page of the manual')
        taken.add(name.lower())
        (out / (name + '.md')).write_text(convert(rel, text, pagenames, problems), encoding='utf-8')
    (out / 'Home.md').write_text(home(pagenames, extras), encoding='utf-8')
    (out / '_Sidebar.md').write_text(sidebar(pagenames, extras), encoding='utf-8')
    (out / '_Footer.md').write_text(FOOTER, encoding='utf-8')
    return len(found), problems


def main():
    parser = argparse.ArgumentParser(description=__doc__.split('\n')[0])
    group = parser.add_mutually_exclusive_group(required=True)
    group.add_argument('--out', help='the folder to write the wiki pages into (a clone of the wiki)')
    group.add_argument('--check', action='store_true', help='build in a temporary folder and report problems')
    args = parser.parse_args()
    if args.check:
        with tempfile.TemporaryDirectory() as tmp:
            count, problems = build(tmp)
    else:
        count, problems = build(args.out)
    print('\n'.join(problems) if problems else f'OK: {count} pages, Home, _Sidebar, _Footer')
    sys.exit(1 if problems else 0)


if __name__ == '__main__':
    main()
