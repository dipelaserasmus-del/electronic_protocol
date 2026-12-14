#!/usr/bin/env python3
"""W08: the GitHub PR Log (the owner's claude.ai doc, exported as Markdown) as a plain page for the project site.

    python3 tools/project_pages/prlog_page.py --lang en --in "GitHub PR Log.md" --out pages/prlog.html
    python3 tools/project_pages/prlog_page.py --lang el --in "Ημερολόγιο PR GitHub.md" --out pages/prlog.el.html

The doc is public material (pull requests of a public repository), but the export also carries what belongs to the
owner alone; this script leaves it out:
  - the byline (date chip and the owner's account mention) and the doc's own «Last updated» / «copy» note;
  - the two charts (widgets the export cannot carry) and the paragraphs under them;
  - table rows about the GitHub account itself and checklist items about it.
Only a small Markdown subset is used by the doc (headings, paragraphs, pipe tables, task lists, bold, italic, code,
links), so it is converted here with the standard library. Guide: .claude/skills/refresh-project-pages/SKILL.md.
"""
import argparse
import html
import re
import sys

TEXT = {
    'en': dict(title='GitHub PR Log', other='Ελληνικά', other_lang='el', other_href='prlog.el.html',
               lede='Every day of the rebuild, newest first: the pull requests touched, the automated review '
                    'findings and the CI results, from GitHub\'s notification e-mails. The project\'s own record, '
                    'published as it is; the two charts are in the original document only.',
               stamp='Copied from the owner\'s log on {when}', back='All project pages',
               search='A day-by-day log of the pull requests of the ΘΗΣΕΑΣ electronic protocol rebuild: for each '
                      'day a short summary, a table of the PRs touched and what needed attention (review findings, '
                      'failing CI). A changelog or activity journal, newest day first.'),
    'el': dict(title='Ημερολόγιο PR GitHub', other='English', other_lang='en', other_href='prlog.html',
               lede='Κάθε μέρα της ανακατασκευής, η νεότερη πρώτη: τα pull requests που άλλαξαν, τα ευρήματα του '
                    'αυτόματου ελέγχου και τα αποτελέσματα του CI, από τα e-mail ειδοποιήσεων του GitHub. Το '
                    'ημερολόγιο του έργου όπως είναι· τα δύο διαγράμματα υπάρχουν μόνο στο αρχικό έγγραφο.',
               stamp='Αντίγραφο από το ημερολόγιο του ιδιοκτήτη, {when}', back='Όλες οι σελίδες του έργου',
               search='Ημερήσιο ημερολόγιο των pull requests της ανακατασκευής του ηλεκτρονικού πρωτοκόλλου ΘΗΣΕΑΣ: '
                      'για κάθε μέρα σύντομη περίληψη, πίνακας με τα PR και ό,τι χρειάστηκε προσοχή (ευρήματα '
                      'ελέγχου, αποτυχίες CI). Changelog, η νεότερη μέρα πρώτη.'),
}

# Rows and items about the owner's GitHub account, not the project (English and Greek wording of the log).
PRIVATE = re.compile(r'GitHub account|Λογαριασμός GitHub|\*\*Account:\*\*|\*\*Λογαριασμός:\*\*|sudo', re.I)
CHARTS = {'project progress', 'working hours', 'πρόοδος του έργου', 'ώρες εργασίας'}


def inline(text):
    """Escape, then bold, italic, code and links (the subset the doc uses)."""
    codes = []

    def keep(m):
        codes.append('<code>' + html.escape(m.group(1)) + '</code>')
        return '\x00%d\x00' % (len(codes) - 1)

    text = re.sub(r'`([^`]+)`', keep, text)
    text = text.replace('&#91;', '[')
    text = re.sub(r'\\([\\`*_{}\[\]()#+\-.!|>])', lambda m: '\x01%d\x01' % ord(m.group(1)), text)
    text = html.escape(text, quote=False)
    text = re.sub(r'\[([^\]]+)\]\((https?://[^)\s]+)\)',
                  lambda m: '<a href="%s">%s</a>' % (html.escape(m.group(2)), m.group(1)), text)
    text = re.sub(r'\*\*(.+?)\*\*', r'<b>\1</b>', text)
    text = re.sub(r'(?<![\w*])\*(?!\s)(.+?)(?<!\s)\*(?![\w*])', r'<em>\1</em>', text)
    text = re.sub(r'\x01(\d+)\x01', lambda m: html.escape(chr(int(m.group(1))), quote=False), text)
    return re.sub(r'\x00(\d+)\x00', lambda m: codes[int(m.group(1))], text)


