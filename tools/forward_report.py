#!/usr/bin/env python3
"""FR10a: what could be learned from the e-mails the office has already forwarded? A report of totals only.

    python3 tools/forward_report.py FOLDER [FOLDER ...]

FOLDER: Thunderbird's mail folders (or a copy of them, e.g. on an external disk), or saved .eml files. The folder of sent
e-mails matters most; the inbox and its subfolders give the original of each forward. Nothing to install (Python 3.9+).

Private by construction: it opens files only to read them, and refuses to write any file or to use the network (guard()).
The report has no names, addresses, subjects or folder names. Only --show-groups prints addresses, on the screen, for you.

How it learns and tests itself: the forwards in order of time. For each of the newest (--test, 25%) it first guesses whom
the e-mail went to, from what the earlier ones teach, and then looks at the real recipients. Guide: docs/FORWARD-LEARNING.md
"""
import argparse
import base64
import collections
import email
import email.header
import email.utils
import hashlib
import html
import math
import os
import re
import sys
import time
import unicodedata

HEADERS = {b'from', b'to', b'cc', b'bcc', b'subject', b'date', b'message-id', b'x-forwarded-message-id', b'x-mozilla-status',
           b'content-type', b'content-transfer-encoding'}
BODY_KEPT = 96 * 1024        # of each e-mail's text: enough for the lines «From, Date, Subject» of a forward
HEADERS_KEPT = 256 * 1024
NOT_MAIL = {'.msf', '.dat', '.json', '.sqlite', '.sqlite-wal', '.sqlite-shm', '.html', '.htm', '.js', '.txt', '.ini', '.log', '.pdf', '.zip', '.jpg', '.png',
            '.docx', '.xlsx', '.db', '.mab', '.xml', '.csv'}
SENT_FOLDER = re.compile(r'(^|[ .\-/])(sent|απεσταλμεν\w*|sent items|sent messages|στοιχεια που εχουν σταλει)([ .\-]|$)')
FORWARD = re.compile(r'^(?:\d+\s*/\s*\d{1,2}[-/.]\d{1,2}[-/.]\d{4}\s*[:\-–]?\s*)?(?:fwd?|πρθ|προωθηση)\s*(?:\[\d+\])?\s*:')   # «Re: Fwd: …» is an answer
PREFIX = re.compile(r'^\s*(?:(?:re|απ|απαντηση|fwd?|πρθ|προωθηση|σχετ)\s*(?:\[\d+\])?\s*:|\d+\s*/\s*\d{1,2}[-/.]\d{1,2}[-/.]\d{4}\s*[:\-–]?)\s*')
ADDRESS = re.compile(r'[\w.+\-]+@[\w\-]+(?:\.[\w\-]+)+')
INNER_FROM = re.compile(r'^[\s>*]*(?:From|Από|Αποστολέας)\s*:\s*(.{0,300})', re.M | re.I)
MESSAGE_ID = re.compile(r'<[^<>\s]+>')
HEADER_LINE = re.compile(rb'^(?:[A-Za-z][A-Za-z0-9\-]*:|>From )')
BIG = 5                      # from so many recipients on, a set of people counts as «a group»
SAME = 0.8                   # and is the same group while so many of its people are the same
HALF_LIFE = 365 * 86400      # what happened a year ago counts half


# ---------------- reading ----------------

def guard():
    """No file written and no network, whatever the code below does. Returns how the network was closed."""
    sys.dont_write_bytecode = True

    def hook(event, args):
        if event.startswith('socket.') or event in ('subprocess.Popen', 'os.system', 'os.exec', 'os.posix_spawn', 'os.fork', 'os.forkpty'):
            raise PermissionError('this script does not use the network or other programs')
        if event == 'open' and ((isinstance(args[1], str) and set(args[1]) & set('wax+')) or (args[2] or 0) & (os.O_WRONLY | os.O_RDWR | os.O_CREAT | os.O_TRUNC)):
            raise PermissionError('this script does not write files')
        if event in ('os.remove', 'os.rename', 'os.rmdir', 'os.mkdir', 'os.truncate', 'os.link', 'os.symlink', 'os.chmod', 'os.chown', 'os.utime', 'shutil.rmtree'):
            raise PermissionError('this script does not change files')
    closed = 'refused by the script itself'
    try:   # Linux: a network of its own, with nothing in it
        os.unshare(os.CLONE_NEWUSER | os.CLONE_NEWNET)
        closed = 'closed by the operating system for this script'
    except (AttributeError, OSError):
        pass
    sys.addaudithook(hook)
    return closed


