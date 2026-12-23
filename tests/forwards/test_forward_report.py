"""FR10a: tools/forward_report.py on invented e-mails (python3 tests/forwards/test_forward_report.py -v)."""
import base64
import datetime
import email.header
import email.utils
import os
import pathlib
import random
import re
import subprocess
import sys
import tempfile
import unittest

ROOT = pathlib.Path(__file__).resolve().parents[2]
SCRIPT = ROOT / 'tools' / 'forward_report.py'
sys.path.insert(0, str(SCRIPT.parent))
sys.dont_write_bytecode = True
import forward_report as fr  # noqa: E402

OFFICE = 'office@dokimi.example.gr'
SCHOOLS = [f'school{i}@dokimi.example.gr' for i in range(1, 31)]
START = datetime.datetime(2025, 1, 7, 9, tzinfo=datetime.timezone.utc)


def enc(s):
    return email.header.Header(s, 'utf-8', maxlinelen=60).encode()


def mail(sender, to, subject, when, mid, extra='', body='Κείμενο', files=(), html=False, transfer='8bit', deleted=False):
    text = body.encode()
    if transfer == 'base64':
        text = base64.encodebytes(text)
    kind = f'Content-Type: text/{"html" if html else "plain"}; charset=utf-8\nContent-Transfer-Encoding: {transfer}\n'
    head = (f'X-Mozilla-Status: {"0009" if deleted else "0001"}\nMessage-ID: <{mid}>\nDate: {email.utils.format_datetime(when)}\n'
            f'From: {sender}\n{to}\nSubject: {enc(subject)}\n{extra}MIME-Version: 1.0\n').encode()
    if not files:
        return head + kind.encode() + b'\n' + text + b'\n'
    out = head + b'Content-Type: multipart/mixed; boundary="bb"\n\n--bb\n' + kind.encode() + b'\n' + text + b'\n'
    for f in files:
        out += (f'--bb\nContent-Type: application/pdf; name="{enc(f)}"\nContent-Disposition: attachment;\n filename="{enc(f)}"\n'
                'Content-Transfer-Encoding: base64\n\n').encode() + base64.encodebytes(b'%PDF' * 40)
    return out + b'--bb--\n'


def mbox(mails, eol=b'\n'):
    return b''.join(b'From - Tue Jan 07 09:00:00 2025\n' + m + b'\n' for m in mails).replace(b'\n', eol)


def run(*args):
    p = subprocess.run([sys.executable, str(SCRIPT), *map(str, args)], capture_output=True, text=True, timeout=120)
    return p.returncode, p.stdout, p.stderr


def value(report, label):
    return re.search(re.escape(label) + r'\s+(\S+)', report)[1]


class Office:
    """Two years: circulars of a directorate to all schools, exams to ten, leave requests to one colleague; and noise."""

    def __init__(self, folder):
        random.seed(5)
        inbox, sent = [], []
        for i in range(240):
            when = START + datetime.timedelta(days=3 * i)
            kind = ('circular', 'exams', 'leave')[i % 3]
            who = {'circular': ('Διεύθυνση Δοκιμής', 'dde@dokimi.example.gr'), 'exams': ('Exams Office', 'exams@dokimi.example.gr'),
                   'leave': (f'Teacher {i % 7}', f'teacher{i % 7}@dokimi.example.gr')}[kind]
            subject = {'circular': f'Εγκύκλιος για τη σχολική χρονιά {i}', 'exams': f'Πρόγραμμα εξετάσεων {i}', 'leave': f'Αίτηση άδειας {i}'}[kind]
            to = {'circular': SCHOOLS, 'exams': SCHOOLS[:10], 'leave': ['leaves@dokimi.example.gr']}[kind]
            sender = f'{enc(who[0])} <{who[1]}>'
            mid = f'orig{i}@dokimi.example.gr'
            inbox.append(mail(sender, f'To: {OFFICE}', subject, when, mid, files=(f'Έγγραφο {kind}.pdf',)))
            inbox.append(mail('News <news@dokimi.example.gr>', f'To: {OFFICE}', f'Newsletter {i}', when, f'news{i}@dokimi.example.gr'))
            later = when + datetime.timedelta(hours=2)
            hidden = 'To: undisclosed-recipients:;\nBcc: ' + ',\n '.join(to)
            sent.append(mail(f'Office <{OFFICE}>', hidden, f'Fwd: {subject}' if i % 2 else f'{i}/07-01-2025 Fwd: {subject}', later, f'fwd{i}@dokimi.example.gr',
                             extra=f'X-Forwarded-Message-Id: <{mid}>\n', files=(f'Έγγραφο {kind}.pdf',)))
        sent.append(mail(OFFICE, 'To: someone@dokimi.example.gr', 'Re: Fwd: a question', START, 'reply@dokimi.example.gr'))
        box = pathlib.Path(folder) / 'ImapMail' / 'mail.example.gr'
        box.mkdir(parents=True)
        (box / 'INBOX').write_bytes(mbox(inbox, b'\r\n'))
        (box / 'INBOX.msf').write_bytes(b'// <!-- <mdb:mork:z v="1.4"/> -->')
        name = '&' + base64.b64encode('Απεσταλμένα'.encode('utf-16-be')).decode().rstrip('=').replace('/', ',') + '-'
        (box / 'INBOX.sbd').mkdir()
        (box / 'INBOX.sbd' / name).write_bytes(mbox(sent))
        self.box = box


