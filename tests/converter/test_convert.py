#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
P06: the standalone full-backup converters (resources/backup-tools/) on synthetic full-backups folders, built here
the way the application writes them (FullBackups::make, format 1). Invented data only.

    CONVERTER=py         python tests/converter/test_convert.py -v      (default: this python, convert-to-folders.py)
    CONVERTER=pwsh       PowerShell 7, convert-to-folders.ps1
    CONVERTER=powershell Windows PowerShell 5.1, convert-to-folders.ps1
    CONVERTER=cmd        cmd /c convert-to-folders.cmd (Windows)

The tools are copied into each fixture root, as the application does, and run from there.
"""

import gzip
import hashlib
import json
import os
import shutil
import subprocess
import sys
import tempfile
import unittest

HERE = os.path.dirname(os.path.abspath(__file__))
TOOLS = os.path.normpath(os.path.join(HERE, '..', '..', 'resources', 'backup-tools'))
CONVERTER = os.environ.get('CONVERTER', 'py')
WINDOWS = os.name == 'nt'
NAME = 'full-2026-11-30_210000'
OLDER = 'full-2026-11-01_210000'


def sha(data):
    return hashlib.sha256(data).hexdigest()


def tree_hash(folder):
    """path => sha256 of every file under folder"""
    out = {}
    for base, _, files in os.walk(folder):
        for f in files:
            p = os.path.join(base, f)
            with open(p, 'rb') as h:
                out[os.path.relpath(p, folder)] = sha(h.read())
    return out


def case_insensitive(folder):
    probe = os.path.join(folder, 'CaseProbe')
    with open(probe, 'w'):
        pass
    try:
        return os.path.exists(os.path.join(folder, 'caseprobe'))
    finally:
        os.remove(probe)


class Backup:
    """A synthetic full backup in a full-backups root"""

    def __init__(self, root, name=NAME, years_rule=2, db_file='database.sql.gz'):
        self.root, self.name, self.years_rule, self.db_file = root, name, years_rule, db_file
        self.files = []        # dicts of the manifest
        self.contents = {}     # path => bytes
        self.database = gzip.compress(('-- MySQL dump (invented)\nCREATE TABLE t (id int);\n'
                                       '-- Dump completed on 2026-11-30 21:00:00\n').encode('utf-8'))

    def add(self, path, data, year=2025, mtime=1764000000):
        if isinstance(data, str):
            data = data.encode('utf-8')
        entry = {'path': path, 'sha256': sha(data), 'size': len(data)}
        if mtime is not None:
            entry['mtime'] = mtime
        entry['year'] = year
        self.files.append(entry)
        self.contents[path] = data
        return self

    def manifest(self):
        files = sorted(self.files, key=lambda f: f['path'])
        years = sorted({f['year'] for f in files if isinstance(f['year'], int)})
        return {
            'format': 1,
            'application': 'Ηλεκτρονικό Πρωτόκολλο',
            'name': self.name,
            'kind': 'manual',
            'created_at': '2026-11-30T21:00:00+02:00',
            'listed_at': 1764529200,
            'app_commit': 'abc1234',
            'last_migration': '2026_11_20_000000_invented',
            'env_included': False,
            'database': {'file': self.db_file, 'sha256': sha(self.database), 'size': len(self.database)},
            'years_rule': self.years_rule,
            'scope': {'years': years, 'detached_years': [], 'locked_years': []},
            'counts': {'protocols': 42, 'attachments': len(files), 'users': 3,
                       'protocols_per_year': {str(y): 1 for y in years}, 'files': len(files),
                       'bytes': sum(f['size'] for f in files), 'counts_exact': True},
            'store': 'store',
            'files': files,
        }

    def write(self, skip_store=(), damage_store=(), encrypted=False):
        folder = os.path.join(self.root, 'copies', self.name)
        os.makedirs(folder)
        manifest = self.manifest()
        raw = json.dumps(manifest, ensure_ascii=False, separators=(',', ':')).encode('utf-8')
        if encrypted:
            with open(os.path.join(folder, 'manifest.json.enc'), 'wb') as f:
                f.write(b'EPBKENC1' + os.urandom(64))
            with open(os.path.join(folder, 'database.sql.gz.enc'), 'wb') as f:
                f.write(b'EPBKENC1' + os.urandom(64))
            return raw
        with open(os.path.join(folder, 'manifest.json'), 'wb') as f:
            f.write(raw)
        with open(os.path.join(folder, self.db_file), 'wb') as f:
            f.write(self.database)
        for path, data in self.contents.items():
            if path in skip_store:
                continue
            h = sha(data)
            blob = os.path.join(self.root, 'store', h[:2], h)
            os.makedirs(os.path.dirname(blob), exist_ok=True)
            with open(blob, 'wb') as f:
                f.write(b'not what the manifest says' if path in damage_store else data)
        return raw


class ConverterTest(unittest.TestCase):

    def setUp(self):
        self.tmp = tempfile.mkdtemp(prefix='μετατροπή test ')
        self.addCleanup(shutil.rmtree, self.tmp, True)
        self.root = os.path.join(self.tmp, 'Δίσκος USB', 'full-backups')
        os.makedirs(os.path.join(self.root, 'store'))
        os.makedirs(os.path.join(self.root, 'copies'))
        os.makedirs(os.path.join(self.root, 'yearly'))
        for f in os.listdir(TOOLS):   # as the application: every tool into the root
            if os.path.isfile(os.path.join(TOOLS, f)):
                shutil.copy2(os.path.join(TOOLS, f), os.path.join(self.root, f))
        self.target = os.path.join(self.tmp, 'Επιφάνεια εργασίας')
        os.makedirs(self.target)

    # ---- running the converter

    def command(self, args):
        if CONVERTER == 'py':
            return [sys.executable, os.path.join(self.root, 'convert-to-folders.py')] + args
        if CONVERTER in ('pwsh', 'powershell'):
            return [CONVERTER, '-NoProfile', '-ExecutionPolicy', 'Bypass', '-File',
                    os.path.join(self.root, 'convert-to-folders.ps1')] + args
        if CONVERTER == 'cmd':
            # «/s /c "…"»: cmd takes off only the outer quotes, so the quoted paths with spaces stay whole
            line = subprocess.list2cmdline([os.path.join(self.root, 'convert-to-folders.cmd')] + args)
            return 'cmd /d /s /c "%s"' % line
        raise ValueError('CONVERTER=' + CONVERTER)

    def run_tool(self, *args, stdin=''):
        env = dict(os.environ, PYTHONIOENCODING='utf-8')
        done = subprocess.run(self.command(list(args)), input=stdin.encode('utf-8'), stdout=subprocess.PIPE,
                              stderr=subprocess.STDOUT, cwd=self.tmp, env=env, timeout=300)
        out = done.stdout.decode('utf-8', 'replace').replace('\ufeff', '').replace('\r\n', '\n')
        return done.returncode, out

    def list_option(self):
        return '--list' if CONVERTER == 'py' else '-List'

    def convert(self, name=NAME, expect=0):
        code, out = self.run_tool(name, self.target)
        self.assertEqual(expect, code, out)
        return os.path.join(self.target, name), out

    def read(self, path, binary=False):
        with open(path, 'rb') as f:
            data = f.read()
        return data if binary else data.decode('utf-8')

    def assertNothingLeft(self):
        self.assertEqual([], os.listdir(self.target))

    # ---- cases

    def test_greek_paths_duplicates_trash_and_stamp(self):
        b = Backup(self.root)
        b.add('arxeio/2025/Φάκελος με κενά/Απόφαση δημάρχου.pdf', '%PDF-1.4 invented decision')
        b.add('arxeio/2025/Φάκελος με κενά/υπο φάκελος/αντίγραφο ίδιο.pdf', '%PDF-1.4 invented decision')
        b.add('arxeio/2024/report.docx', 'invented docx', year=2024, mtime=1700000000)
        b.add('trash/2025/διαγραμμένο.txt', 'invented trash')
        b.add('stamp/stamp.png', b'\x89PNG invented stamp', year=None)
        raw = b.write()
        before = tree_hash(self.root)

        out, said = self.convert()

        self.assertIn('Έτοιμο', said)
        for path, data in b.contents.items():
            self.assertEqual(data, self.read(os.path.join(out, 'files', *path.split('/')), True), path)
        self.assertEqual(sorted(['database.sql.gz', 'files', 'manifest.json', 'README.txt']), sorted(os.listdir(out)))
        self.assertEqual(b.database, self.read(os.path.join(out, 'database.sql.gz'), True))
        self.assertIn(b'-- Dump completed', gzip.decompress(self.read(os.path.join(out, 'database.sql.gz'), True)))
        self.assertEqual(raw, self.read(os.path.join(out, 'manifest.json'), True), 'the manifest as it is')
        self.assertEqual(before, tree_hash(self.root), 'the backup is not changed')
        self.assertEqual([NAME], os.listdir(self.target), 'no partial folder left')
        # mtimes from the manifest
        self.assertEqual(1700000000, int(os.stat(os.path.join(out, 'files', 'arxeio', '2024', 'report.docx')).st_mtime))
        self.assertEqual(1764000000, int(os.stat(os.path.join(out, 'files', 'trash', '2025', 'διαγραμμένο.txt')).st_mtime))

        readme = self.read(os.path.join(out, 'README.txt'))
        self.assertFalse(readme.startswith('\ufeff'))
        self.assertIn('full backup %s, written out as an ordinary folder' % NAME, readme)
        self.assertIn('Protocols: 42 · attachments: 5 · files: 5', readme)
        self.assertIn('Application version of the backup: abc1234 (last migration 2026_11_20_000000_invented)', readme)
        self.assertIn('database.sql.gz  the whole database', readme)
        self.assertIn('keep it private', readme)
        self.assertIn('./ops.sh restore-full', readme)
        self.assertIn('Not included: the .env file', readme)
        self.assertNotIn('INCOMPLETE', readme)
        self.assertNotIn('ΑΡΙΑΔΝΗ', readme)

    def test_list(self):
        Backup(self.root, OLDER).add('arxeio/a.pdf', 'a').write()
        Backup(self.root, NAME).add('arxeio/a.pdf', 'a').write()
        Backup(self.root, 'full-2026-11-15_210000').add('arxeio/b.pdf', 'b').write(encrypted=True)
        os.makedirs(os.path.join(self.root, 'copies', '.full-2026-12-01_000000.partial'))   # in flight: not listed
        code, out = self.run_tool(self.list_option())
        self.assertEqual(0, code, out)
        lines = [l for l in out.splitlines() if l.strip()]
        self.assertEqual(3, len(lines), out)
        self.assertTrue(lines[0].startswith(NAME), out)
        self.assertTrue(lines[1].startswith('full-2026-11-15_210000') and 'κρυπτογραφημένο' in lines[1], out)
        self.assertTrue(lines[2].startswith(OLDER), out)

    def test_interactive(self):
        Backup(self.root, OLDER).add('arxeio/old.pdf', 'old').write()
        Backup(self.root, NAME).add('arxeio/new.pdf', 'new').write()
        # an ASCII folder typed in (a Greek one through a pipe depends on the console's code page)
        typed = tempfile.mkdtemp(prefix='typed-')
        self.addCleanup(shutil.rmtree, typed, True)
        code, out = self.run_tool(stdin='2\n%s\n' % typed)
        self.assertEqual(0, code, out)
        self.assertIn('(το νεότερο πρώτο)', out)
        self.assertLess(out.index(NAME), out.index(OLDER), 'newest first')
        self.assertEqual(b'old', self.read(os.path.join(typed, OLDER, 'files', 'arxeio', 'old.pdf'), True))

    def test_interactive_quoted_folder(self):
        # P06 review: a folder dragged into a terminal ('…') or pasted from Explorer's «Copy as path» ("…")
        Backup(self.root, NAME).add('arxeio/new.pdf', 'new').write()
        typed = tempfile.mkdtemp(prefix='typed quoted ')
        self.addCleanup(shutil.rmtree, typed, True)
        quote = '"' if WINDOWS else "'"
        code, out = self.run_tool(stdin='1\n%s%s%s\n' % (quote, typed, quote))
        self.assertEqual(0, code, out)
        self.assertEqual(b'new', self.read(os.path.join(typed, NAME, 'files', 'arxeio', 'new.pdf'), True))
        self.assertNothingLeft()   # nothing under the current folder's quoted name either
        self.assertEqual(sorted(['Δίσκος USB', 'Επιφάνεια εργασίας']), sorted(os.listdir(self.tmp)))

    def test_third_word_refused(self):
        # P06 review: a folder with a space not in quotes is two words; PowerShell would have bound the second to -Root
        Backup(self.root).add('arxeio/a.pdf', 'a').write()
        code, out = self.run_tool(NAME, os.path.join(self.tmp, 'Νέος'), 'φάκελος')
        self.assertEqual(1, code, out)
        self.assertIn('Δώστε το αντίγραφο και τον φάκελο', out)
        self.assertIn('εισαγωγικά', out)
        self.assertNothingLeft()
        self.assertFalse(os.path.exists(os.path.join(self.tmp, 'Νέος')))

    def test_long_paths(self):
        # P06 review: a file whose whole path is past Windows' 260 characters (each name under 255 bytes)
        # (no name ends in a space: Windows trims those, which test_windows_invalid_names covers, not this test)
        deep = 'arxeio/%s/%s/%s.pdf' % ('Φ' * 60, ' '.join(['ΣΥΝΗΜΜΕΝΟ'] * 6), ' '.join(['απάντηση στο αίτημα'] * 5))
        b = Backup(self.root).add(deep, 'deep').add('arxeio/short.pdf', 'short')
        b.write()
        out, said = self.convert()
        self.assertGreater(len(os.path.join(out, 'files', *deep.split('/'))), 260)
        path = os.path.join(out, 'files', *deep.split('/'))
        if WINDOWS:
            path = '\\\\?\\' + os.path.abspath(path)
        self.assertEqual(b'deep', self.read(path, True))
        self.assertEqual([NAME], os.listdir(self.target))

    def test_existing_target_refused(self):
        Backup(self.root).add('arxeio/a.pdf', 'a').write()
        os.makedirs(os.path.join(self.target, NAME))
        with open(os.path.join(self.target, NAME, 'mine.txt'), 'w') as f:
            f.write('kept')
        before = tree_hash(self.target)
        code, out = self.run_tool(NAME, self.target)
        self.assertEqual(1, code, out)
        self.assertIn('υπάρχει ήδη', out)
        self.assertEqual(before, tree_hash(self.target))
        self.assertEqual([NAME], os.listdir(self.target))

    def test_path_escaping_refused(self):
        b = Backup(self.root).add('arxeio/a.pdf', 'a').add('arxeio/../../escaped.txt', 'evil')
        b.write()
        code, out = self.run_tool(NAME, self.target)
        self.assertEqual(1, code, out)
        self.assertIn('Μη αποδεκτή διαδρομή', out)
        self.assertNothingLeft()
        self.assertFalse(os.path.exists(os.path.join(self.tmp, 'escaped.txt')))
        self.assertFalse(os.path.exists(os.path.join(self.target, '..', 'escaped.txt')))

    def test_missing_target_folder_created_and_removed_on_stop(self):
        b = Backup(self.root).add('arxeio/a.pdf', 'a').add('/abs.txt', 'evil')
        b.write()
        target = os.path.join(self.tmp, 'νέος', 'φάκελος')
        code, out = self.run_tool(NAME, target)
        self.assertEqual(1, code, out)
        self.assertFalse(os.path.exists(os.path.join(self.tmp, 'νέος')), 'the folders made for it are removed')

    def check_incomplete(self, missing=(), damaged=()):
        b = Backup(self.root)
        b.add('arxeio/good.pdf', 'good').add('arxeio/bad.pdf', 'bad').add('arxeio/zz.pdf', 'last')
        b.write(skip_store=missing, damage_store=damaged)
        out, said = self.convert(expect=2)
        self.assertIn('ΠΡΟΣΟΧΗ', said)
        self.assertEqual(b'good', self.read(os.path.join(out, 'files', 'arxeio', 'good.pdf'), True))
        self.assertEqual(b'last', self.read(os.path.join(out, 'files', 'arxeio', 'zz.pdf'), True))
        self.assertFalse(os.path.exists(os.path.join(out, 'files', 'arxeio', 'bad.pdf')))
        readme = self.read(os.path.join(out, 'README.txt'))
        self.assertIn('INCOMPLETE: 1 file(s)', readme)
        self.assertIn('files: 2', readme)
        return readme

    def test_damaged_store_file(self):
        self.assertIn('  damaged  arxeio/bad.pdf', self.check_incomplete(damaged=('arxeio/bad.pdf',)))

    def test_missing_store_file(self):
        self.assertIn('  missing  arxeio/bad.pdf', self.check_incomplete(missing=('arxeio/bad.pdf',)))

    def test_released_year_left_out(self):
        b = Backup(self.root)
        b.add('arxeio/2019/a.pdf', 'a 2019', year=2019).add('arxeio/2019/b.pdf', 'b 2019', year=2019)
        b.add('arxeio/2019/c.pdf', 'c 2019', year=2019)
        b.add('arxeio/2020/d.pdf', 'd 2020', year=2020).add('arxeio/2025/e.pdf', 'e 2025', year=2025)
        b.write(skip_store=('arxeio/2019/a.pdf',))   # released: gone from the store, or still there (shared content)
        with open(os.path.join(self.root, 'detached-years.json'), 'w', encoding='utf-8') as f:
            json.dump({'format': 1, 'years': {
                '2019': {'state': 'removed', 'changed_at': '2026-11-01T10:00:00+02:00', 'digest': 'x'},
                '2020': {'state': 'locked', 'changed_at': '2026-11-01T10:00:00+02:00'},
                '2018': {'state': 'removed', 'changed_at': '2026-11-01T10:00:00+02:00'},
            }, 'hmac': 'invented'}, f)

        out, said = self.convert()

        self.assertFalse(os.path.exists(os.path.join(out, 'files', 'arxeio', '2019')))
        self.assertEqual(b'd 2020', self.read(os.path.join(out, 'files', 'arxeio', '2020', 'd.pdf'), True))
        expected = b.manifest()
        expected['files'] = [f for f in expected['files'] if f['year'] != 2019]
        expected['database']['file'] = 'database.sql.gz'
        expected['released'] = {'2019': 3}
        pairs = lambda raw: json.loads(raw, object_pairs_hook=lambda p: p)   # keys in order
        self.assertEqual(pairs(json.dumps(expected, ensure_ascii=False)),
                         pairs(self.read(os.path.join(out, 'manifest.json'))))
        readme = self.read(os.path.join(out, 'README.txt'))
        self.assertIn('Without the files of the years detached to the archive ΑΡΙΑΔΝΗ (in its year packages): '
                      '2019 (3 files).', readme)
        self.assertIn('files: 2', readme)
        self.assertNotIn('INCOMPLETE', readme)

    def test_released_needs_years_rule_2(self):
        b = Backup(self.root, years_rule=1).add('arxeio/2019/a.pdf', 'a 2019', year=2019)
        raw = b.write()
        with open(os.path.join(self.root, 'detached-years.json'), 'w', encoding='utf-8') as f:
            json.dump({'format': 1, 'years': {'2019': {'state': 'removed'}}, 'hmac': 'invented'}, f)
        out, _ = self.convert()
        self.assertTrue(os.path.isfile(os.path.join(out, 'files', 'arxeio', '2019', 'a.pdf')))
        self.assertEqual(raw, self.read(os.path.join(out, 'manifest.json'), True))

    def test_encrypted(self):
        Backup(self.root).add('arxeio/a.pdf', 'a').write(encrypted=True)
        before = tree_hash(self.root)
        code, out = self.run_tool(NAME, self.target)
        self.assertEqual(3, code, out)
        self.assertIn('κρυπτογραφημένο', out)
        self.assertIn('Εξαγωγή σε φακέλους', out)
        self.assertIn('./ops.sh export-full %s' % NAME, out)
        self.assertNothingLeft()
        self.assertEqual(before, tree_hash(self.root))

    def test_unknown_backup(self):
        Backup(self.root).add('arxeio/a.pdf', 'a').write()
        code, out = self.run_tool('full-2020-01-01_000000', self.target)
        self.assertEqual(1, code, out)
        self.assertIn('Δεν υπάρχει αντίγραφο', out)
        self.assertNothingLeft()

    def test_legacy_database_name(self):
        b = Backup(self.root, db_file='vasi.sql.gz').add('arxeio/a.pdf', 'a')
        raw = b.write()
        out, _ = self.convert()
        self.assertEqual(b.database, self.read(os.path.join(out, 'database.sql.gz'), True))
        self.assertFalse(os.path.exists(os.path.join(out, 'vasi.sql.gz')))
        self.assertEqual(raw, self.read(os.path.join(out, 'manifest.json'), True))

    def test_case_clash(self):
        b = Backup(self.root).add('arxeio/Report.pdf', 'upper').add('arxeio/report.pdf', 'lower')
        b.write()
        out, said = self.convert()
        folder = os.path.join(out, 'files', 'arxeio')
        readme = self.read(os.path.join(out, 'README.txt'))
        if case_insensitive(self.target):
            self.assertEqual(sorted(['Report.pdf', 'report (2).pdf']), sorted(os.listdir(folder)))
            self.assertEqual(b'lower', self.read(os.path.join(folder, 'report (2).pdf'), True))
            self.assertIn('differs only in capitals', readme)
            self.assertIn('  files/arxeio/report (2).pdf   is   arxeio/report.pdf', readme)
        else:
            self.assertEqual(sorted(['Report.pdf', 'report.pdf']), sorted(os.listdir(folder)))
            self.assertEqual(b'lower', self.read(os.path.join(folder, 'report.pdf'), True))
            self.assertNotIn('another name', readme)

    def test_windows_invalid_names(self):
        b = Backup(self.root).add('arxeio/a:b?.pdf', 'colon').add('arxeio/CON.txt', 'device')
        b.add('arxeio/τέλος. ', 'trailing')
        b.write()
        out, said = self.convert()
        folder = os.path.join(out, 'files', 'arxeio')
        readme = self.read(os.path.join(out, 'README.txt'))
        if WINDOWS:
            self.assertEqual(b'colon', self.read(os.path.join(folder, 'a_b_.pdf'), True))
            self.assertEqual(b'device', self.read(os.path.join(folder, '_CON.txt'), True))
            self.assertEqual(b'trailing', self.read(os.path.join(folder, 'τέλος'), True))
            self.assertIn('Windows does not allow', readme)
            self.assertIn('  files/arxeio/a_b_.pdf   is   arxeio/a:b?.pdf', readme)
            self.assertIn('  files/arxeio/_CON.txt   is   arxeio/CON.txt', readme)
        else:
            self.assertEqual(sorted(['a:b?.pdf', 'CON.txt', 'τέλος. ']), sorted(os.listdir(folder)))
            self.assertNotIn('another name', readme)

    def test_no_backups(self):
        code, out = self.run_tool(self.list_option())
        self.assertEqual(0, code, out)
        self.assertEqual('', out.strip())
        code, out = self.run_tool(stdin='\n\n')
        self.assertEqual(1, code, out)
        self.assertIn('Δεν βρέθηκαν πλήρη αντίγραφα', out)


if __name__ == '__main__':
    unittest.main()