def text_of(raw):
    """A header's bytes as text, with its encoded words read; Greek ones without a declared charset too."""
    try:
        s = raw.decode('utf-8')
    except UnicodeDecodeError:
        s = raw.decode('cp1253', 'replace')
    if '=?' not in s:
        return s.strip()
    out = []
    try:
        for part, charset in email.header.decode_header(s):
            if isinstance(part, bytes):
                try:
                    part = part.decode(charset or 'utf-8', 'replace')
                except LookupError:
                    part = part.decode('cp1253', 'replace')
            out.append(part)
    except Exception:
        return s.strip()
    return ''.join(out).strip()


def fold(s):
    """Case, accents and final ς do not count (as TagList::fold in the application)."""
    s = ''.join(c for c in unicodedata.normalize('NFD', s.lower()) if not unicodedata.combining(c))
    return re.sub(r'\s+', ' ', s.replace('ς', 'σ')).strip()


def bare(subject):
    """The folded subject without «Fwd:», «ΠΡΘ:», «Re:» and the protocol's number before it."""
    s = fold(subject)
    while True:
        cut = PREFIX.sub('', s, count=1)
        if cut == s:
            return s
        s = cut


def words(s):
    return {w for w in re.findall(r'[^\W\d_]{3,}', fold(s))}


def addresses(raw):
    if not raw:
        return []
    # the names are left encoded: a comma in a name does not split it
    pairs = email.utils.getaddresses([raw.decode('utf-8', 'replace').replace('\r', ' ').replace('\n', ' ')])
    return [sys.intern(a.strip().lower()) for _, a in pairs if ADDRESS.fullmatch(a.strip())]


def ident(message_id):
    return hashlib.blake2b(message_id.strip().encode('utf-8', 'replace'), digest_size=8).digest()


def headers_of(lines):
    out, name = {}, None
    for line in lines:
        if line[:1] in b' \t' and line.strip():
            if name:
                out[name] += b' ' + line.strip()
            continue
        head, colon, value = line.partition(b':')
        name = head.strip().lower() if colon else None
        if name in HEADERS and name not in out:
            out[name] = value.strip()
        else:
            name = None
    return out


class Mail:
    __slots__ = ('id', 'refs', 'sender', 'name', 'to', 'subject', 'when', 'forward', 'files', 'inner', 'sent')