def cells(line):
    line = line.strip().strip('|')
    return [c.strip() for c in re.split(r'(?<!\\)\|', line)]


def convert(md):
    """Markdown of the doc → (list of day sections as HTML, number of private lines left out)."""
    lines = md.splitlines()
    # Skip everything before the first day: title, byline, notes, intro and the two chart sections.
    start = next((i for i, l in enumerate(lines)
                  if l.startswith('## ') and l[3:].strip().lower() not in CHARTS), len(lines))
    out, dropped, i = [], 0, start
    para = []

    def flush():
        if para:
            out.append('<p>' + inline(' '.join(para)) + '</p>')
            para.clear()

    while i < len(lines):
        line = lines[i]
        if not line.strip():
            flush(); i += 1; continue
        if line.startswith('## '):
            flush()
            heading = line[3:].strip()
            out.append('</section>' if out else '')
            slug = re.sub(r'[^0-9a-zA-Zα-ωΑ-Ωά-ώ]+', '-', heading).strip('-').lower()
            out.append('<section class="day" id="%s"><h2>%s</h2>' % (html.escape(slug), inline(heading)))
            i += 1; continue
        if line.startswith('#'):
            flush(); i += 1; continue
        if line.lstrip().startswith('|'):
            flush()
            rows = []
            while i < len(lines) and lines[i].lstrip().startswith('|'):
                rows.append(lines[i]); i += 1
            head, body = cells(rows[0]), [r for r in rows[2:]]
            kept = []
            for r in body:
                if PRIVATE.search(r):
                    dropped += 1
                else:
                    kept.append(cells(r))
            if kept:
                out.append('<div class="scroll"><table><thead><tr>%s</tr></thead><tbody>%s</tbody></table></div>' % (
                    ''.join('<th>%s</th>' % inline(h) for h in head),
                    ''.join('<tr>%s</tr>' % ''.join('<td>%s</td>' % inline(c) for c in r) for r in kept)))
            continue
        m = re.match(r'\s*- \[( |x)\] (.*)', line)
        if m:
            flush()
            items = []
            while i < len(lines):
                m = re.match(r'\s*- \[( |x)\] (.*)', lines[i])
                if not m:
                    break
                text = m.group(2)
                i += 1
                while i < len(lines) and lines[i].startswith('  ') and lines[i].strip():
                    text += ' ' + lines[i].strip(); i += 1
                if PRIVATE.search(text):
                    dropped += 1
                else:
                    items.append('<li>%s</li>' % inline(text))
            if items:
                out.append('<ul class="todo">' + ''.join(items) + '</ul>')
            continue
        if line.lstrip().startswith('- '):
            flush()
            items = []
            while i < len(lines) and lines[i].lstrip().startswith('- '):
                items.append('<li>%s</li>' % inline(lines[i].lstrip()[2:])); i += 1
            out.append('<ul>' + ''.join(items) + '</ul>')
            continue
        para.append(line.strip()); i += 1
    flush()
    if out:
        out.append('</section>')
    return [o for o in out if o], dropped


