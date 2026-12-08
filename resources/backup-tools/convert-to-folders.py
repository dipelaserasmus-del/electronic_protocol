#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ: ένα πλήρες αντίγραφο ασφαλείας ως κανονικοί φάκελοι (Linux, macOS).
Electronic Protocol ΘΗΣΕΑΣ: a full backup written out as ordinary folders (Linux, macOS).

P06: written by the application next to its full backups (the folder «full-backups»), so anyone who has that folder (a
USB disk, a copy) can read a backup without the application, Docker or the server. The same as `./ops.sh export-full`
(P05) and the page's «Εξαγωγή σε φακέλους»:

    <folder>/<backup name>/
      database.sql.gz   the database (mysqldump)
      files/<path>      every file under its real path in storage/app (attachments, trash, stamp, logo)
      manifest.json     the backup's list (every file's SHA-256)
      README.txt        what it is

Each file is copied from store/<ab>/<sha256> while its SHA-256 is computed and compared with the manifest. The backup
is only read, never changed. An encrypted backup (manifest.json.enc) cannot be read here: its key is in the server's
.env; use the page's «Εξαγωγή σε φακέλους» or `./ops.sh export-full`.

    python3 convert-to-folders.py                       asks which backup and where
    python3 convert-to-folders.py <name> <folder>       that backup into <folder>/<name>
    python3 convert-to-folders.py --list                the backups in this folder

Exit codes: 0 done; 1 stopped (nothing left behind); 2 written, but some files were missing or damaged (README.txt
lists them); 3 an encrypted backup.
Needs only Python 3.8+ (no extra packages). Windows: convert-to-folders.cmd (PowerShell) does the same.
"""

import datetime
import hashlib
import json
import os
import re
import shutil
import sys

FORMAT = 1
NAME = re.compile(r'^(full|plires)-\d{4}-\d{2}-\d{2}_\d{6}(-\d+)?$')
HASH = re.compile(r'^[0-9a-f]{64}$')
CHUNK = 1 << 20
VERSION = '1'


class Stop(Exception):
    """A reason to stop: said in Greek, nothing left behind"""

    def __init__(self, message, code=1):
        super().__init__(message)
        self.code = code


def say(text=''):
    print(text, flush=True)


def safe_path(path):
    """A path from a manifest that stays inside the folder written (as FullBackupExport::safePath)"""
    if not isinstance(path, str) or path == '' or path.startswith('/') or '\0' in path or '\\' in path:
        return False
    parts = path.split('/')
    return '..' not in parts and '.' not in parts and '' not in parts


def human(size):
    for unit in ('B', 'KB', 'MB', 'GB'):
        if size < 1024 or unit == 'GB':
            return ('%d %s' % (size, unit)) if unit == 'B' else ('%.1f %s' % (size, unit)).replace('.', ',')
        size /= 1024.0
    return str(size)


def backups(root):
    """name => 'plain' | 'encrypted' | 'damaged', newest first"""
    copies = os.path.join(root, 'copies')
    found = []
    if os.path.isdir(copies):
        for name in sorted(os.listdir(copies), reverse=True):
            folder = os.path.join(copies, name)
            if not NAME.match(name) or not os.path.isdir(folder):
                continue
            if os.path.isfile(os.path.join(folder, 'manifest.json')):
                found.append((name, 'plain'))
            elif os.path.isfile(os.path.join(folder, 'manifest.json.enc')):
                found.append((name, 'encrypted'))
            else:
                found.append((name, 'damaged'))
    return found


def read_manifest(folder):
    try:
        with open(os.path.join(folder, 'manifest.json'), 'rb') as f:
            manifest = json.loads(f.read().decode('utf-8'))
    except (OSError, ValueError) as e:
        raise Stop('Δεν διαβάζεται το manifest.json του αντιγράφου (%s).' % e)
    ok = isinstance(manifest, dict) and manifest.get('format') == FORMAT and isinstance(manifest.get('files'), list) \
        and isinstance(manifest.get('database'), dict) and isinstance(manifest['database'].get('file'), str) \
        and isinstance(manifest['database'].get('sha256'), str) \
        and os.path.basename(manifest['database']['file']) == manifest['database']['file'] \
        and manifest['database']['file'] not in ('', '.', '..')
    if ok:
        for f in manifest['files']:
            if not (isinstance(f, dict) and isinstance(f.get('path'), str) and isinstance(f.get('size'), int)
                    and isinstance(f.get('sha256'), str) and HASH.match(f['sha256'])):
                ok = False
                break
    if not ok:
        raise Stop('Το manifest.json του αντιγράφου είναι κατεστραμμένο ή άλλης μορφής.')
    return manifest


def create_new(path):
    """Opens a file created new, never over another: «name (2).ext» … when the name is taken (a disk that does not
    tell capitals apart, as macOS by default); returns (file, the path written)"""
    head, tail = os.path.split(path)
    stem, ext = os.path.splitext(tail)
    for n in range(1, 101):
        candidate = path if n == 1 else os.path.join(head, '%s (%d)%s' % (stem, n, ext))
        try:
            return open(candidate, 'xb'), candidate
        except FileExistsError:
            continue
    raise OSError('δεν βρέθηκε ελεύθερο όνομα για ' + path)


def copy_checked(source, dest, sha256):
    """Copies while hashing; returns the path written, or None (and nothing left) when the content is not the
    manifest's"""
    digest = hashlib.sha256()
    with open(source, 'rb') as src:
        out, written = create_new(dest)
        try:
            with out:
                while True:
                    chunk = src.read(CHUNK)
                    if not chunk:
                        break
                    digest.update(chunk)
                    out.write(chunk)
        except BaseException:
            os.remove(written)
            raise
    if digest.hexdigest() != sha256:
        os.remove(written)
        return None
    return written


