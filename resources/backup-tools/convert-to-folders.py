#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ: ένα πλήρες αντίγραφο ασφαλείας ως κανονικοί φάκελοι, χωρίς την εφαρμογή.
Electronic Protocol ΘΗΣΕΑΣ: a full backup written out as ordinary folders, without the application.

    python3 convert-to-folders.py                    ρωτά ποιο αντίγραφο και πού / asks which backup and where
    python3 convert-to-folders.py <όνομα> <φάκελος>  το αντίγραφο στο <φάκελος>/<όνομα> / that backup into <folder>/<name>
    python3 convert-to-folders.py --list             τα αντίγραφα αυτού του φακέλου / the backups in this folder
    python3 convert-to-folders.py --root=<φάκελος>   αντίγραφα άλλου φακέλου full-backups / another full-backups folder

Γράφει / writes  <φάκελος>/<όνομα>/{database.sql.gz, files/<διαδρομή>, manifest.json, README.txt}.
Το αντίγραφο μόνο διαβάζεται, δεν αλλάζει. / The backup is only read, never changed.
Κρυπτογραφημένο αντίγραφο: από τη σελίδα («Εξαγωγή σε φακέλους») ή με ./ops.sh export-full <όνομα> <φάκελος>.

Κωδικοί εξόδου / exit codes: 0 έτοιμο / done; 1 σταμάτησε, δεν έμεινε τίποτα / stopped, nothing left behind;
2 γράφτηκε, αλλά κάποια αρχεία έλειπαν ή είχαν αλλοιωθεί (README.txt) / written, some files missing or damaged;
3 κρυπτογραφημένο / encrypted.
Χρειάζεται μόνο Python 3.8+. Windows: convert-to-folders.cmd (PowerShell) κάνει το ίδιο.
"""

# P06 (owner, 2026-12-08): written by the application into every full-backups folder, so anyone who has that folder
# (a USB disk, a copy) can read a backup without the application, Docker or the server. The same result as
# `./ops.sh export-full` and the page's «Εξαγωγή σε φακέλους» (FullBackupExport, P05): every file is copied from
# store/<ab>/<sha256> while its SHA-256 is computed and compared with the manifest, through «.<name>.partial»; files
# are only ever created new («name (2).ext» when a name is taken); the files of the years detached and removed to
# ΑΡΙΑΔΝΗ (detached-years.json) are left out and named in the README. Unlike the export, a missing or damaged file
# does not stop it: the rest is written and the README lists what is not there (exit code 2).

import datetime
import hashlib
import json
import os
import re
import shlex
import shutil
import sys

FORMAT = 1
NAME = re.compile(r'^(full|plires)-\d{4}-\d{2}-\d{2}_\d{6}(-\d+)?$')
HASH = re.compile(r'^[0-9a-f]{64}$')
CHUNK = 1 << 20
MARGIN = 64 << 20
VERSION = '1'
WINDOWS = os.name == 'nt'
# P06: names Windows does not allow (on Windows only; elsewhere every name is written as it is)
BAD_CHARS = re.compile(r'[<>:"|?*\\\x00-\x1f]')
DEVICES = {'CON', 'PRN', 'AUX', 'NUL'} | {'COM%d' % i for i in range(1, 10)} | {'LPT%d' % i for i in range(1, 10)}


class Stop(Exception):
    """A reason to stop, said in Greek; nothing is left behind"""

    def __init__(self, message, code=1):
        super().__init__(message)
        self.code = code


def say(text=''):
    print(text, flush=True)


def safe_path(path):
    """A path from a manifest that stays inside the folder written (the same rule as FullBackupExport::safePath)"""
    if not isinstance(path, str) or path == '' or path.startswith('/') or '\0' in path:
        return False
    parts = path.split('/')
    return '..' not in parts and '.' not in parts


def windows_name(part):
    """A name Windows can create: bad characters → «_», no trailing dot or space, «_CON» for a device name"""
    fixed = BAD_CHARS.sub('_', part).rstrip('. ') or '_'
    if fixed.split('.')[0].upper() in DEVICES:
        fixed = '_' + fixed
    return fixed


def longpath(path):
    """Windows: an absolute path past 260 characters needs «\\\\?\\»"""
    if not WINDOWS or path.startswith('\\\\?\\'):
        return path
    path = os.path.abspath(path)
    return '\\\\?\\UNC\\' + path[2:] if path.startswith('\\\\') else '\\\\?\\' + path


def human(size):
    """As FileBadge::size: «12 KB», «3,4 MB», «1.234 MB»"""
    units = ['B', 'KB', 'MB', 'GB']
    i = 0
    value = float(size)
    while value >= 1024 and i < len(units) - 1:
        value /= 1024
        i += 1
    decimals = 1 if i >= 2 and value < 10 else 0
    text = '{:,.{}f}'.format(value, decimals)
    return text.replace(',', ' ').replace('.', ',').replace(' ', '.') + ' ' + units[i]


def sort_key(name):
    return name.split('-', 1)[1]   # the date: «plires-…» (older) and «full-…» in time order


def backups(root):
    """[(name, 'plain' | 'encrypted' | 'damaged')], newest first"""
    copies = os.path.join(root, 'copies')
    found = []
    if os.path.isdir(copies):
        for name in os.listdir(copies):
            folder = os.path.join(copies, name)
            if not NAME.match(name) or not os.path.isdir(folder):
                continue
            if os.path.isfile(os.path.join(folder, 'manifest.json')):
                found.append((name, 'plain'))
            elif os.path.isfile(os.path.join(folder, 'manifest.json.enc')):
                found.append((name, 'encrypted'))
            else:
                found.append((name, 'damaged'))
    found.sort(key=lambda b: sort_key(b[0]), reverse=True)
    return found


def read_manifest(folder):
    """The manifest, checked as FullBackups::readManifest does"""
    try:
        with open(os.path.join(folder, 'manifest.json'), 'rb') as f:
            raw = f.read()
        manifest = json.loads(raw.decode('utf-8'))
    except (OSError, ValueError) as e:
        raise Stop('Δεν διαβάζεται το manifest.json του αντιγράφου (%s).' % e)
    db = manifest.get('database') if isinstance(manifest, dict) else None
    ok = isinstance(manifest, dict) and manifest.get('format') == FORMAT and isinstance(manifest.get('files'), list) \
        and isinstance(db, dict) and isinstance(db.get('file'), str) and isinstance(db.get('sha256'), str) \
        and db['file'] not in ('', '.', '..') and '/' not in db['file'] and '\\' not in db['file']
    if ok:
        for f in manifest['files']:
            if not (isinstance(f, dict) and isinstance(f.get('path'), str) and is_int(f.get('size'))
                    and isinstance(f.get('sha256'), str) and HASH.match(f['sha256'])):
                ok = False
                break
    if not ok:
        raise Stop('Το manifest.json του αντιγράφου είναι κατεστραμμένο ή άλλης μορφής.')
    return manifest, raw


def is_int(value):
    return isinstance(value, int) and not isinstance(value, bool)


def removed_years(root):
    """AR01c: the years whose state is «removed» in <root>/detached-years.json (its hmac needs APP_KEY: not checked)"""
    try:
        with open(os.path.join(root, 'detached-years.json'), 'rb') as f:
            ledger = json.loads(f.read().decode('utf-8'))
        years = ledger.get('years') or {}
        return {int(y) for y, entry in years.items() if isinstance(entry, dict) and entry.get('state') == 'removed'}
    except (OSError, ValueError, AttributeError, TypeError):
        return set()


def filter_manifest(manifest, removed):
    """As DetachedYears::filterManifest: the files of removed years left out, «released» => {year: files}"""
    if not removed or not is_int(manifest.get('years_rule', 1)) or manifest.get('years_rule', 1) < 2:
        return manifest
    files, released = [], {}
    for f in manifest['files']:
        if is_int(f.get('year')) and f['year'] in removed:
            released[f['year']] = released.get(f['year'], 0) + 1
            continue
        files.append(f)
    if not released:
        return manifest
    filtered = dict(manifest)
    filtered['files'] = files
    filtered['database'] = dict(manifest['database'], file='database.sql.gz')
    filtered['released'] = {str(y): released[y] for y in sorted(released)}
    return filtered


def create_new(path):
    """A file created new, never over another: «name (2).ext» … when the name is taken (a disk that does not tell
    capitals apart); returns (file, the path written)"""
    head, tail = os.path.split(path)
    stem, ext = os.path.splitext(tail)
    for n in range(1, 101):
        candidate = path if n == 1 else os.path.join(head, '%s (%d)%s' % (stem, n, ext))
        try:
            return open(candidate, 'xb'), candidate
        except FileExistsError:
            continue
    raise OSError('δεν βρέθηκε ελεύθερο όνομα για %s' % path)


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


def readme(name, manifest, bytes_written, clashes, renamed, missing, damaged):
    counts = manifest.get('counts') if isinstance(manifest.get('counts'), dict) else {}
    lines = [
        'Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ: full backup %s, written out as an ordinary folder' % name,
        'Made: %s · converted: %s with convert-to-folders.py (version %s, without the application)' % (
            manifest.get('created_at', '?'), datetime.datetime.now().astimezone().isoformat(timespec='seconds'), VERSION),
        'Application version of the backup: %s (last migration %s)' % (
            manifest.get('app_commit') or 'unknown', manifest.get('last_migration', '?')),
        'Protocols: %s · attachments: %s · files: %d (%s)' % (
            counts.get('protocols', '?'), counts.get('attachments', '?'),
            len(manifest['files']) - len(missing) - len(damaged), human(bytes_written)),
        '',
        'database.sql.gz  the whole database (mysqldump). To look things up, load it into a separate database, e.g.',
        '                 gunzip -c database.sql.gz | mysql -u root -p --default-character-set=utf8mb4 lookup',
        'files/           every file under its path in storage/app: files/arxeio/<folder>/... are the attachments,',
        '                 files/trash/... the trash, files/stamp/... the stamp, files/brand/... the logo',
        'manifest.json    the backup\'s list: every file\'s path, SHA-256 (sha256sum), size and protocol year',
        '',
        'Not included: the .env file (passwords, APP_KEY); `./ops.sh backup` holds it.',
    ]
    if manifest.get('released'):
        lines.append('Without the files of the years detached to the archive ΑΡΙΑΔΝΗ (in its year packages): '
                     + ', '.join('%s (%d files)' % (y, n) for y, n in manifest['released'].items())
                     + '. The database still holds their rows; a restore removes them again.')
    lines += [
        'This folder holds the protocols and their attachments: keep it private.',
        'To put this backup back into the application use the backups page (Επαναφορά) or ./ops.sh restore-full,',
        'not this folder.',
    ]
    if missing or damaged:
        lines += ['', 'INCOMPLETE: %d file(s) of the backup were not copied (missing from store/ or damaged there).'
                  % (len(missing) + len(damaged)),
                  'Run «Έλεγχος» for this backup on the backups page, or export it from the page or with',
                  './ops.sh export-full.']
        lines += ['  missing  ' + p for p in missing] + ['  damaged  ' + p for p in damaged]
    if clashes:
        lines += ['', 'Written under another name (on this disk the name was taken by a file that differs only in capitals):']
        lines += ['  files/%s   is   %s' % (to, frm) for frm, to in clashes]
    if renamed:
        lines += ['', 'Written under another name (Windows does not allow the name or some of its characters):']
        lines += ['  files/%s   is   %s' % (to, frm) for frm, to in renamed]
    return '\n'.join(lines) + '\n'


def inside(path, folder):
    path, folder = os.path.normcase(os.path.realpath(path)), os.path.normcase(os.path.realpath(folder))
    return path == folder or path.startswith(folder.rstrip(os.sep) + os.sep)


def convert(root, name, target):
    """Writes <target>/<name>; returns (folder, files, bytes, clashes, renamed, missing, damaged)"""
    copies = os.path.join(root, 'copies')
    folder = os.path.join(copies, name)
    if not NAME.match(name) or not os.path.isdir(folder):
        raise Stop('Δεν υπάρχει αντίγραφο «%s» στο %s.' % (name, copies))
    if not os.path.isfile(os.path.join(folder, 'manifest.json')):
        if os.path.isfile(os.path.join(folder, 'manifest.json.enc')):
            raise Stop('Το αντίγραφο %s είναι κρυπτογραφημένο: το κλειδί του είναι μόνο στον server. Ένας διαχειριστής '
                       'της εφαρμογής το γράφει σε φακέλους από τη σελίδα Αντίγραφα ασφαλείας («Εξαγωγή σε φακέλους»), '
                       'ή ο διαχειριστής συστήματος με «./ops.sh export-full %s <φάκελος>».' % (name, name), 3)
        raise Stop('Το αντίγραφο %s δεν έχει manifest.json: είναι μισό ή κατεστραμμένο.' % name)
    manifest, raw = read_manifest(folder)
    if 'encryption' in manifest:
        raise Stop('Το αντίγραφο %s είναι κρυπτογραφημένο: γράψτε το σε φακέλους από τη σελίδα Αντίγραφα ασφαλείας '
                   '(«Εξαγωγή σε φακέλους») ή με «./ops.sh export-full %s <φάκελος>».' % (name, name), 3)
    database = os.path.join(folder, manifest['database']['file'])
    if not os.path.isfile(database):
        raise Stop('Λείπει η βάση δεδομένων του αντιγράφου (%s).' % manifest['database']['file'])
    exported = filter_manifest(manifest, removed_years(root))

    target = os.path.abspath(os.path.expanduser(target))
    if inside(target, copies) or inside(target, os.path.join(root, 'store')):
        raise Stop('Όχι μέσα στο copies/ ή στο store/ των αντιγράφων: διαλέξτε άλλον φάκελο.')
    out = os.path.join(target, name)
    if os.path.lexists(out):
        raise Stop('Ο φάκελος %s υπάρχει ήδη: διαλέξτε άλλον ή διαγράψτε τον.' % out)
    made = []   # the target folders created here, removed again when stopped
    probe = target
    while not os.path.isdir(probe):
        if os.path.lexists(probe):
            raise Stop('Το %s δεν είναι φάκελος.' % probe)
        made.append(probe)
        parent = os.path.dirname(probe)
        if parent == probe:
            break
        probe = parent
    need = os.path.getsize(database) + sum(f['size'] for f in exported['files'])
    try:
        free = shutil.disk_usage(probe).free
    except OSError:
        free = None
    if free is not None and free < need + MARGIN:
        raise Stop('Δεν χωράει: χρειάζονται %s, ελεύθερα %s στο %s.' % (human(need), human(free), probe))

    partial = os.path.join(target, '.%s.partial' % name)
    xpartial = longpath(partial)
    try:
        os.makedirs(longpath(target), exist_ok=True)
        if os.path.lexists(xpartial):
            shutil.rmtree(xpartial)   # left by a conversion cut off
        files_root = os.path.join(xpartial, 'files')
        os.makedirs(files_root)
        say('Βάση δεδομένων…')
        if copy_checked(longpath(database), os.path.join(xpartial, 'database.sql.gz'),
                        manifest['database']['sha256']) is None:
            raise Stop('Η βάση δεδομένων του αντιγράφου έχει αλλοιωθεί: κάντε «Έλεγχο» του αντιγράφου στη σελίδα.')
        with open(os.path.join(xpartial, 'manifest.json'), 'xb') as m:
            if exported is manifest:
                m.write(raw)   # as it is
            else:
                m.write(json.dumps(exported, ensure_ascii=False, separators=(',', ':')).encode('utf-8'))

        store = longpath(os.path.join(root, 'store'))
        total = len(exported['files'])
        written = 0
        clashes, renamed, missing, damaged = [], [], [], []
        for i, f in enumerate(exported['files']):
            path = f['path']
            if not safe_path(path):
                raise Stop('Μη αποδεκτή διαδρομή στο manifest: %s' % path)
            parts = path.split('/')
            fixed = [windows_name(p) for p in parts] if WINDOWS else parts
            dest = os.path.join(files_root, *fixed)
            source = os.path.join(store, f['sha256'][:2], f['sha256'])
            if not os.path.isfile(source):
                missing.append(path)
                continue
            os.makedirs(os.path.dirname(dest), exist_ok=True)
            done = copy_checked(source, dest, f['sha256'])
            if done is None:
                damaged.append(path)
                continue
            as_written = os.path.relpath(done, files_root).replace(os.sep, '/')
            if fixed != parts:
                renamed.append((path, as_written))
            elif done != dest:
                clashes.append((path, as_written))
            mtime = f.get('mtime')
            if is_int(mtime) or isinstance(mtime, float):
                try:
                    os.utime(done, (int(mtime), int(mtime)))
                except (OSError, OverflowError, ValueError):
                    pass
            written += f['size']
            if (i + 1) % 500 == 0:
                say('Αρχεία: %d από %d…' % (i + 1, total))
        with open(os.path.join(xpartial, 'README.txt'), 'w', encoding='utf-8', newline='\n') as r:
            r.write(readme(name, exported, written, clashes, renamed, missing, damaged))
        os.rename(xpartial, longpath(out))
    except BaseException:
        shutil.rmtree(xpartial, ignore_errors=True)
        for folder_made in made:   # the deepest first
            try:
                os.rmdir(longpath(folder_made))
            except OSError:
                break
        raise
    return out, total - len(missing) - len(damaged), written, clashes, renamed, missing, damaged


def ask(question, default):
    try:
        answer = input('%s [%s]: ' % (question, default)).strip()
    except EOFError:
        answer = ''
    return answer or default


def unquote(answer):
    """A folder typed in as the terminal or Explorer gives it: dragged in ('/home/u/My Folder', /home/u/My\\ Folder)
    or «Copy as path» ("D:\\Αντίγραφα"); the quotes and escapes taken off, as a shell would"""
    if not WINDOWS and any(c in answer for c in '\'"\\'):
        try:
            words = shlex.split(answer)
        except ValueError:   # an unmatched quote: as typed
            words = []
        if len(words) == 1:
            return words[0]
    if len(answer) >= 2 and answer[0] == answer[-1] and answer[0] in '"\'':
        return answer[1:-1].strip()
    return answer


def default_target():
    for candidate in ('~/Desktop', '~/Επιφάνεια εργασίας', '~'):
        path = os.path.expanduser(candidate)
        if os.path.isdir(path):
            return path
    return os.getcwd()


def utf8_console():
    """Greek on any console or pipe (a Windows pipe would otherwise be cp1253 or cp1252)"""
    for stream in (sys.stdout, sys.stderr, sys.stdin):
        if stream is not None and (stream.encoding or '').lower().replace('-', '') != 'utf8':
            try:
                stream.reconfigure(encoding='utf-8', errors='replace')
            except (AttributeError, ValueError, OSError):
                pass


def main(argv):
    utf8_console()
    root = os.path.dirname(os.path.abspath(__file__))
    args, listing = [], False
    for a in argv:
        if a in ('-h', '--help', '/?'):
            say(__doc__.strip())
            return 0
        if a == '--list':
            listing = True
        elif a.startswith('--root='):   # the script kept elsewhere, or tests
            root = os.path.abspath(os.path.expanduser(a[len('--root='):]))
        elif a.startswith('-') and len(a) > 1:
            say('Άγνωστη επιλογή %s· δείτε: python3 convert-to-folders.py --help' % a)
            return 1
        else:
            args.append(a)
    found = backups(root)
    label = {'plain': '', 'encrypted': '  (κρυπτογραφημένο: μόνο από τη σελίδα ή με το ops.sh)',
             'damaged': '  (μισό ή κατεστραμμένο)'}
    if listing:
        for name, kind in found:
            say(name + label[kind])
        return 0
    if not args and not found:
        say('Δεν βρέθηκαν πλήρη αντίγραφα στο %s.' % os.path.join(root, 'copies'))
        say('Το αρχείο αυτό πρέπει να είναι στον φάκελο «full-backups», δίπλα στους φακέλους copies και store.')
        return 1
    if len(args) == 1 or len(args) > 2:
        say('Δώστε το αντίγραφο και τον φάκελο: python3 convert-to-folders.py <όνομα> <φάκελος>'
            ' (ή χωρίς τίποτα, για να ρωτήσει). Φάκελος με κενά: μέσα σε εισαγωγικά, "…".')
        return 1
    if args:
        name, target = args
    else:
        say('Πλήρη αντίγραφα στο %s (το νεότερο πρώτο):' % os.path.join(root, 'copies'))
        for n, (b, kind) in enumerate(found, 1):
            say('  %2d. %s%s' % (n, b, label[kind]))
        choice = ask('Ποιο αντίγραφο; (αριθμός ή όνομα)', '1')
        name = found[int(choice) - 1][0] if choice.isdigit() and 1 <= int(choice) <= len(found) else choice
        target = unquote(ask('Σε ποιον φάκελο;', default_target()))   # P06 review: dragged in or «Copy as path»
    say('Μετατροπή του %s σε κανονικούς φακέλους στο %s (το αντίγραφο δεν αλλάζει)…' % (name, target))
    try:
        out, files, written, clashes, renamed, missing, damaged = convert(root, name, target)
    except Stop as e:
        say('ΣΤΑΜΑΤΗΣΕ: %s' % e)
        return e.code
    except OSError as e:
        say('ΣΤΑΜΑΤΗΣΕ: %s' % e)
        return 1
    except KeyboardInterrupt:
        say('ΣΤΑΜΑΤΗΣΕ: διακόπηκε· δεν έμεινε τίποτα μισό.')
        return 1
    say('Έτοιμο: %s (%d αρχεία, %s).' % (out, files, human(written)))
    if clashes or renamed:
        say('%d αρχεία γράφτηκαν με άλλο όνομα (δείτε το README.txt).' % (len(clashes) + len(renamed)))
    if missing or damaged:
        say('ΠΡΟΣΟΧΗ: %d αρχεία λείπουν και %d έχουν αλλοιωθεί στο αντίγραφο· δεν αντιγράφηκαν (δείτε το README.txt).'
            % (len(missing), len(damaged)))
        return 2
    return 0


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))