PAGE = '''<!doctype html>
<html lang="{lang}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>{title}</title>
<meta name="claude:search" content="{search}">
<meta name="claude:viewport-fit-sides" content="cover">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;600&family=IBM+Plex+Mono&display=swap">
<style>
/* Generated by tools/project_pages/prlog_page.py from the owner's PR Log doc; do not edit by hand. */
:root{{color-scheme:light dark;--bg:light-dark(#f6f7f9,#12161d);--surface:light-dark(#fff,#1a1f28);--ink:light-dark(#1b2230,#e4e8ee);--muted:light-dark(#5a6475,#9aa4b4);--line:light-dark(#dde1e8,#2c3340);--accent:light-dark(#2b5fa8,#7aa7e8);--warn:light-dark(#8f1d14,#f2a29a)}}
:root[data-theme=light]{{color-scheme:light}}:root[data-theme=dark]{{color-scheme:dark}}
*{{box-sizing:border-box;min-width:0}}
body{{margin:0;background:var(--bg);color:var(--ink);font:16px/1.55 "IBM Plex Sans",system-ui,sans-serif;overflow-x:clip}}
.in{{max-width:1240px;margin:0 auto;padding-block:28px 56px;padding-left:max(5vw,16px,env(safe-area-inset-left,0px));padding-right:max(5vw,16px,env(safe-area-inset-right,0px))}}
h1{{font-size:clamp(32px,4vw,46px);line-height:1.05;letter-spacing:-.02em;margin:8px 0 12px}}
.lede{{max-width:70ch;color:var(--muted);margin:0 0 8px}}.stamp{{font-size:14px;color:var(--muted)}}
a{{color:var(--accent)}}
nav{{display:flex;flex-wrap:wrap;gap:6px 14px;margin:22px 0 8px;font-size:14px}}
.day{{background:var(--surface);border:1px solid var(--line);border-radius:10px;padding:18px 20px;margin-top:18px}}
.day h2{{font-size:22px;margin:0 0 8px;letter-spacing:-.01em}}
.scroll{{overflow-x:auto}}
table{{border-collapse:collapse;width:100%;font-size:14px;margin:10px 0}}
th,td{{text-align:left;vertical-align:top;border-top:1px solid var(--line);padding:7px 8px}}
th{{color:var(--muted);font-weight:600}}td:nth-child(2){{white-space:nowrap;font-variant-numeric:tabular-nums}}
td:first-child{{min-width:14em}}
code{{font:13px "IBM Plex Mono",ui-monospace,monospace;overflow-wrap:anywhere}}
.todo{{padding-left:1.2em;font-size:15px}}.todo li{{margin:4px 0}}.todo li::marker{{content:"☐  ";color:var(--warn)}}
@media(max-width:600px){{table{{font-size:13px}}th,td{{padding:6px 4px}}td:first-child{{min-width:10em}}.day{{padding:14px}}}}
</style>
</head>
<body>
<div class="in">
<p class="stamp"><a href="index.html">{back}</a> · <a href="{other_href}" lang="{other_lang}">{other}</a></p>
<h1>{title}</h1>
<p class="lede">{lede}</p>
<p class="stamp">{stamp}</p>
<nav aria-label="days">{nav}</nav>
{body}
</div>
</body>
</html>
'''


def build(md, lang, when):
    t = TEXT[lang]
    parts, dropped = convert(md)
    days = re.findall(r'<section class="day" id="([^"]+)"><h2>(.*?)</h2>', ''.join(parts))
    nav = ' '.join('<a href="#%s">%s</a>' % (s, re.sub('<[^>]+>', '', h)) for s, h in days[:14])
    page = PAGE.format(lang=lang, title=t['title'], search=html.escape(t['search']), lede=t['lede'],
                       stamp=html.escape(t['stamp'].format(when=when)), back=t['back'], other=t['other'],
                       other_lang=t['other_lang'], other_href=t['other_href'], nav=nav, body='\n'.join(parts))
    return page, len(days), dropped


def main(argv=None):
    ap = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    ap.add_argument('--lang', choices=TEXT, required=True)
    ap.add_argument('--in', dest='src', required=True, help='the doc exported as Markdown')
    ap.add_argument('--out', required=True)
    ap.add_argument('--when', required=True, help='Greek time of the copy, e.g. "13 Dec 2026, 14:30"')
    a = ap.parse_args(argv)
    with open(a.src, encoding='utf-8') as f:
        page, days, dropped = build(f.read(), a.lang, a.when)
    if days == 0:
        sys.exit('no day sections found in %s: is it the PR Log export?' % a.src)
    with open(a.out, 'w', encoding='utf-8') as f:
        f.write(page)
    print('%s: %d days, %d private lines left out' % (a.out, days, dropped))


if __name__ == '__main__':
    main()