def readme(name, manifest, total, bytes_written, renamed, missing, damaged):
    counts = manifest.get('counts') or {}
    lines = [
        'Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ: full backup %s, written out as an ordinary folder' % name,
        'Made: %s · converted: %s with convert-to-folders.py (version %s, without the application)' % (
            manifest.get('created_at', '?'), datetime.datetime.now().astimezone().isoformat(timespec='seconds'), VERSION),
        'Application version of the backup: %s (last migration %s)' % (
            manifest.get('app_commit') or 'unknown', manifest.get('last_migration', '?')),
        'Protocols: %s · attachments: %s · files: %d (%s)' % (
            counts.get('protocols', '?'), counts.get('attachments', '?'), total - len(missing) - len(damaged),
            human(bytes_written)),
        '',
        'database.sql.gz  the whole database (mysqldump). To look things up, load it into a separate database, e.g.',
        '                 gunzip -c database.sql.gz | mysql -u root -p --default-character-set=utf8mb4 lookup',
        'files/           every file under its path in storage/app: files/arxeio/<folder>/... are the attachments,',
        '                 files/trash/... the trash, files/stamp/... the stamp, files/brand/... the logo',
        'manifest.json    the backup\'s list: every file\'s path, SHA-256 (sha256sum), size and protocol year',
        '',
        'Not included: the .env file (passwords, APP_KEY); `./ops.sh backup` holds it.',
        'This folder holds the protocols and their attachments: keep it private.',
        'To put this backup back into the application use the backups page (Επαναφορά) or ./ops.sh restore-full,',
        'not this folder.',
    ]
    if missing or damaged:
        lines += ['', 'INCOMPLETE: %d file(s) were not copied.' % (len(missing) + len(damaged)),
                  'Missing from the store: the files of a year moved to the archive ΑΡΙΑΔΝΗ are no longer in the',
                  'backups (they are in its year packages); any other missing or damaged file: run «Έλεγχος» on the',
                  'backups page, or export this backup from the page or with ./ops.sh export-full.']
        lines += ['  missing  ' + p for p in missing] + ['  damaged  ' + p for p in damaged]
    if renamed:
        lines += ['', 'Written under another name (on this disk the name was taken by a file that differs only in capitals):']
        lines += ['  files/%s   is   %s' % (to, frm) for frm, to in renamed]
    return '\n'.join(lines) + '\n'