class Reader:
    """One e-mail, line by line: its headers, the start of its text, the names of its attachments. The rest is passed over."""

    def __init__(self):
        self.head, self.size, self.in_head = [], 0, True
        self.body, self.kept = [], 0
        self.part, self.parts = None, []
        self.nested = None
        self.nested_ids, self.nested_sender = [], ''

    def line(self, line):
        if self.in_head:
            if line in (b'\n', b'\r\n'):
                self.in_head = False
            elif self.size < HEADERS_KEPT:
                self.head.append(line)
                self.size += len(line)
            return
        if self.kept < BODY_KEPT:
            self.body.append(line[:4096])
            self.kept += len(line)
        if self.part is not None:                       # the headers of one part
            if line in (b'\n', b'\r\n'):
                joined = b''.join(self.part)
                low = joined.lower()
                if b'message/rfc822' in low:
                    self.nested = []
                elif b'name' in low:
                    self.parts.append(joined)
                self.part = None
            elif len(self.part) < 60:
                self.part.append(line[:4096])
        elif self.nested is not None:                   # the headers of an e-mail attached whole
            if line in (b'\n', b'\r\n') or len(self.nested) > 400:
                h = headers_of(self.nested)
                self.nested_ids += MESSAGE_ID.findall(h.get(b'message-id', b'').decode('utf-8', 'replace'))
                self.nested_sender = self.nested_sender or next(iter(addresses(h.get(b'from'))), '')
                self.nested = None
            else:
                self.nested.append(line[:4096])
        elif line[:2] == b'--' and len(line) < 200:
            self.part = []

    def done(self):
        h = headers_of(self.head)
        if not h or not (h.get(b'from') or h.get(b'message-id')):
            return None
        status = h.get(b'x-mozilla-status', b'0')
        try:
            if int(status, 16) & 0x0008:
                return None                             # deleted in Thunderbird, still in the file until it is compacted
        except ValueError:
            pass
        m = Mail()
        subject = text_of(h.get(b'subject', b''))
        sender = addresses(h.get(b'from'))
        m.sender = sender[0] if sender else ''
        m.name = ' '.join(sorted(words(ADDRESS.sub(' ', text_of(h.get(b'from', b''))))))
        m.to = frozenset(addresses(h.get(b'to')) + addresses(h.get(b'cc')) + addresses(h.get(b'bcc')))
        m.subject = bare(subject)
        try:
            m.when = int(email.utils.parsedate_to_datetime(h.get(b'date', b'').decode('ascii', 'replace')).timestamp())
        except Exception:
            m.when = 0
        own = MESSAGE_ID.findall(h.get(b'message-id', b'').decode('utf-8', 'replace'))
        m.id = ident(own[0]) if own else hashlib.blake2b(b'\0'.join(h.get(k, b'') for k in (b'from', b'to', b'date', b'subject')), digest_size=8).digest()
        marked = MESSAGE_ID.findall(h.get(b'x-forwarded-message-id', b'').decode('utf-8', 'replace'))
        named = bool(FORWARD.match(fold(subject)))
        m.forward = 'mark' if marked else 'attached' if self.nested_ids and named else 'subject' if named else ''
        m.refs = tuple(ident(i) for i in (marked or self.nested_ids)) if m.forward else ()
        m.files = tuple(sorted({w for p in self.parts for w in words(re.sub(r'\.\w{1,5}$', '', file_name(p)))}))
        m.inner = (self.nested_sender or inner_sender(h, b''.join(self.body))) if m.forward else ''
        m.sent = False
        return m


def file_name(part):
    try:
        name = email.message_from_bytes(part + b'\n').get_filename() or ''
        return text_of(name.encode('utf-8', 'surrogateescape'))
    except Exception:
        return ''