class ForwardReport(unittest.TestCase):
    def test_a_whole_mailbox_totals_only(self):
        with tempfile.TemporaryDirectory() as d:
            Office(d)
            before = sorted((p, p.stat().st_mtime_ns) for p in pathlib.Path(d).rglob('*'))
            code, out, err = run(d)
            self.assertEqual((0, ''), (code, err.strip()), out)
            self.assertEqual(before, sorted((p, p.stat().st_mtime_ns) for p in pathlib.Path(d).rglob('*')))
            self.assertEqual('240', value(out, 'Forwards to learn from').strip())
            self.assertEqual('100%', value(out, 'Original found by the mark'))
            self.assertEqual('50%', value(out, 'Received e-mails that were forwarded'))
            self.assertEqual('2', value(out, '(5 people or more, used 3 times or more)'))
            self.assertRegex(out, r'Sender, subject and files\s+100%\s+100%')
            self.assertRegex(out, r'Always the most used people\s+100%\n')   # all the small ones go to one colleague
            self.assertRegex(out, r'Always the most used ones\s+0%\s+100%')   # they come in turn: the most used is never the next
            for private in ('@', 'example', 'Fwd: Ε', 'Εγκύκλιος', 'Office <', 'INBOX', 'Απεσταλ', 'mail.', d):
                self.assertNotIn(private, out)
            code, shown, _ = run(d, '--show-groups')
            self.assertIn('FOR YOU ONLY', shown)
            self.assertIn('Group 1: 30 people, used 80 times', shown)
            self.assertEqual(1, shown.count('school30@'))

    def test_each_kind_of_forward(self):
        when, later = START, START + datetime.timedelta(hours=1)
        got = ' <a@x.example.gr>'
        originals = [mail('A' + got, f'To: {OFFICE}', 'Πρόσκληση ημερίδας', when, 'o1@x'), mail('B <b@x.example.gr>', f'To: {OFFICE}', 'Πρόσκληση ημερίδας', when, 'o2@x')]
        to = 'To: c@x.example.gr'
        thunderbird = '-------- Προωθημένο μήνυμα --------\nΘέμα: \tΠρόσκληση\nΑπό: \tΚάποιος <Gone@x.example.gr>\n'
        outlook = '<p><b>From:</b> A &lt;<a href="mailto:a@x.example.gr">a@x.example.gr</a>&gt;<br><b>Subject:</b> x</p>'
        whole = (f'Content-Type: multipart/mixed; boundary="zz"\n\n--zz\nContent-Type: text/plain\n\nhi\n--zz\nContent-Type: message/rfc822\n\n'
                 'From: B <b@x.example.gr>\nMessage-ID: <o2@x>\nSubject: s\n\ntext\n--zz--\n')
        attached = mail(OFFICE, to, 'Fwd: κάτι άλλο', later, 'f4@x').split(b'Content-Type')[0] + whole.encode()
        sent = [
            mail(OFFICE, to, 'άλλο θέμα', later, 'f1@x', extra='X-Forwarded-Message-Id: <o1@x>\n'),                             # Thunderbird, subject changed
            mail(OFFICE, to, 'ΠΡΘ: Πρόσκληση ημερίδας', later, 'f2@x', body=outlook, html=True, transfer='base64'),               # Outlook: by subject, the right one of two
            mail(OFFICE, to, 'Fwd: Χαμένο', later, 'f3@x', body=thunderbird),                                                    # the original is gone
            attached,
            mail(OFFICE, 'To: undisclosed-recipients:;', 'FW: κρυφό', later, 'f5@x'),
            mail(OFFICE, f'To: {OFFICE}', 'FW: σε εμάς', later, 'f6@x'),
            mail(OFFICE, to, 'Fwd: σβησμένο', later, 'f7@x', deleted=True),
            mail(OFFICE, to, 'Re: ερώτηση', later, 'f8@x', body='-----Original Message-----\nFrom: q@x.example.gr'),              # an answer
            mail(OFFICE, to, 'Προωθητικές ενέργειες: νέα', later, 'f9@x'),
        ]
        with tempfile.TemporaryDirectory() as d:
            for name, mails in (('Inbox', originals), ('Sent', sent)):
                pathlib.Path(d, name).write_bytes(mbox(mails))
            found = {}
            for path, size, single, is_sent in fr.find_files([d])[0]:
                self.assertEqual(path.endswith('Sent'), is_sent)
                for m in fr.read_file(path, single, lambda n: None):
                    found[m.id] = m
        self.assertEqual(10, len(found))
        examples, n = fr.study(found.values(), {OFFICE})
        self.assertEqual((6, 1, 1, 4), tuple(n[k] for k in ('forwards', 'how mark', 'how attached', 'how subject')))
        self.assertEqual((2, 1, 1, 2), tuple(n[k] for k in ('by mark', 'by subject', 'by text', 'no sender')))
        self.assertEqual((1, 1), (n['no recipients'], n['only to ourselves']))
        # only the sent e-mails given: the attached original still says who had sent it (Codex review on #470)
        alone, n = fr.study([m for m in found.values() if m.sender == OFFICE], {OFFICE})
        self.assertEqual((0, 3), (n['by mark'], n['by text']))
        self.assertIn('a:b@x.example.gr', set().union(*(e.features for e in alone)))
        senders = [next((f for f in e.features if f.startswith('a:')), None) for e in examples]
        self.assertCountEqual(['a:a@x.example.gr', 'a:a@x.example.gr', 'a:gone@x.example.gr', 'a:b@x.example.gr'], senders)

    def test_reading_odd_files(self):
        when = START
        odd = mail('A <a@x.example.gr>', 'To: "Παπά, Άννα" <p@x.example.gr>,\n\tq@x.example.gr', 'x', when, 'm1@x', body='κείμενο\n\nFrom now on: nothing\nFrom the office\n\nFrom here\nplain')
        self.assertEqual(frozenset({'p@x.example.gr', 'q@x.example.gr'}), self.one(mbox([odd, odd]))[0].to)
        self.assertEqual(2, len(self.one(mbox([odd, odd]))))                   # «From …» inside a text does not cut it
        greek = 'From: a@x.example.gr\nSubject: Πρόγραμμα\nDate: rubbish\n\nx'.encode('cp1253')
        m = self.one(greek, single=True)[0]
        self.assertEqual(('προγραμμα', 0), (m.subject, m.when))
        self.assertEqual([], self.one(b'From - x\nnothing here\n'))
        self.assertEqual('θεμα', fr.bare('  10040/12-12-2026 FWD: Re[2]: ΠΡΘ: Θέμα'))
        part = 'Content-Disposition: attachment;\n filename*0*=utf-8\'\'%CE%86%CE%B4;\n filename*1*=%CE%B5%CE%B9%CE%B1.pdf\n'.encode()
        self.assertEqual('Άδεια.pdf', fr.file_name(part))

    def one(self, data, single=False):
        with tempfile.NamedTemporaryFile(delete=False) as f:
            f.write(data)
        try:
            return list(fr.read_file(f.name, single, lambda n: None))
        finally:
            os.unlink(f.name)

    def test_a_group_that_changes_a_little_stays_the_same_and_the_guess_never_sees_the_answer(self):
        d = fr.Destinations()
        self.assertEqual(d.add(frozenset(SCHOOLS[:20])), d.add(frozenset(SCHOOLS[:21])))
        self.assertNotEqual(d.add(frozenset(SCHOOLS[:20])), d.add(frozenset(SCHOOLS[:8])))
        self.assertIsNone(d.find(frozenset(SCHOOLS[:2])))
        # changed little by little until it is another group: the first set is no longer it (Codex review on #470)
        d = fr.Destinations()
        first = d.add(frozenset(SCHOOLS[:10]))
        self.assertEqual([first, first], [d.add(frozenset(SCHOOLS[1:11])), d.add(frozenset(SCHOOLS[2:12]))])
        self.assertIsNone(d.find(frozenset(SCHOOLS[:10])))
        self.assertEqual(first, d.find(frozenset(SCHOOLS[1:11])))
        # each e-mail goes to someone new: nothing can be right
        examples = []
        for i in range(60):
            e = fr.Example()
            e.when, e.to, e.features, e.known = i * 86400, frozenset({f'p{i}@x'}), {'t:same'}, True
            examples.append(e)
        r, _ = fr.evaluate(examples, 0.5)
        self.assertEqual((30, 0, 0, 0), (r['tested'], r['seen before'], r['all 3'], r['few all']))

    def test_the_people_offered_are_compared_with_simply_the_most_used_ones(self):
        examples = []
        for i in range(120):                       # twelve senders, each for a colleague of their own
            e = fr.Example()
            e.when, e.to, e.features, e.known = i * 86400, frozenset({f'p{i % 12}@x'}), {f'a:s{i % 12}@x', f't:word{i}'}, True
            examples.append(e)
        r, _ = fr.evaluate(examples, 0.5)
        self.assertEqual((60, 60, 60), (r['few'], r['few sender'], r['few all']))
        self.assertEqual((0, 0), (r['few most'], r['many']))   # in turn: the next one is never among the 5 most used

    def test_it_can_neither_write_nor_use_the_network(self):
        code = ('import sys; sys.path.insert(0, sys.argv[1]); import forward_report as f, os, socket\nf.guard()\n'
                'def no(g):\n    try: g()\n    except OSError: return\n    raise SystemExit("allowed")\n'
                'no(lambda: open(sys.argv[2], "a")); no(lambda: os.open(sys.argv[2], os.O_RDWR)); no(lambda: os.remove(sys.argv[2]))\n'
                'no(lambda: socket.create_connection(("127.0.0.1", 9), 1)); no(lambda: socket.gethostbyname("example.gr")); no(lambda: os.system("true"))\n'
                'open(sys.argv[2]).read(); print("ok")')
        with tempfile.TemporaryDirectory() as d:
            f = pathlib.Path(d, 'x')
            f.write_text('kept')
            p = subprocess.run([sys.executable, '-B', '-c', code, str(SCRIPT.parent), str(f)], capture_output=True, text=True)
            self.assertEqual(('ok', 'kept'), (p.stdout.strip(), f.read_text()), p.stderr)

    def test_mistakes_say_nothing_of_the_folders(self):
        code, out, err = run('/nowhere/Secret Folder')
        self.assertEqual(2, code)
        self.assertNotIn('Secret', out + err)
        with tempfile.TemporaryDirectory() as d:
            pathlib.Path(d, 'Archive').write_bytes(mbox([mail('A <a@x.example.gr>', 'To: b@x.example.gr', 'Fwd: x', START, 'm@x')]))
            pathlib.Path(d, 'old.pst').write_bytes(b'!BDN')
            code, out, _ = run(d)
            self.assertEqual(1, code)
            self.assertIn('--mine', out)
            self.assertRegex(out, r'Outlook files .*\s1\b')
            self.assertEqual(0, run(d, '--mine', 'A@x.example.gr')[0])


if __name__ == '__main__':
    unittest.main()
