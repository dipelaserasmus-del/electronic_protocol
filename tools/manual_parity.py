#!/usr/bin/env python3
"""GR01: the Greek edition of the manual (docs/manual/el/) against the English one (docs/manual/), mechanically.

Usage, from the repository root:  python3 tools/manual_parity.py [page.md ...]
(pages relative to docs/manual, e.g. user/search.md; none = every page). One line per problem; exit 1 if any.

Per page: the same headings (number, order, level), pictures, links (one folder deeper where they leave el/), code
blocks (only `# comments` may be translated), inline code, Greek screen labels in italics (byte-exact), table lines;
an `<a id="…">` for every section another page links to (the English heading's GitHub id, kept in English), and
every link and anchor of the Greek page exists. Guide: docs/agent/GLOSSARY-EL.md.
"""
import os, re, sys, pathlib

EN = pathlib.Path('docs/manual')
EL = EN / 'el'
GREEK = re.compile(r'[Ͱ-Ͽἀ-῿]')


def strip_code(text):
    """Text without fenced code blocks, and the list of fenced blocks."""
    blocks, out, cur, fence = [], [], None, None
    for line in text.splitlines():
        m = re.match(r'^(\s*)(```+|~~~+)', line)
        if cur is None and m:
            cur, fence = [line], m.group(2)[:3]
            continue
        if cur is not None:
            cur.append(line)
            if line.strip().startswith(fence):
                blocks.append('\n'.join(cur))
                cur = None
            continue
        out.append(line)
    return '\n'.join(out), blocks


def code_without_comments(block):
    """A fenced block with `# comments` removed (comments may be translated)."""
    lines = []
    for line in block.splitlines():
        if re.match(r'^\s*#', line) and not line.lstrip().startswith('#!'):
            lines.append('#')
            continue
        lines.append(re.sub(r'\s+#\s.*$', '', line).rstrip())
    return '\n'.join(lines)


def facts(text):
    prose, blocks = strip_code(text)
    heads = [len(m.group(1)) for m in re.finditer(r'^(#{1,6})\s', prose, re.M)]
    images = re.findall(r'!\[[^\]]*\]\(([^)\s]+)\)', prose)
    links = [l for l in re.findall(r'(?<!!)\[[^\]]*\]\(([^)\s]+)\)', prose)]
    inline = re.findall(r'`([^`\n]+)`', prose)
    labels = [l for l in re.findall(r'(?<![*\w])\*([^*\n]+?)\*(?![*\w])', prose) if GREEK.search(l)]
    anchors = re.findall(r'<a id="([^"]+)"></a>', prose)
    rows = len(re.findall(r'^\|', prose, re.M))
    return dict(heads=heads, images=images, links=links, inline=inline, labels=labels, anchors=anchors, rows=rows,
                blocks=[code_without_comments(b) for b in blocks])


def slug(heading):
    """GitHub's id of a heading: lower case, punctuation dropped, spaces to hyphens."""
    heading = re.sub(r'<[^>]+>', '', heading).replace('`', '').replace('*', '').strip().lower()
    return re.sub(r'[^\w\- ]', '', heading).replace(' ', '-')


def english_pages():
    return sorted(str(p.relative_to(EN)) for p in EN.rglob('*.md') if EL not in p.parents)


def targets():
    """{page: {fragment}}: the sections of each English page that some link points to."""
    ids, need = {}, {}
    for page in english_pages():
        prose, _ = strip_code((EN / page).read_text())
        ids[page] = {slug(h) for h in re.findall(r'^#{1,6}\s+(.*)$', prose, re.M)}
        ids[page] |= set(re.findall(r'<a id="([^"]+)"></a>', prose))
        need.setdefault(page, set())
    for page in english_pages():
        prose, _ = strip_code((EN / page).read_text())
        for target, frag in re.findall(r'\]\(([^)\s#]*)#([^)\s]+)\)', prose):
            tf = page if target == '' else os.path.normpath(os.path.join(os.path.dirname(page), target))
            if tf in ids:
                if frag not in ids[tf]:
                    print(f'{page}: the English link {target}#{frag} has no such section')
                need[tf].add(frag)
    return need