def convert(root, name, target):
    folder = os.path.join(root, 'copies', name)
    if not NAME.match(name) or not os.path.isdir(folder):
        raise Stop('Δεν υπάρχει αντίγραφο «%s» στο %s.' % (name, os.path.join(root, 'copies')))
    if not os.path.isfile(os.path.join(folder, 'manifest.json')):
        if os.path.isfile(os.path.join(folder, 'manifest.json.enc')):
            raise Stop('Το αντίγραφο %s είναι κρυπτογραφημένο: το κλειδί του είναι μόνο στον server. Ζητήστε '
                       '«Εξαγωγή σε φακέλους» στη σελίδα Αντίγραφα ασφαλείας, ή από τον διαχειριστή συστήματος '
                       '«./ops.sh export-full %s <φάκελος>».' % (name, name), 3)
        raise Stop('Το αντίγραφο %s δεν έχει manifest.json: είναι μισό ή κατεστραμμένο.' % name)
    manifest = read_manifest(folder)
    database = os.path.join(folder, manifest['database']['file'])
    if not os.path.isfile(database):
        raise Stop('Λείπει η βάση δεδομένων του αντιγράφου (%s).' % manifest['database']['file'])

    target = os.path.abspath(os.path.expanduser(target))
    os.makedirs(target, exist_ok=True)
    out = os.path.join(target, name)
    if os.path.lexists(out):
        raise Stop('Ο φάκελος %s υπάρχει ήδη: διαλέξτε άλλον ή διαγράψτε τον.' % out)
    if os.path.realpath(target).startswith(os.path.realpath(root) + os.sep) and \
            os.path.basename(os.path.realpath(target)) in ('copies', 'store'):
        raise Stop('Όχι μέσα στο copies/ ή στο store/ των αντιγράφων: διαλέξτε άλλον φάκελο.')
    need = os.path.getsize(database) + sum(f['size'] for f in manifest['files'])
    free = shutil.disk_usage(target).free
    if free < need + (64 << 20):
        raise Stop('Δεν χωράει: χρειάζονται %s, ελεύθερα %s στο %s.' % (human(need), human(free), target))

    partial = os.path.join(target, '.%s.partial' % name)
    if os.path.lexists(partial):
        shutil.rmtree(partial)   # left by a conversion cut off
    os.makedirs(os.path.join(partial, 'files'))
    try:
        say('Βάση δεδομένων…')
        if copy_checked(database, os.path.join(partial, 'database.sql.gz'), manifest['database']['sha256']) is None:
            raise Stop('Η βάση δεδομένων του αντιγράφου έχει αλλοιωθεί: κάντε «Έλεγχο» του αντιγράφου στη σελίδα.')
        shutil.copyfile(os.path.join(folder, 'manifest.json'), os.path.join(partial, 'manifest.json'))

        files_root = os.path.join(partial, 'files')
        total = len(manifest['files'])
        written = 0
        renamed, missing, damaged = [], [], []
        for i, f in enumerate(manifest['files']):
            path = f['path']
            if not safe_path(path):
                raise Stop('Μη αποδεκτή διαδρομή στο manifest: %s' % path)
            source = os.path.join(root, 'store', f['sha256'][:2], f['sha256'])
            if not os.path.isfile(source):
                missing.append(path)
                continue
            dest = os.path.join(files_root, *path.split('/'))
            os.makedirs(os.path.dirname(dest), exist_ok=True)
            done = copy_checked(source, dest, f['sha256'])
            if done is None:
                damaged.append(path)
                continue
            if done != dest:
                renamed.append((path, os.path.relpath(done, files_root).replace(os.sep, '/')))
            if isinstance(f.get('mtime'), int):
                try:
                    os.utime(done, (f['mtime'], f['mtime']))
                except OSError:
                    pass
            written += f['size']
            if (i + 1) % 500 == 0:
                say('Αρχεία: %d από %d…' % (i + 1, total))
        with open(os.path.join(partial, 'README.txt'), 'w', encoding='utf-8', newline='\n') as r:
            r.write(readme(name, manifest, total, written, renamed, missing, damaged))
        os.rename(partial, out)
    except BaseException:
        shutil.rmtree(partial, ignore_errors=True)
        raise
    return out, total, written, renamed, missing, damaged