def inner_sender(h, body):
    """Who had sent the original, from the lines the mail program writes above a forwarded text («From: …», «Από: …»)."""
    head = b''.join(k + b': ' + h[k] + b'\n' for k in (b'content-type', b'content-transfer-encoding') if k in h)
    try:
        for part in email.message_from_bytes(head + b'\n' + body).walk():
            kind = part.get_content_type()
            if kind not in ('text/plain', 'text/html'):
                continue
            if (part.get('content-transfer-encoding') or '').strip().lower() == 'base64':
                b64 = re.sub(rb'[^A-Za-z0-9+/]', b'', part.get_payload().encode('ascii', 'ignore'))
                raw = base64.b64decode(b64[:len(b64) // 4 * 4])
            else:
                raw = part.get_payload(decode=True) or b''
            try:
                s = raw.decode(part.get_content_charset() or 'utf-8', 'replace')
            except LookupError:
                s = raw.decode('cp1253', 'replace')
            if kind == 'text/html':
                s = re.sub(r'(?is)<(style|script|head)\b.*?</\1>', ' ', s)
                s = html.unescape(re.sub(r'<[^>]*>', ' ', re.sub(r'(?i)<br\b[^>]*>|</(?:tr|p|div|h\d|li)>', '\n', re.sub(r'[\r\n]+', ' ', s))))
            for m in INNER_FROM.finditer(s):
                found = ADDRESS.search(m[1])
                if found:
                    return found[0].lower()
    except Exception:
        pass
    return ''


def read_file(path, single, tick):
    """The e-mails of one file: an mbox (Thunderbird's folders) or one e-mail."""
    with open(path, 'rb', buffering=1 << 20) as f:
        r = Reader() if single else None
        blank, maybe = True, None
        for line in f:
            tick(len(line))
            if maybe is not None:
                if HEADER_LINE.match(line):
                    if r and (m := r.done()):
                        yield m
                    r = Reader()
                elif r:
                    r.line(maybe)
                maybe = None
            if not single and blank and line[:5] == b'From ':
                maybe, blank = line, False
                continue
            blank = line in (b'\n', b'\r\n')
            if r:
                r.line(line)
        if r and (m := r.done()):
            yield m


def imap_name(name):
    """A folder's name as IMAP writes it on the disk (&A5E-…), readable."""
    def one(m):
        try:
            b = m[1].replace(',', '/')
            return base64.b64decode(b + '=' * (-len(b) % 4)).decode('utf-16-be') if b else '&'
        except Exception:
            return m[0]
    return re.sub(r'&([^-]*)-', one, name)


def find_files(folders):
    """(path, size, one e-mail?, a folder of sent e-mails?) and how many Outlook files were passed over."""
    out, outlook, seen = [], 0, set()
    for top in folders:
        walk = [(os.path.dirname(top), [], [os.path.basename(top)])] if os.path.isfile(top) else os.walk(top)
        for folder, _, names in walk:
            for name in names:
                path = os.path.join(folder, name)
                ext = os.path.splitext(name)[1].lower()
                if ext in ('.pst', '.ost', '.msg'):
                    outlook += 1
                    continue
                if ext in NOT_MAIL or not os.path.isfile(path):
                    continue
                try:
                    st = os.stat(path)
                    if not st.st_size or (st.st_dev, st.st_ino) in seen:
                        continue
                    with open(path, 'rb') as f:
                        start = f.read(300)
                except OSError:
                    out.append((path, 0, False, False))
                    continue
                if st.st_ino:
                    seen.add((st.st_dev, st.st_ino))
                single = not start.startswith(b'From ')
                if single and not HEADER_LINE.match(start):
                    continue
                inside = os.path.relpath(path, top) if path != top else name
                inside = os.path.basename(os.path.normpath(top)) + '/' + inside
                parts = [fold(imap_name(re.sub(r'\.(sbd|mbox)$', '', p))) for p in inside.split(os.sep)]
                out.append((path, st.st_size, single, any(SENT_FOLDER.search(p) for p in parts)))
    return out, outlook


# ---------------- learning ----------------

class Example:
    __slots__ = ('when', 'to', 'features', 'dest', 'known')


def features(sender, name, subject, files):
    out = {'t:' + w for w in words(subject)} | {'f:' + w for w in files} | {'n:' + w for w in name.split()}
    if sender:
        out |= {'a:' + sender, 'd:' + sender.rsplit('@', 1)[1]}
    return out


class Destinations:
    """The sets of people the forwards went to. From BIG people on, a slightly changed set is still the same group."""

    def __init__(self):
        self.exact, self.members, self.of_person = {}, [], collections.defaultdict(set)

    def find(self, people):
        d = self.exact.get(people)
        if d is not None and self.alike(d, people) >= SAME:   # the group may have changed since then
            return d
        if len(people) < BIG:
            return None
        common = collections.Counter(d for p in people for d in self.of_person.get(p, ()))
        best = max(common, key=lambda d: self.alike(d, people), default=None)
        return best if best is not None and self.alike(best, people) >= SAME else None

    def alike(self, d, people):
        return len(self.members[d] & people) / len(self.members[d] | people)

    def add(self, people):
        d = self.find(people)
        if d is None:
            d = len(self.members)
            self.members.append(people)
        elif self.members[d] != people:
            for p in self.members[d]:
                self.of_person[p].discard(d)
            self.members[d] = people
        self.exact[people] = d
        if len(people) >= BIG:
            for p in people:
                self.of_person[p].add(d)
        return d


class Learner:
    """How often each word, sender or domain went to each destination; newer forwards count more."""

    def __init__(self, start, kinds):
        self.start, self.kinds = start, kinds
        self.by, self.total, self.seen, self.n = {}, collections.Counter(), collections.Counter(), 0

    def used(self, fs):
        return ['*'] if not self.kinds else [f for f in fs if f[0] in self.kinds]

    def learn(self, fs, targets, when):
        w = 2.0 ** min((when - self.start) / HALF_LIFE, 900)
        self.n += 1
        for f in self.used(fs):
            self.total[f] += w
            self.seen[f] += 1
            row = self.by.setdefault(f, collections.Counter())
            for t in targets:
                row[t] += w

    def guess(self, fs, how_many):
        """[(destination, how sure 0–1)], the likeliest first"""
        score, whole = collections.Counter(), 0.0
        for f in self.used(fs):
            if f not in self.by:
                continue
            idf = math.log(1 + self.n / self.seen[f]) * (self.seen[f] / (self.seen[f] + 1))
            whole += idf
            for t, w in self.by[f].items():
                score[t] += idf * w / self.total[f]
        return [(t, s / whole) for t, s in score.most_common(how_many)] if whole else []


def study(mails, mine):
    """The forwards with their original, ready to learn from; and the counts of the report."""
    n = collections.Counter()
    by_id, by_subject = {}, collections.defaultdict(list)
    forwards = []
    for m in mails:
        m.sent = m.sender in mine
        by_id[m.id] = m
        if m.sent:
            n['sent'] += 1
            if m.forward:
                forwards.append(m)
        else:
            n['received'] += 1
            by_subject[m.subject].append(m)
    for rows in by_subject.values():
        rows.sort(key=lambda m: m.when)
    examples, originals = [], set()
    for m in sorted(forwards, key=lambda m: m.when):
        n['forwards'] += 1
        n['how ' + m.forward] += 1
        original = next((by_id[r] for r in m.refs if r in by_id and by_id[r] is not m), None)
        if original:
            n['by mark'] += 1
        elif m.subject:
            near = [o for o in by_subject.get(m.subject, ()) if 0 <= m.when - o.when <= 120 * 86400 and (not m.inner or o.sender == m.inner)]
            if near:
                original = near[-1]
                n['by subject'] += 1
        if original:
            originals.add(original.id)
        elif m.inner:
            n['by text'] += 1
        else:
            n['no sender'] += 1
        people = frozenset(a for a in m.to if a not in mine)
        if not people:
            n['only to ourselves' if m.to else 'no recipients'] += 1
            continue
        if not m.when:
            n['no date'] += 1
            continue
        e = Example()
        e.when, e.to = m.when, people
        e.known = bool(original or m.inner)
        e.features = features(original.sender if original else m.inner, original.name if original else '', m.subject, original.files if original else m.files)
        examples.append(e)
    n['originals'] = len(originals)
    return examples, n


def evaluate(examples, share):
    cut = len(examples) - int(len(examples) * share)
    dests, start = Destinations(), examples[0].when
    ways = {'most': Learner(start, ''), 'sender': Learner(start, 'ad'), 'all': Learner(start, 'adtfn')}
    persons = {way: Learner(start, learner.kinds) for way, learner in ways.items()}
    r = collections.Counter()
    for i, e in enumerate(examples):
        if i >= cut:
            r['tested'] += 1
            actual = dests.find(e.to)
            r['seen before'] += actual is not None
            for way, learner in ways.items():
                got = learner.guess(e.features, 3)
                if way == 'all' and got and got[0][1] >= 0.5:
                    r['sure'] += 1
                    r['sure right'] += got[0][0] == actual
                for k in (1, 3):
                    right = actual is not None and actual in [d for d, _ in got[:k]]
                    r[f'{way} {k}'] += right
                    r[f'many {way} {k}'] += right and len(e.to) >= BIG
            if len(e.to) < BIG:
                r['few'] += 1
                for way, learner in persons.items():
                    r[f'few {way}'] += e.to <= {p for p, _ in learner.guess(e.features, 5)}
            else:
                r['many'] += 1
        e.dest = dests.add(e.to)
        for learner in ways.values():
            learner.learn(e.features, (e.dest,), e.when)
        if len(e.to) < BIG:
            for learner in persons.values():
                learner.learn(e.features, e.to, e.when)
    return r, dests


# ---------------- the report ----------------

def pct(a, b):
    return f'{100 * a / b:.0f}%' if b else '–'


def row(label, value, extra=''):
    print(f'  {label:<58}{value:>10}  {extra}'.rstrip())


def progress(total):
    state = {'read': 0, 'next': time.time() + 1, 'from': time.time()}

    def tick(size):
        state['read'] += size
        if not state['read'] & 0x3ff or size > 1 << 16:
            now = time.time()
            if now >= state['next']:
                state['next'] = now + 1
                left = (now - state['from']) * (total - state['read']) / max(state['read'], 1)
                sys.stderr.write(f"\r  read {state['read'] / 1e9:.1f} of {total / 1e9:.1f} GB, about {left / 60:.0f} min left   ")
                sys.stderr.flush()
    return tick


def main():
    ap = argparse.ArgumentParser(description='What could be learned from the e-mails already forwarded: totals only.')
    ap.add_argument('folders', nargs='+', metavar='FOLDER')
    ap.add_argument('--mine', action='append', default=[], metavar='ADDRESS', help="the office's own address; without it, it is found from the folder of sent e-mails")
    ap.add_argument('--test', type=int, default=25, metavar='PERCENT', help='the newest forwards to guess (default 25)')
    ap.add_argument('--show-groups', action='store_true', help='also show, for you only, the addresses of the groups found')
    a = ap.parse_args()
    if not 5 <= a.test <= 90:
        ap.error('--test: from 5 to 90')
    missing = [i for i, f in enumerate(a.folders, 1) if not os.path.exists(f)]
    if missing:
        ap.error('not found: FOLDER number ' + ', '.join(map(str, missing)) + ' (is the disk connected?)')
    network = guard()
    print('Forwarded e-mails: what could be learned from them (FR10a)\n')
    print(f'Files are only read. Network: {network}.\n')

    files, outlook = find_files(a.folders)
    tick, mails, unreadable, copies = progress(sum(f[1] for f in files)), {}, 0, 0
    senders = collections.Counter()
    for path, size, single, sent in files:
        try:
            if not size:
                raise OSError
            for m in read_file(path, single, tick):
                if sent:
                    senders[m.sender] += 1
                if m.id in mails:
                    copies += 1
                    if len(m.to) <= len(mails[m.id].to):
                        continue                        # the copy with Bcc is the one in the sent folder
                mails[m.id] = m
        except OSError:
            unreadable += 1
    sys.stderr.write('\r' + ' ' * 70 + '\r')
    mine = {x.strip().lower() for x in a.mine} or {s for s, c in senders.items() if s and c >= 0.05 * sum(senders.values())}

    print('1. What was read')
    row('Files with e-mails', f'{len(files):,}', f'{sum(f[1] for f in files) / 1e9:.1f} GB')
    row('E-mails', f'{len(mails):,}', f'{copies:,} more were copies')
    if unreadable:
        row('Files that could not be read', f'{unreadable:,}')
    if outlook:
        row('Outlook files (.pst, .msg), not read', f'{outlook:,}')
    if not mine:
        print('\nNo folder of sent e-mails was recognised. Give the office\'s own address: --mine address@example.gr')
        return 1
    row("The office's own addresses", f'{len(mine)}', 'as given' if a.mine else 'found from the sent e-mails')
    examples, n = study(mails.values(), mine)
    row('Received / sent', f"{n['received']:,}", f"/ {n['sent']:,}")

    print('\n2. The forwards')
    f = n['forwards']
    row('Sent e-mails that are forwards', f'{f:,}')
    row('  known by the mail program\'s mark', pct(n['how mark'], f))
    row('  known by an attached e-mail and «Fwd:»', pct(n['how attached'], f))
    row('  known only by «Fwd:», «FW:», «ΠΡΘ:»', pct(n['how subject'], f))
    row('Original found by the mark', pct(n['by mark'], f))
    row('Original found by subject and date', pct(n['by subject'], f))
    row('No original, but its sender is in the forward\'s text', pct(n['by text'], f))
    row('Sender not known (only the subject and files help)', pct(n['no sender'], f))
    row('Without recipients (Bcc not kept)', f"{n['no recipients']:,}", pct(n['no recipients'], f))
    if n['only to ourselves']:
        row('Only to the office itself (left out)', f"{n['only to ourselves']:,}")
    if n['no date']:
        row('Without a readable date (left out)', f"{n['no date']:,}")
    row('Forwards to learn from', f'{len(examples):,}')
    if n['received']:
        row('Received e-mails that were forwarded', pct(n['originals'], n['received']))
    years = collections.Counter(time.gmtime(e.when).tm_year for e in examples)
    if years:
        print('  By year: ' + ', '.join(f'{y}: {c:,}' for y, c in sorted(years.items())))
    if len(examples) < 40:
        print('\nToo few forwards for a test (at least 40).')
        return 0

    r, dests = evaluate(examples, a.test / 100)
    uses = collections.Counter(e.dest for e in examples)
    groups = [d for d, c in uses.most_common() if len(dests.members[d]) >= BIG and c >= 3]
    print('\n3. Whom they went to')
    row('Different recipients', f'{len(set().union(*(e.to for e in examples))):,}')
    for label, lo, hi in (('To 1 person', 1, 1), (f'To 2–{BIG - 1}', 2, BIG - 1), (f'To {BIG}–20', BIG, 20), ('To 21–100', 21, 100), ('To more than 100', 101, 10 ** 9)):
        row(label, pct(sum(lo <= len(e.to) <= hi for e in examples), len(examples)))
    row(f'Groups found ({BIG} people or more, used 3 times or more)', f'{len(groups):,}')
    row('  forwards that went to one of them', pct(sum(uses[d] for d in groups), len(examples)))
    row('  forwards that went to the 10 most used', pct(sum(uses[d] for d in groups[:10]), len(examples)))

    t = r['tested']
    print(f'\n4. The test: the newest {t:,} forwards, each guessed from the ones before it')
    print(f'  Right = the same people; for {BIG} or more, at least {SAME:.0%} the same.')
    print(f"  {'':<44}{'first':>12}{'in first 3':>14}")
    for way, label in (('most', 'Always the most used ones'), ('sender', 'From the sender only'), ('all', 'Sender, subject and files')):
        print(f"  {label:<44}{pct(r[way + ' 1'], t):>12}{pct(r[way + ' 3'], t):>14}")
    row('The most possible (those people had been chosen before)', pct(r['seen before'], t))
    row('It is sure of its first guess in', pct(r['sure'], t), f"and then right in {pct(r['sure right'], r['sure'])}")
    print(f"\n  Of these, the {r['few']:,} to 1–{BIG - 1} people: all of them among 5 people offered")
    for way, label in (('most', 'Always the most used people'), ('sender', 'From the sender only'), ('all', 'Sender, subject and files')):
        print(f"  {label:<44}{pct(r['few ' + way], r['few']):>12}")
    print(f"\n  Of these, the {r['many']:,} to {BIG} people or more: the right group")
    print(f"  {'':<44}{'first':>12}{'in first 3':>14}")
    for way, label in (('most', 'Always the most used groups'), ('sender', 'From the sender only'), ('all', 'Sender, subject and files')):
        print(f"  {label:<44}{pct(r[f'many {way} 1'], r['many']):>12}{pct(r[f'many {way} 3'], r['many']):>14}")
    print('\nNo names, addresses or subjects are in this report.')

    if a.show_groups:
        print('\n======== FOR YOU ONLY: addresses below. Do not send this part to anyone. ========')
        for i, d in enumerate(groups, 1):
            print(f'\nGroup {i}: {len(dests.members[d])} people, used {uses[d]} times')
            print('  ' + '\n  '.join(sorted(dests.members[d])))
    return 0


if __name__ == '__main__':
    try:
        sys.exit(main())
    except KeyboardInterrupt:
        sys.exit('\nStopped. Nothing was changed.')
    except Exception as e:   # the message could hold something from an e-mail: only the kind and the line
        tb = e.__traceback__
        while tb.tb_next:
            tb = tb.tb_next
        lines = []
        t = e.__traceback__
        while t:
            if t.tb_frame.f_code.co_filename == __file__:
                lines.append(str(t.tb_lineno))
            t = t.tb_next
        sys.exit(f'\nIt stopped: {type(e).__name__}, line {" > ".join(lines)}. Nothing was changed. This line has nothing from your e-mails: send it to Claude.')