TARGETS = None


def deeper(url, page):
    """The English link as it must read one folder deeper (el/…)."""
    # GR03: the other application's manual on GitHub (ΘΗΣΕΑΣ's or ΑΡΙΑΔΝΗ's): the Greek page links its Greek edition
    other = re.match(r'^(https://github\.com/dipelaserasmus-del/(?:electronic_protocol|ariadne)/blob/master/docs/manual/)'
                     r'(?!el/)(.*)$', url)
    if other:
        return other.group(1) + 'el/' + other.group(2)
    if re.match(r'^[a-z][a-z0-9+.-]*:', url) or url.startswith('#'):
        return url
    path, _, frag = url.partition('#')
    resolved = os.path.normpath(os.path.join(os.path.dirname(page), path))
    if resolved.startswith('el/'):
        # the English page's link to the Greek edition: the Greek page links back to the English one
        path = os.path.relpath(resolved[3:], os.path.join('el', os.path.dirname(page)))
    elif resolved.startswith('..') or resolved.startswith('img/') or resolved == 'img':
        path = '../' + path   # leaves the Greek tree: one more step up
    return path + ('#' + frag if frag else '')


def check(page):
    problems = []
    en_path, el_path = EN / page, EL / page
    if not el_path.exists():
        return [f'{page}: no Greek page']
    en, el = facts(en_path.read_text()), facts(el_path.read_text())
    if en['heads'] != el['heads']:
        problems.append(f'{page}: headings differ: en {en["heads"]} el {el["heads"]}')
    want_img = [deeper(u, page) for u in en['images']]
    if want_img != el['images']:
        problems.append(f'{page}: pictures differ: want {want_img} got {el["images"]}')
    want_links = [deeper(u, page) for u in en['links']]
    if sorted(want_links) != sorted(el['links']):
        missing = [u for u in want_links if u not in el['links']]
        extra = [u for u in el['links'] if u not in want_links]
        problems.append(f'{page}: links differ: missing {missing} extra {extra}')
    if en['blocks'] != el['blocks']:
        for i, (a, b) in enumerate(zip(en['blocks'], el['blocks'])):
            if a != b:
                problems.append(f'{page}: code block {i + 1} differs (only # comments may change)')
                break
        if len(en['blocks']) != len(el['blocks']):
            problems.append(f'{page}: {len(en["blocks"])} code blocks in English, {len(el["blocks"])} in Greek')
    miss_code = sorted(set(en['inline']) - set(el['inline']))
    if miss_code:
        problems.append(f'{page}: inline code missing: {miss_code}')
    miss_labels = sorted(set(en['labels']) - set(el['labels']))
    if miss_labels:
        problems.append(f'{page}: Greek labels missing (copy byte-exact): {miss_labels}')
    want_anchors = set(en['anchors']) | TARGETS.get(page, set())
    miss_anchors = sorted(want_anchors - set(el['anchors']))
    if miss_anchors:
        problems.append(f'{page}: <a id> anchors missing: {miss_anchors}')
    if en['rows'] != el['rows']:
        problems.append(f'{page}: table lines: en {en["rows"]} el {el["rows"]}')
    # every link target exists, every fragment exists on its page
    for url in el['links'] + el['images']:
        if re.match(r'^[a-z][a-z0-9+.-]*:', url):
            continue
        path, _, frag = url.partition('#')
        target = (el_path.parent / path).resolve() if path else el_path.resolve()
        if not target.exists():
            problems.append(f'{page}: broken link {url}')
        elif frag and target.suffix == '.md':
            ids = set(re.findall(r'<a id="([^"]+)"></a>', target.read_text()))
            if frag not in ids:
                problems.append(f'{page}: link {url}: no <a id="{frag}"> on that page')
    return problems


def main():
    global TARGETS
    TARGETS = targets()
    pages = sys.argv[1:] or english_pages()
    problems = [p for page in pages for p in check(page)]
    print('\n'.join(problems) if problems else f'OK: {len(pages)} page(s)')
    sys.exit(1 if problems else 0)


if __name__ == '__main__':
    main()