def ask(question, default):
    try:
        answer = input('%s [%s]: ' % (question, default)).strip()
    except EOFError:
        answer = ''
    return answer or default


def default_target():
    for candidate in ('~/Desktop', '~/Επιφάνεια εργασίας', '~'):
        path = os.path.expanduser(candidate)
        if os.path.isdir(path):
            return path
    return os.getcwd()


def main(argv):
    root = os.path.dirname(os.path.abspath(__file__))
    args = [a for a in argv if not a.startswith('--')]
    if '--root' in argv:   # tests, or the script kept elsewhere: --root=<full-backups folder>
        pass
    for a in argv:
        if a.startswith('--root='):
            root = os.path.abspath(a[len('--root='):])
        elif a in ('-h', '--help'):
            say(__doc__)
            return 0
    found = backups(root)
    label = {'plain': '', 'encrypted': '  (κρυπτογραφημένο: μόνο από τη σελίδα ή το ops.sh)', 'damaged': '  (μισό ή κατεστραμμένο)'}
    if '--list' in argv:
        for name, kind in found:
            say(name + label[kind])
        return 0
    if not found:
        say('Δεν βρέθηκαν πλήρη αντίγραφα στο %s.' % os.path.join(root, 'copies'))
        say('Το αρχείο αυτό πρέπει να είναι στον φάκελο «full-backups», δίπλα στους φακέλους copies και store.')
        return 1
    if args:
        name = args[0]
    else:
        say('Πλήρη αντίγραφα στο %s (το νεότερο πρώτο):' % os.path.join(root, 'copies'))
        for n, (b, kind) in enumerate(found, 1):
            say('  %2d. %s%s' % (n, b, label[kind]))
        choice = ask('Ποιο αντίγραφο; (αριθμός ή όνομα)', '1')
        name = found[int(choice) - 1][0] if choice.isdigit() and 1 <= int(choice) <= len(found) else choice
    target = args[1] if len(args) > 1 else (ask('Σε ποιον φάκελο;', default_target()) if not args else None)
    if target is None:
        say('Δώστε και τον φάκελο: python3 convert-to-folders.py %s <φάκελος>' % name)
        return 1
    say('Μετατροπή του %s σε κανονικούς φακέλους στο %s (το αντίγραφο δεν αλλάζει)…' % (name, target))
    try:
        out, total, written, renamed, missing, damaged = convert(root, name, target)
    except Stop as e:
        say('ΣΤΑΜΑΤΗΣΕ: %s' % e)
        return e.code
    except OSError as e:
        say('ΣΤΑΜΑΤΗΣΕ: %s' % e)
        return 1
    except KeyboardInterrupt:
        say('ΣΤΑΜΑΤΗΣΕ: διακόπηκε· δεν έμεινε τίποτα μισό.')
        return 1
    say('Έτοιμο: %s (%d αρχεία, %s).' % (out, total - len(missing) - len(damaged), human(written)))
    if renamed:
        say('%d αρχεία γράφτηκαν με άλλο όνομα (το ίδιο όνομα με άλλα κεφαλαία· δείτε το README.txt).' % len(renamed))
    if missing or damaged:
        say('ΠΡΟΣΟΧΗ: %d αρχεία λείπουν και %d έχουν αλλοιωθεί στο αντίγραφο· δεν αντιγράφηκαν (δείτε το README.txt).'
            % (len(missing), len(damaged)))
        return 2
    return 0


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))
