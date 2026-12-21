#!/bin/sh
# Runs ./ops.sh (the system operator's tool, P02) with a fake `docker` on PATH and checks what it would run and in
# which order: a backup before every change, nothing replaced without «yes», a failed step stops before the next.
# Usage: sh tests/shell/ops-sh.test.sh [bash binary]   (default: /bin/bash)
set -eu
BASH_BIN=${1:-/bin/bash}
ROOT=$(cd "$(dirname "$0")/../.." && pwd)
WORK=$(mktemp -d); trap 'rm -rf "$WORK"' EXIT
mkdir -p "$WORK/repo/storage/app/arxeio/Φ.1" "$WORK/repo/storage/app/trash" "$WORK/bin" "$WORK/old/storage/app/arxeio/Φ.1" "$WORK/backups"
cp "$ROOT/ops.sh" "$WORK/repo/"
echo "a pdf" > "$WORK/repo/storage/app/arxeio/Φ.1/new.pdf"
# R6q: the in-app backups: a daily archive, and the full backups' store (left out of ops.sh's archive)
mkdir -p "$WORK/repo/storage/app/arxeio/backups/daily" "$WORK/repo/storage/app/arxeio/backups/full-backups/store/ab"
echo "zip" > "$WORK/repo/storage/app/arxeio/backups/daily/daily-2026-12-04_2000.zip"
echo "stored" > "$WORK/repo/storage/app/arxeio/backups/full-backups/store/ab/abcd"
mkdir -p "$WORK/repo/storage/app/arxeio/backups/plires"; echo "old layout" > "$WORK/repo/storage/app/arxeio/backups/plires/x"   # R6z: before the rename
echo "an old pdf" > "$WORK/old/storage/app/arxeio/Φ.1/old.pdf"
echo "DB_PASSWORD=secret" > "$WORK/repo/.env"
echo "-- old dump" > "$WORK/old/protocol.sql"
LOG="$WORK/docker.log"

cat > "$WORK/bin/docker" <<'FAKE'
#!/bin/sh
echo "docker $*" >> "$FAKE_LOG"
case "$*" in
  *"app chmod -R "*" storage/app")   # P16: applied, as the container (root) would, so a closed folder opens
    m=$(printf '%s\n' "$*" | sed 's/.*chmod -R \([^ ]*\) storage\/app$/\1/')
    [ -n "${FAKE_CHMOD_NOOP:-}" ] || [ ! -d storage/app ] || chmod -R "$m" storage/app ;;
  *"app chmod -R "*" storage/framework/cache")   # Z33 (R7): applied, so the files' modes can be checked
    m=$(printf '%s\n' "$*" | sed 's/.*chmod -R \([^ ]*\) storage\/framework\/cache$/\1/')
    [ ! -d storage/framework/cache ] || chmod -R "$m" storage/framework/cache ;;
  *"backups:export"*)   # P05: writes <name>/ into the folder mounted at /export, as the command does
    src=""; prev=""; for a in "$@"; do [ "$prev" = "-v" ] && src=${a%%:/export}; prev=$a; done
    n=""; take=""; for a in "$@"; do if [ -n "$take" ]; then n=$a; break; fi; [ "$a" = "backups:export" ] && take=1; done
    if [ -n "${FAKE_EXPORT_BAD:-}" ]; then echo "damaged: stamp/emblem.png" >&2; exit 1; fi
    mkdir -p "$src/$n/files/arxeio"; echo db > "$src/$n/database.sql.gz" ;;
  *"ps -q app"*) [ -n "${FAKE_DOWN:-}" ] || echo 0123abcd ;;
  # P22: the image build over SSH with a key, under Docker Desktop (its credential helper cannot reach Windows' store)
  *"up -d --build"*)
    if [ -n "${FAKE_CREDS_BAD:-}" ]; then echo "=> ERROR [app internal] load metadata for docker.io/library/ubuntu:26.04"
      echo 'target app: failed to solve: error getting credentials - err: exit status 1, out: `A specified logon session does not exist. It may already have been terminated.`' >&2; exit 1; fi
    if [ -n "${FAKE_BUILD_BAD:-}" ]; then echo "target app: failed to solve: process \"/bin/sh -c apt-get update\" did not complete successfully: exit code: 100" >&2; exit 1; fi ;;
  # P17: what cleanup measures and frees: two nameless images, and build cache of which none is older than 30 days
  *"image ls --filter dangling=true"*) printf '1.03GB\n170MB\n' ;;
  *"buildx du --filter until=720h"*) printf 'Reclaimable:\t0B\nTotal:\t\t0B\n' ;;
  *"buildx du"*) printf 'ID\tRECLAIMABLE\tSIZE\nab12\ttrue\t836.5MB\nShared:\t\t0B\nPrivate:\t836.5MB\nReclaimable:\t836.5MB\nTotal:\t\t836.5MB\n' ;;
  *"image prune -f"*) printf 'Deleted Images:\ndeleted: sha256:1234\n\nTotal reclaimed space: 1.2GB\n' ;;
  *"builder prune -f"*) printf 'Total:\t0B\n' ;;
  # P12: artisan prints a failed command's error on stdout, as Laravel does (Handler::renderForConsole)
  *"migrate:status"*)
    if [ -n "${FAKE_DB_EMPTY:-}" ]; then printf '\n   ERROR  Migration table not found.\n\n'; exit 1; fi
    if [ -n "${FAKE_DB_BROKEN:-}" ]; then printf 'In Connector.php line 82:\n  SQLSTATE[HY000] [2002] Connection refused\n'; exit 1; fi
    [ -z "${FAKE_DB_PENDING:-}" ] || echo "  2026_12_10_000000_create_full_backups_table ........ Pending" ;;
  *"backups:full --list"*)
    if [ -n "${FAKE_DB_EMPTY:-}" ] || [ -n "${FAKE_DB_PENDING:-}" ]; then
      printf "\nIn Connection.php line 864:\n  SQLSTATE[42S02]: Base table or view not found: 1146 Table 'laravel.full_backups' doesn't exist\n"; exit 1; fi
    if [ -n "${FAKE_DB_BROKEN:-}" ]; then printf 'In Connector.php line 82:\n  SQLSTATE[HY000] [2002] Connection refused\n'; exit 1; fi
    echo "2026-12-09 21:00  ok  full-2026-12-09_210000" ;;
  *"artisan migrate --force"*) [ -z "${FAKE_MIGRATE_BAD:-}" ] || { echo "SQLSTATE[42S01]: table exists" >&2; exit 1; } ;;
  *"composer install"*) [ -z "${FAKE_COMPOSER_BAD:-}" ] || { echo "Your requirements could not be resolved" >&2; exit 1; } ;;
  *"_restore_test"*) [ -z "${FAKE_GRANT_BAD:-}" ] || echo "ERROR 1045 (28000): Access denied" ;;
  *mysqldump*) echo "CREATE TABLE x;"; [ -n "${FAKE_DUMP_BAD:-}" ] || echo "-- Dump completed on 2026-12-01" ;;
  *"--default-character-set=utf8mb4 \"\$MYSQL_DATABASE\""*) cat > /dev/null; [ -z "${FAKE_LOAD_BAD:-}" ] || echo "ERROR 1064 at line 3" ;;
  *"legacy:export"*)
    # P16 review: a folder the application closes after export-old's backup (only export-old's own opening lets it in)
    if [ -n "${FAKE_EXPORT_CLOSED:-}" ]; then mkdir -p "storage/app/arxeio/Φ.98"; echo late > "storage/app/arxeio/Φ.98/late.pdf"; chmod 000 "storage/app/arxeio/Φ.98"; fi
    for a in "$@"; do case "$a" in *.sql) printf 'SET NAMES utf8mb4;\n-- Export completed 2026-12-01\n' > "$a" ;; esac; done ;;
esac
exit 0
FAKE
chmod +x "$WORK/bin/docker"

fails=0
ops() { (cd "$WORK/repo" && env PATH="$WORK/bin:$PATH" FAKE_LOG="$LOG" OPS_BACKUP_DIR="$WORK/backups" "$BASH_BIN" ./ops.sh "$@"); }
ok() { echo "ok   $1"; }
fail() { echo "FAIL $1"; sed 's/^/     /' "$LOG"; fails=$((fails+1)); }
last() { grep -n -- "$1" "$LOG" | tail -1 | cut -d: -f1; }
first() { grep -n -- "$1" "$LOG" | head -1 | cut -d: -f1; }
before() { a=$(last "$1"); b=$(first "$2"); [ -n "$a" ] && [ -n "$b" ] && [ "$a" -lt "$b" ]; }

# help
if ops help | grep -q "import-old"; then ok "help lists the commands"; else fail "help"; fi
# P04: --help with examples; a mistyped command fails (it used to print the help and «succeed»)
if ops --help | grep -q "Examples:" && ops -h | grep -q "restore-full full-"; then ok "--help / -h: the commands and examples"; else fail "--help"; fi
if ! ops bakup >/dev/null 2>&1 && ops bakup 2>&1 | grep -q "unknown command «bakup»"; then ok "a mistyped command fails and says so"; else fail "mistyped command"; fi

# status (P03): on WSL, where Ubuntu's disk is and every Windows drive's real free space
mkdir -p "$WORK/drives/c" "$WORK/drives/e"
cat > "$WORK/bin/powershell.exe" <<'FAKE'
#!/bin/sh
printf '\\\\?\\E:\\WSL\\Ubuntu\r\n'
FAKE
chmod +x "$WORK/bin/powershell.exe"
: > "$LOG"
out=$(cd "$WORK/repo" && env PATH="$WORK/bin:$PATH" FAKE_LOG="$LOG" OPS_BACKUP_DIR="$WORK/backups" OPS_WIN_DRIVES="$WORK/drives" \
  WSL_DISTRO_NAME=Ubuntu "$BASH_BIN" ./ops.sh status 2>&1) || true
# printf, not echo: dash's echo (sh on Ubuntu) turns «\e» of E:\WSL into an escape character
if printf '%s\n' "$out" | grep -qF 'backups): E:\WSL\Ubuntu\ext4.vhdx' && printf '%s\n' "$out" | grep -q '^  C: ' \
   && printf '%s\n' "$out" | grep -q '^  E: '; then
  ok "status: Ubuntu's disk folder and each drive's free space (P03)"; else printf '%s\n' "$out" | tail -8; fail "status on WSL"; fi
rm -f "$WORK/bin/powershell.exe"

# status (P12): a new server's empty database (DEPLOYMENT.md §4, before import-old) is said in plain words, without
# artisan's SQLSTATE page; a missing full_backups table on a loaded one is «not applied yet»; any other error is shown
status_out() { (cd "$WORK/repo" && env PATH="$WORK/bin:$PATH" FAKE_LOG="$LOG" OPS_BACKUP_DIR="$WORK/backups" OPS_WIN_DRIVES="$WORK/none" "$BASH_BIN" ./ops.sh status 2>&1) || true; }
section() { printf '%s\n' "$1" | sed -n "/^== $2/,/^== /p" | sed '1d;$d' | grep -v '^$' || true; }
out=$(FAKE_DB_EMPTY=1 status_out)
if [ "$(section "$out" "Last full backups")" = "none: the database is still empty" ] \
   && section "$out" "Database changes" | grep -q "^all of them: the database is still empty" \
   && section "$out" "Database changes" | grep -q "import-old" \
   && ! printf '%s\n' "$out" | grep -q "SQLSTATE\|Connection.php\|Migration table not found" \
   && ! section "$out" "Database changes" | grep -qx "none"; then
  ok "status on an empty database: «still empty», no SQLSTATE, not «none» (P12)"; else printf '%s\n' "$out"; fail "status on an empty database"; fi
out=$(FAKE_DB_PENDING=1 status_out)
if section "$out" "Database changes" | grep -q "create_full_backups_table .* Pending" \
   && [ "$(section "$out" "Last full backups")" = "none: their table is not there yet (database changes not applied, see above)" ] \
   && ! printf '%s\n' "$out" | grep -q "SQLSTATE"; then
  ok "status with the full backups' table not created yet: pending, «not there yet» (P12)"; else printf '%s\n' "$out"; fail "status with a pending table"; fi
out=$(FAKE_DB_BROKEN=1 status_out)
if section "$out" "Database changes" | grep -q "Connection refused" && section "$out" "Database changes" | grep -q "could not read" \
   && section "$out" "Last full backups" | grep -q "Connection refused" && section "$out" "Last full backups" | grep -q "could not list them" \
   && ! printf '%s\n' "$out" | grep -qx "none"; then
  ok "status: any other database error is shown, not hidden as «none» (P12)"; else printf '%s\n' "$out"; fail "status with a broken database"; fi
out=$(status_out)
if [ "$(section "$out" "Database changes")" = "none" ] && [ "$(section "$out" "Last full backups")" = "2026-12-09 21:00  ok  full-2026-12-09_210000" ]; then
  ok "status on a loaded database: «none» and the full backups' list as before (P12)"; else printf '%s\n' "$out"; fail "status on a loaded database"; fi
# P17 (owner, the rehearsal 2026-12-14): «none there» while six backups made before changes were in the folder. Now
# both kinds, newest first (by the date in the name), what made each and its size, and how many of each in all
out=$(status_out)
if [ "$(section "$out" "Last backups")" = "none there
  In all: 0 made by ./ops.sh backup, 0 made before changes (./ops.sh cleanup keeps the newest 3 of these)." ]; then
  ok "status: no backups at all → «none there» (P17)"; else printf '%s\n' "$out"; fail "status with no backups"; fi
for d in before-update-2026-12-01_100000 before-update-2026-12-02_100000 before-back-2026-12-03_100000 before-restore-2026-12-04_100000 \
         before-import-old-2026-11-01_100000 before-export-old-2026-12-05_100000 protocol-backup-2026-12-06_100000 protocol-backup-2026-10-01_100000; do
  mkdir -p "$WORK/backups/$d"; echo x > "$WORK/backups/$d/database.sql.gz"; done
echo k > "$WORK/repo/.env.before-backup-key-2026-12-07_100000"
out=$(status_out); list=$(section "$out" "Last backups")
if [ "$(printf '%s\n' "$list" | grep -c '^  2026-')" = 7 ] \
   && printf '%s\n' "$list" | sed -n 1p | grep -q '^  2026-12-07 10:00 .* before backup-key (.env only) .*/repo/.env.before-backup-key-2026-12-07_100000$' \
   && printf '%s\n' "$list" | sed -n 2p | grep -q "^  2026-12-06 10:00 .* ./ops.sh backup .*/backups/protocol-backup-2026-12-06_100000$" \
   && printf '%s\n' "$list" | sed -n 3p | grep -q "before export-old .*before-export-old-2026-12-05_100000$" \
   && printf '%s\n' "$list" | sed -n 4p | grep -q "before a restore .*before-restore-2026-12-04_100000$" \
   && printf '%s\n' "$list" | sed -n 5p | grep -q "before update --back .*before-back-2026-12-03_100000$" \
   && printf '%s\n' "$list" | sed -n 6p | grep -q "before an update .*before-update-2026-12-02_100000$" \
   && printf '%s\n' "$list" | sed -n 7p | grep -q "./ops.sh backup .*protocol-backup-2026-10-01_100000$" \
   && printf '%s\n' "$list" | sed -n 2p | grep -qE ' [0-9.]+K ' \
   && printf '%s\n' "$list" | grep -q "In all: 2 made by ./ops.sh backup, 6 made before changes" \
   && ! printf '%s\n' "$list" | grep -q "before-update-2026-12-01\|before-import-old\|none there"; then
  ok "status: the backups made before changes listed with yours, newest first, what made each, its size (P17)"; else printf '%s\n' "$out"; fail "status: the backups"; fi
rm -rf "$WORK/backups"/* "$WORK/repo/.env.before-backup-key-2026-12-07_100000"

# backup: database (checked), files, .env, a README
: > "$LOG"
if out=$(ops backup 2>&1) && dir=$(ls -d "$WORK"/backups/protocol-backup-* 2>/dev/null | head -1) && [ -n "$dir" ] \
   && gunzip -c "$dir/database.sql.gz" | grep -q "Dump completed" && tar -tzf "$dir/files.tar.gz" | grep -q "app/arxeio/Φ.1/new.pdf" \
   && grep -q secret "$dir/env.txt" && [ -f "$dir/README.txt" ]; then ok "backup: database, files, .env"; else echo "$out"; fail "backup"; fi
# P16 (the owner's rehearsal, 2026-12-11): a folder the application made (Laravel: 0700, www-data's) that this user
# cannot open; ops.sh opens it for reading from inside the container before archiving, so the backup (and the update
# that starts with one) goes through and holds it. A closed folder of the test user's own stands for www-data's.
mkdir -p "$WORK/repo/storage/app/stamped" "$WORK/repo/storage/app/arxeio/Φ.99"
mkdir -p "$WORK/repo/storage/app/mail-cache/default_INBOX/1001"; echo "an e-mail" > "$WORK/repo/storage/app/mail-cache/default_INBOX/1001/5.eml"
echo "a stamped copy" > "$WORK/repo/storage/app/stamped/1-k.pdf"; echo "a new folder's file" > "$WORK/repo/storage/app/arxeio/Φ.99/n.pdf"
chmod 000 "$WORK/repo/storage/app/stamped"; chmod 700 "$WORK/repo/storage/app/arxeio/Φ.99"; chmod 600 "$WORK/repo/storage/app/arxeio/Φ.99/n.pdf"
rm -rf "$WORK/backups"/protocol-backup-*
: > "$LOG"
if out=$(ops backup 2>&1) && dir=$(ls -d "$WORK"/backups/protocol-backup-* 2>/dev/null | head -1) && [ -n "$dir" ] \
   && tar -tzf "$dir/files.tar.gz" | grep -q "app/stamped/1-k.pdf" && tar -tzf "$dir/files.tar.gz" | grep -q "app/arxeio/Φ.99/n.pdf" \
   && grep -q "app chmod -R a+rX storage/app" "$LOG"; then
  ok "backup: a folder the application closed (0700) is opened for reading first and archived (P16)"
else echo "$out"; fail "backup with a closed folder"; fi
[ "$(stat -c %a "$WORK/repo/storage/app/arxeio/Φ.99/n.pdf" 2>/dev/null || stat -f %Lp "$WORK/repo/storage/app/arxeio/Φ.99/n.pdf")" = 644 ] \
  && ok "backup: opened for reading only, no write added (P16)" || fail "backup opened more than reading"
chmod -R u+w "$WORK/repo/storage/app"   # the test's own folders writable again for the later restores and the clean-up
if tar -tzf "$dir/files.tar.gz" | grep -q "arxeio/backups/daily/daily-" && ! tar -tzf "$dir/files.tar.gz" | grep -q "arxeio/backups/full-backups" && ! tar -tzf "$dir/files.tar.gz" | grep -q "arxeio/backups/plires"; then
  ok "backup: the daily archives in, the full backups' store out (R6q)"; else fail "backup and the in-app backups"; fi
if ! tar -tzf "$dir/files.tar.gz" | grep -q "app/mail-cache"; then
  ok "backup: the inbox's downloaded e-mails out (R5zj)"; else fail "backup holds the mail cache"; fi
if [ "$(stat -c %a "$dir/env.txt" 2>/dev/null || stat -f %Lp "$dir/env.txt")" = 600 ]; then ok "backup: env.txt private (600)"; else fail "backup env.txt mode"; fi
rm -rf "$WORK/backups"/*

# an incomplete dump is not kept and stops
: > "$LOG"
# (Z13) VAR=x before a shell function: macOS's sh (bash 3.2, POSIX mode) keeps VAR set after the call, so every
# fake setting runs in a subshell ( … ) of its own, or all later steps would see it
if ! (FAKE_DUMP_BAD=1 ops backup >/dev/null 2>&1) && [ -z "$(ls "$WORK"/backups/*/database.sql.gz 2>/dev/null)" ]; then
  ok "backup: an incomplete dump stops, no file left"; else fail "backup with an incomplete dump"; fi
rm -rf "$WORK/backups"/*

# a .env that cannot be copied stops the backup (P02 review): a backup without it is not reported as done
if [ "$(id -u)" != 0 ]; then
  chmod 000 "$WORK/repo/.env"; : > "$LOG"
  if ! ops backup >/dev/null 2>&1; then ok "backup: an unreadable .env stops it"; else fail "backup with an unreadable .env reported success"; fi
  chmod 644 "$WORK/repo/.env"; rm -rf "$WORK/backups"/*
fi

# restore: refuses without «yes»
# (Z13) a failure here is reported with ops.sh's own message, not a silent stop of the whole script under set -e
if ! out=$(ops backup 2>&1); then echo "$out" | sed 's/^/     /'; fail "backup before the restore checks"; fi
bk=$(ls -d "$WORK"/backups/protocol-backup-* 2>/dev/null | head -1)
: > "$LOG"
if ! echo no | ops restore "$bk" >/dev/null 2>&1 && ! grep -q "DROP DATABASE" "$LOG"; then ok "restore: nothing without yes"; else fail "restore without yes"; fi
# Z33 (R7): a cache file a root artisan made before C22 (a lock left by a killed migrate): 0644
mkdir -p "$WORK/repo/storage/framework/cache/data/ab/cd"; echo lock > "$WORK/repo/storage/framework/cache/data/ab/cd/abcd"
chmod 0644 "$WORK/repo/storage/framework/cache/data/ab/cd/abcd"
# restore with yes: down → backup of now → database → migrate → files → up
: > "$LOG"
if echo yes | ops restore "$bk" >/dev/null 2>&1 && before "artisan down" "mysqldump" && before "mysqldump" "DROP DATABASE" \
   && before "DROP DATABASE" "artisan migrate --force" && before "artisan migrate --force" "artisan up" \
   && [ -d "$WORK"/repo/storage/app-before-restore-* ] && [ -f "$WORK/repo/storage/app/arxeio/Φ.1/new.pdf" ]; then
  ok "restore: down, backup first, database, migrate, files (old ones kept aside), up"; else fail "restore order"; fi
if [ -f "$WORK/repo/storage/app/arxeio/backups/full-backups/store/ab/abcd" ] && [ -f "$WORK/repo/storage/app/arxeio/backups/daily/daily-2026-12-04_2000.zip" ]; then
  ok "restore: the in-app backups stay where they are (R6q)"; else fail "restore lost the in-app backups"; fi
# AR01c: after the database and the files, a year detached to ΑΡΙΑΔΝΗ is put out again before the application opens
if before "artisan migrate --force" "archive:detach --heal" && before "archive:detach --heal" "artisan up"; then
  ok "restore: archive:detach --heal before up (AR01c)"; else fail "restore without archive:detach --heal"; fi
# Z33 (C22): the root migrate's cache folders (the full backups' lock) opened for www-data before it opens
if before "artisan migrate --force" "app chmod -R a+rwx storage/framework/cache" && before "storage/framework/cache" "artisan up"; then
  ok "restore: the cache's folders opened after the root migrate (C22)"; else fail "restore without opening the cache"; fi
# Z33 (R7): the cache store's 'permission' => 0777 chmods a file whose mode differs after every write, which only its
# owner may: a root file left at 0666 made www-data's next lock throw. Exactly 0777, as the store expects
if [ "$(stat -c %a "$WORK/repo/storage/framework/cache/data/ab/cd/abcd" 2>/dev/null || stat -f %Lp "$WORK/repo/storage/framework/cache/data/ab/cd/abcd")" = 777 ]; then
  ok "restore: the cache's old files made exactly 0777, as the store expects (R7)"; else fail "restore left a cache file the store would chmod"; fi
# Z33 (C27): the in-app backups' records kept before the load and put back after migrate, as the page's restore does
if before "kept-backup-records-[0-9_-]*.json --no-ansi" "DROP DATABASE" \
   && before "artisan migrate --force" "backups:keep-records storage/framework/kept-backup-records-.* --put-back" \
   && before "--put-back" "artisan up"; then
  ok "restore: the backups' records kept across the load (C27)"; else fail "restore without keeping the backups' records"; fi
rm -rf "$WORK"/repo/storage/app-before-restore-*

# restore-full (R6s): without a name the list; with one, «yes» first, then backups:restore as www-data
: > "$LOG"
if ops restore-full >/dev/null 2>&1 && grep -q -- "-u www-data app php artisan backups:restore --list" "$LOG"; then
  ok "restore-full: without a name, the list"; else fail "restore-full list"; fi
: > "$LOG"
if ! echo no | ops restore-full full-2026-12-04_210000 >/dev/null 2>&1 && ! grep -q "backups:restore full" "$LOG"; then
  ok "restore-full: nothing without yes"; else fail "restore-full without yes"; fi
: > "$LOG"
if echo yes | ops restore-full full-2026-12-04_210000 >/dev/null 2>&1 \
   && grep -q -- "-u www-data app php artisan backups:restore full-2026-12-04_210000" "$LOG"; then
  ok "restore-full: the named backup restored as www-data"; else fail "restore-full"; fi
if before "backups:restore full-2026-12-04_210000" "archive:detach --heal"; then
  ok "restore-full: archive:detach --heal after it (AR01c)"; else fail "restore-full without archive:detach --heal"; fi
: > "$LOG"
if echo yes | ops restore-full --recover /var/www/html/storage/app/arxeio/backups/full-backups/copies/full-2026-12-04_210000 >/dev/null 2>&1 \
  && grep -q -- "-u www-data app php artisan backups:restore --recover=/var/www/html/storage/app/arxeio/backups/full-backups/copies/full-2026-12-04_210000" "$LOG"; then
  ok "restore-full --recover: the folder, as www-data"; else fail "restore-full --recover"; fi

# P05: export-full writes the backup as a folder through a one-off container that sees only that folder
: > "$LOG"
if ops export-full >/dev/null 2>&1 && grep -q -- "backups:restore --list" "$LOG"; then
  ok "export-full: without a name, the list"; else fail "export-full list"; fi
if ! ops export-full full-2026-12-04_210000 2>&1 | grep -q "give the folder"; then fail "export-full without a folder"; else ok "export-full: a folder is asked for"; fi
: > "$LOG"
ex="$WORK/exports"
if ops export-full full-2026-12-04_210000 "$ex" >/dev/null 2>&1 \
   && [ -f "$ex/full-2026-12-04_210000/database.sql.gz" ] && [ -d "$ex/full-2026-12-04_210000/files/arxeio" ] \
   && [ -z "$(ls -A "$ex" | grep '^\.export-')" ] \
   && grep -q -- "run --rm --no-deps -T -e ASSETS_AUTO_BUILD=0 -u www-data -v $ex/.export-" "$LOG" \
   && grep -q -- "-u 0 -v $ex/.export-.* app chown -R" "$LOG"; then
  ok "export-full: written as www-data, handed to the operator, moved into place, no staging folder left"; else fail "export-full"; ls -la "$ex"; fi
if ! ops export-full full-2026-12-04_210000 "$ex" 2>&1 | grep -q "exists already"; then fail "export-full over an existing folder"; else ok "export-full: an existing export is not overwritten"; fi
if ! (FAKE_EXPORT_BAD=1 ops export-full full-2026-12-05_210000 "$ex" >/dev/null 2>&1) && [ ! -e "$ex/full-2026-12-05_210000" ] \
   && [ -z "$(ls -A "$ex" | grep '^\.export-')" ]; then
  ok "export-full: a failed export leaves nothing"; else fail "export-full failure"; fi
# R6v: restore-test gives the right to the scratch database first, then runs the test as www-data
: > "$LOG"
if ops restore-test >/dev/null 2>&1 && before "_restore_test" "backups:restore-test" \
   && grep -q -- "-u www-data app php artisan backups:restore-test" "$LOG"; then
  ok "restore-test: the right to the scratch database, then the test as www-data"; else fail "restore-test"; fi
: > "$LOG"
if ! (FAKE_GRANT_BAD=1 ops restore-test >/dev/null 2>&1) && ! grep -q "backups:restore-test" "$LOG"; then
  ok "restore-test: a right that cannot be given stops it"; else fail "restore-test grant failure"; fi
# import-old: arguments checked before anything runs
: > "$LOG"
if ! ops import-old --yes 2>&1 | grep -q "give the old database file" || grep -q "DROP DATABASE" "$LOG"; then fail "import-old without arguments"
else ok "import-old without arguments: a message, nothing done"; fi
if ! ops import-old "$WORK/old/protocol.sql" "$WORK/old" --yes 2>&1 | grep -q "storage/app folder" || grep -q "DROP" "$LOG"; then
  fail "import-old with a folder without arxeio"; else ok "import-old: a folder without arxeio is refused"; fi
# the whole way: a backup first, the old files copied (only read), the steps of the move in order, open again
mkdir -p "$WORK/repo/local-data/stamp"; echo '{}' > "$WORK/repo/local-data/stamp/template.json"
: > "$LOG"
if ops import-old "$WORK/old/protocol.sql" "$WORK/old/storage/app" --yes >/dev/null 2>&1 \
   && [ -f "$WORK/repo/local-data/server-files/arxeio/Φ.1/old.pdf" ] && [ -f "$WORK/old/storage/app/arxeio/Φ.1/old.pdf" ] \
   && before "artisan down" "mysqldump" && before "mysqldump" "DROP DATABASE" && before "DROP DATABASE" "migrate:adopt-legacy" \
   && before "migrate:adopt-legacy" "artisan migrate --force" && before "artisan migrate --force" "rm -rf storage/app/arxeio storage/app/trash" \
   && before "rm -rf storage/app/arxeio" "attachments:import local-data/server-files --apply" \
   && before "attachments:import" "attachments:fill-metadata" && before "attachments:fill-metadata" "folders:glossary --apply" \
   && before "folders:glossary" "artisan up"; then
  ok "import-old: backup → database → adopt → migrate → files → measure → glossary → up"; else fail "import-old order"; fi
if before "artisan migrate --force" "archive:detach --heal" && before "archive:detach --heal" "attachments:import"; then
  ok "import-old: archive:detach --heal after migrate, before the files (AR01c)"; else fail "import-old without archive:detach --heal"; fi
# Z33 (C30, C22): storage/app opened for www-data after the stamp (loaded as root), the cache after the root migrate
if before "stamp:import local-data/stamp" "app chmod -R a+rwX storage/app" && before "chmod -R a+rwX storage/app" "artisan up" \
   && before "artisan migrate --force" "app chmod -R a+rwx storage/framework/cache"; then
  ok "import-old: storage/app opened after the stamp, the cache after migrate (C30, C22)"; else fail "import-old permissions"; fi
rm -rf "$WORK/repo/local-data/stamp"
# P13 (the owner's rehearsal, 2026-12-10): the old arxeio is a Windows junction to another drive, which WSL shows as a
# symbolic link; the copy must hold the files, not the link (the container cannot follow a link to /mnt/d)
mkdir -p "$WORK/old2/storage/app/trash" "$WORK/drive-d/data/Φ.45"
echo "a pdf on D:" > "$WORK/drive-d/data/Φ.45/linked.pdf"
ln -s "$WORK/drive-d/data" "$WORK/old2/storage/app/arxeio"
: > "$LOG"
if ops import-old "$WORK/old/protocol.sql" "$WORK/old2/storage/app" --yes >/dev/null 2>&1 \
   && [ -d "$WORK/repo/local-data/server-files/arxeio" ] && [ ! -L "$WORK/repo/local-data/server-files/arxeio" ] \
   && [ -f "$WORK/repo/local-data/server-files/arxeio/Φ.45/linked.pdf" ] && [ -L "$WORK/old2/storage/app/arxeio" ]; then
  ok "import-old: a linked arxeio (a junction) is copied as a folder with its files (P13)"; else fail "import-old with a linked arxeio"; fi
# a folder inside the code folder is used in place: a link there is refused before anything changes
rm -rf "$WORK/repo/local-data/server-files"; mkdir -p "$WORK/repo/local-data/server-files/trash"
ln -s "$WORK/drive-d/data" "$WORK/repo/local-data/server-files/arxeio"
: > "$LOG"
if ! ops import-old "$WORK/old/protocol.sql" "$WORK/repo/local-data/server-files" --yes 2>&1 | grep -q "cp -rL" \
   || grep -q "DROP" "$LOG" || grep -q "artisan down" "$LOG"; then
  fail "import-old with a link inside the code folder"; else ok "import-old: a link inside the code folder is refused, nothing done (P13)"; fi
rm -rf "$WORK/repo/local-data/server-files"
# a database that does not load stops before the files are touched
: > "$LOG"
if ! (FAKE_LOAD_BAD=1 ops import-old "$WORK/old/protocol.sql" "$WORK/old/storage/app" --yes >/dev/null 2>&1) \
   && ! grep -q "migrate:adopt-legacy" "$LOG" && ! grep -q "rm -rf storage/app" "$LOG" && ! grep -q "artisan up" "$LOG"; then
  ok "import-old: a failed load stops, files untouched, application stays closed"; else fail "import-old with a failed load"; fi
# not running: says so, does nothing
: > "$LOG"
if ! (FAKE_DOWN=1 ops import-old "$WORK/old/protocol.sql" "$WORK/old/storage/app" --yes 2>&1) | grep -q "not running" || grep -q "DROP" "$LOG"; then
  fail "import-old with the application stopped"; else ok "import-old: application not running → a message"; fi

# export-old: closes, backs up, writes the SQL for the old version and the files; stays closed
: > "$LOG"
if ops export-old "$WORK/out" --yes >/dev/null 2>&1 && out=$(ls -d "$WORK"/out/for-old-version-* | head -1) \
   && tail -n 1 "$out/protocol-for-old-version.sql" | grep -q "Export completed" && [ -f "$out/storage-app/arxeio/Φ.1/new.pdf" ] \
   && [ -f "$out/README-for-old-version.txt" ] && before "artisan down" "mysqldump" && before "mysqldump" "legacy:export" \
   && ! grep -q "artisan up" "$LOG"; then
  ok "export-old: down → backup → legacy:export → files; the new version stays closed"; else fail "export-old"; fi
# P16: the files copied for the old version include a folder the application closed after the backup: export-old opens
# it itself before copying (review: the backup's own opening came first and hid a missing one)
rm -rf "$WORK/out"; : > "$LOG"
if FAKE_EXPORT_CLOSED=1 ops export-old "$WORK/out" --yes >/dev/null 2>&1 && out=$(ls -d "$WORK"/out/for-old-version-* | head -1) \
   && [ -f "$out/storage-app/arxeio/Φ.98/late.pdf" ] && [ "$(grep -c 'app chmod -R a+rX storage/app' "$LOG")" -ge 2 ] \
   && [ "$(last 'app chmod -R a+rX storage/app')" -gt "$(last 'legacy:export')" ]; then
  ok "export-old: a folder closed after its backup is opened again and copied (P16)"; else fail "export-old with a closed folder"; fi
chmod -R u+rwx "$WORK/repo/storage/app/arxeio/Φ.98" "$WORK/out" 2>/dev/null || true; rm -rf "$WORK/repo/storage/app/arxeio/Φ.98"
# P16: a folder that still cannot be copied stops export-old with a message; the application stays closed (only a user
# other than root can be refused: root reads any folder)
rm -rf "$WORK/out"; : > "$LOG"
if [ "$(id -u)" = 0 ]; then
  ok "export-old: a folder that cannot be copied stops it (P16; not checkable as root, CI's runner checks it)"
elif out=$(FAKE_EXPORT_CLOSED=1 FAKE_CHMOD_NOOP=1 ops export-old "$WORK/out" --yes 2>&1); then
  fail "export-old went on past a folder it could not copy"
elif printf '%s\n' "$out" | grep -q "could not be copied" && ! grep -q "artisan up" "$LOG"; then
  ok "export-old: a folder that cannot be copied stops it with a message, the application stays closed (P16)"
else printf '%s\n' "$out" | tail -5; fail "export-old with a folder it cannot copy"; fi
chmod -R u+rwx "$WORK/repo/storage/app" "$WORK/out" 2>/dev/null || true; rm -rf "$WORK/repo/storage/app/arxeio/Φ.98"
if ! echo no | ops export-old "$WORK/out2" >/dev/null 2>&1 && [ ! -d "$WORK/out2" ]; then ok "export-old: nothing without yes"; else fail "export-old without yes"; fi

# R6u: backup-key writes a 44-character key into .env once, shows it, keeps the other lines; again: only the fingerprint;
# --new moves the old one to BACKUP_OLD_KEYS (after «yes»)
: > "$LOG"
out=$(ops backup-key 2>&1); k1=$(sed -n 's/^BACKUP_KEY=//p' "$WORK/repo/.env")
if [ ${#k1} -eq 44 ] && printf '%s' "$out" | grep -q -- "$k1" && grep -q "^DB_PASSWORD=secret$" "$WORK/repo/.env" \
   && grep -q "backups:key" "$LOG" && ls "$WORK/repo"/.env.before-backup-key-* >/dev/null 2>&1; then
  ok "backup-key: a key written into .env and shown once, the rest of .env kept"; else fail "backup-key"; fi
out=$(ops backup-key 2>&1)
if ! printf '%s' "$out" | grep -q -- "$k1" && printf '%s' "$out" | grep -q "backup-key --new" && [ "$(grep -c '^BACKUP_KEY=' "$WORK/repo/.env")" -eq 1 ] \
   && [ "$(sed -n 's/^BACKUP_KEY=//p' "$WORK/repo/.env")" = "$k1" ]; then
  ok "backup-key: a key already there is neither shown nor replaced"; else fail "backup-key twice"; fi
if ! echo no | ops backup-key --new >/dev/null 2>&1 && [ "$(sed -n 's/^BACKUP_KEY=//p' "$WORK/repo/.env")" = "$k1" ]; then
  ok "backup-key --new: nothing without yes"; else fail "backup-key --new without yes"; fi
ops backup-key --new --yes >/dev/null 2>&1; k2=$(sed -n 's/^BACKUP_KEY=//p' "$WORK/repo/.env")
if [ ${#k2} -eq 44 ] && [ "$k2" != "$k1" ] && [ "$(sed -n 's/^BACKUP_OLD_KEYS=//p' "$WORK/repo/.env")" = "$k1" ]; then
  ok "backup-key --new: a new key, the old one in BACKUP_OLD_KEYS"; else fail "backup-key --new"; cat "$WORK/repo/.env"; fi
rm -f "$WORK/repo"/.env.before-backup-key-*
# review of R6u: a cached configuration (config:cache) is cleared, so the application reads the new key
mkdir -p "$WORK/repo/bootstrap/cache"; echo "<?php return [];" > "$WORK/repo/bootstrap/cache/config.php"; : > "$LOG"
ops backup-key --new --yes >/dev/null 2>&1
if grep -q "artisan config:clear" "$LOG" && before "config:clear" "backups:key"; then ok "backup-key: a cached configuration is cleared before the fingerprint"; else fail "backup-key config cache"; fi
rm -f "$WORK/repo/bootstrap/cache/config.php"
# review of R6u: that copy of .env (passwords, keys) is never committed by a «git add .»
if git -C "$ROOT" check-ignore -q .env.before-backup-key-2026-12-05_101500; then ok "backup-key: its copy of .env is git-ignored"; else fail "backup-key copy not ignored"; fi

# P09: update. A real git set-up: GitHub (a bare repository), the server's clone, a developer's clone that pushes
G() { git -c user.name=test -c user.email=test@example.invalid -c init.defaultBranch=master -c advice.detachedHead=false "$@"; }
mkdir -p "$WORK/upd" && G init -q --bare "$WORK/upd/origin.git"
G clone -q "$WORK/upd/origin.git" "$WORK/upd/dev" 2>/dev/null
cp "$ROOT/ops.sh" "$WORK/upd/dev/"; mkdir -p "$WORK/upd/dev/docker"; echo "FROM x" > "$WORK/upd/dev/Dockerfile"; echo a > "$WORK/upd/dev/app.txt"
(cd "$WORK/upd/dev" && G add -A && G commit -qm "v1" && G push -q origin HEAD:master 2>/dev/null)
G clone -q "$WORK/upd/origin.git" "$WORK/upd/srv"
mkdir -p "$WORK/upd/srv/storage/app/arxeio"; echo "DB_PASSWORD=secret" > "$WORK/upd/srv/.env"
push() {   # push <file> <text> <message>: a new version on «GitHub»
  (cd "$WORK/upd/dev" && printf '%s\n' "$2" >> "$1" && G add -A && G commit -qm "$3" && G push -q origin HEAD:master 2>/dev/null)
}
upd() { (cd "$WORK/upd/srv" && env PATH="$WORK/bin:$PATH" FAKE_LOG="$LOG" OPS_BACKUP_DIR="$WORK/upd/backups" "$BASH_BIN" ./ops.sh "$@"); }
head_of() { git -C "$WORK/upd/$1" rev-parse HEAD; }
: > "$LOG"
if out=$(upd update 2>&1) && printf '%s' "$out" | grep -q "Already the newest version" && ! grep -q "artisan down" "$LOG"; then
  ok "update: nothing new → says so, changes nothing"; else printf '%s\n' "$out"; fail "update with nothing new"; fi
push app.txt b "v2: a change"
: > "$LOG"; h=$(head_of srv)
if ! echo no | upd update >/dev/null 2>&1 && [ "$(head_of srv)" = "$h" ] && ! grep -q "artisan down" "$LOG" && ! grep -q mysqldump "$LOG"; then
  ok "update: nothing without yes"; else fail "update without yes"; fi
: > "$LOG"
if out=$(echo yes | upd update 2>&1) && [ "$(head_of srv)" = "$(head_of dev)" ] && printf '%s' "$out" | grep -q "v2: a change" \
   && before "artisan down" "mysqldump" && before "mysqldump" "compose up -d" && before "compose up -d" "composer install --no-dev" \
   && before "composer install" "artisan migrate --force" && before "artisan migrate --force" "restart app scheduler" \
   && before "restart app scheduler" "artisan up" && ! grep -q -- "--build" "$LOG" \
   && ls -d "$WORK"/upd/backups/before-update-*/database.sql.gz >/dev/null 2>&1; then
  ok "update: what is new shown, down → backup → code → up -d → composer → migrate → restart → up"; else printf '%s\n' "$out"; fail "update order"; fi
if before "artisan migrate --force" "app chmod -R a+rwx storage/framework/cache" && before "storage/framework/cache" "artisan up"; then
  ok "update: the cache's folders opened after the root migrate (C22)"; else fail "update without opening the cache"; fi
if ! grep -q "image prune" "$LOG"; then ok "update: no image clean-up when the image was not rebuilt (P10)"; else fail "update pruned without a rebuild"; fi
# the steps after the pull come from the NEW ops.sh: a version that adds a step brings it
sed 's/say "5\/5 Open"/echo "NEW-STEP-RAN"; say "5\/5 Open"/' "$WORK/upd/dev/ops.sh" > "$WORK/upd/ops.new" && cat "$WORK/upd/ops.new" > "$WORK/upd/dev/ops.sh"
push docker/entrypoint.sh "echo hi" "v3: ops.sh and docker/ changed"
: > "$LOG"
if out=$(upd update --yes 2>&1) && printf '%s' "$out" | grep -q "NEW-STEP-RAN" && grep -q "compose up -d --build" "$LOG" \
   && before "up -d --build" "composer install" && before "artisan up" "docker image prune -f"; then
  ok "update: the new ops.sh runs the steps after the pull; docker/ changed → image rebuilt"; else printf '%s\n' "$out"; fail "update with a new ops.sh"; fi
# P14 (owner, the rehearsal 2026-12-11): import-old empties storage/app/arxeio and trash, and with them the placeholders
# the code ships there (dummy files, protocol.sqlite*); update took them for code files changed on the server and
# stopped. Only missing ones are put back; a placeholder changed, or a deleted file outside storage/, still stops it.
(cd "$WORK/upd/dev" && mkdir -p storage/app/arxeio/emails storage/app/trash && echo x > storage/app/arxeio/emails/dummy \
  && echo x > storage/app/trash/dummy && echo db > storage/app/arxeio/protocol.sqlite && G add -A && G commit -qm "placeholders" \
  && G push -q origin HEAD:master 2>/dev/null)
upd update --yes >/dev/null 2>&1
rm -rf "$WORK/upd/srv/storage/app/arxeio/emails" "$WORK/upd/srv/storage/app/trash" "$WORK/upd/srv/storage/app/arxeio/protocol.sqlite"
push app.txt p14 "v3b: after an import-old"
: > "$LOG"
if out=$(upd update --yes 2>&1) && [ "$(head_of srv)" = "$(head_of dev)" ] && [ -f "$WORK/upd/srv/storage/app/trash/dummy" ] \
   && [ -f "$WORK/upd/srv/storage/app/arxeio/emails/dummy" ] && [ -f "$WORK/upd/srv/storage/app/arxeio/protocol.sqlite" ] \
   && [ -z "$(git -C "$WORK/upd/srv" status --porcelain --untracked-files=no)" ] && printf '%s' "$out" | grep -q "placeholder"; then
  ok "update: the placeholders an import-old deleted are put back, the update goes on (P14)"; else printf '%s\n' "$out"; fail "update after import-old"; fi
# Codex review on #362: git recreates a missing folder (arxeio/emails, trash) as the host user's, 0755: the web server
# (www-data) could not write there; the folders are opened again after a restore
if grep -q "chmod -R a+rwX storage/app" "$LOG"; then ok "update: storage/app opened again after the placeholders came back (P14)"
else fail "update without opening storage/app after the placeholders"; fi
echo "changed" > "$WORK/upd/srv/storage/app/arxeio/protocol.sqlite"; push app.txt p14b "v3c"; h=$(head_of srv); : > "$LOG"
if out=$(upd update --yes 2>&1); then st=0; else st=1; fi
if [ $st = 1 ] && printf '%s' "$out" | grep -q "protocol.sqlite" && [ "$(head_of srv)" = "$h" ] && [ "$(cat "$WORK/upd/srv/storage/app/arxeio/protocol.sqlite")" = changed ]; then
  ok "update: a placeholder CHANGED (not missing) still stops it, untouched (P14)"; else printf '%s\n' "$out"; fail "update with a changed placeholder"; fi
git -C "$WORK/upd/srv" checkout -q -- storage/app/arxeio/protocol.sqlite
rm "$WORK/upd/srv/Dockerfile"; h=$(head_of srv); : > "$LOG"
if out=$(upd update --yes 2>&1); then st=0; else st=1; fi
if [ $st = 1 ] && printf '%s' "$out" | grep -q "Dockerfile" && [ "$(head_of srv)" = "$h" ] && [ ! -e "$WORK/upd/srv/Dockerfile" ]; then
  ok "update: a code file deleted outside storage/ still stops it (P14)"; else printf '%s\n' "$out"; fail "update with a deleted code file"; fi
git -C "$WORK/upd/srv" checkout -q -- Dockerfile
upd update --yes >/dev/null 2>&1   # caught up, so the tests below find the version before their update at HEAD~1
# a code file changed by hand on the server: stops before anything
push app.txt c "v4"
echo "edited on the server" >> "$WORK/upd/srv/app.txt"; : > "$LOG"; h=$(head_of srv)
if out=$(upd update --yes 2>&1); then st=0; else st=1; fi
if [ $st = 1 ] && printf '%s' "$out" | grep -q "app.txt" && printf '%s' "$out" | grep -q "git checkout -- <file>" \
   && [ "$(head_of srv)" = "$h" ] && ! grep -q "artisan down" "$LOG"; then
  ok "update: a code file changed on the server → stops, names it, nothing done"; else printf '%s\n' "$out"; fail "update with a changed file"; fi
git -C "$WORK/upd/srv" checkout -q -- app.txt
# a step fails: the application stays closed, the message says how to go on or go back
: > "$LOG"
if out=$( (FAKE_MIGRATE_BAD=1 upd update --yes) 2>&1); then st=0; else st=1; fi
if [ $st = 1 ] && ! grep -q "restart app scheduler" "$LOG" && [ "$(grep -c "artisan up" "$LOG")" = 0 ] \
   && printf '%s' "$out" | grep -q "update --again" && printf '%s' "$out" | grep -q "update --back .*before-update-"; then
  ok "update: a failed migrate leaves it closed, with --again and the way back"; else printf '%s\n' "$out"; fail "update with a failed migrate"; fi
# P11 (review of P09): the way back the message gives. The branch moves back (no detached checkout), the libraries of
# that version and a restart before the old ops.sh's restore; then a plain update finds the new version new again
bk=$(printf '%s' "$out" | sed -n 's/.*update --back \([^ ]*before-update-[^ ]*\).*/\1/p' | sed -n 1p)
v3=$(git -C "$WORK/upd/srv" rev-parse HEAD~1); : > "$LOG"
# review of P11: a step that fails after the code went back prints the rest as commands the older ops.sh need not
# know (an ops.sh before P11 took «update --back» for a forward update); nothing is restored yet
: > "$LOG"
if out=$( (FAKE_COMPOSER_BAD=1 upd update --back "$bk" --yes) 2>&1); then st=0; else st=1; fi
if [ $st = 1 ] && [ "$(head_of srv)" = "$v3" ] && ! grep -q "DROP DATABASE" "$LOG" && ! grep -q "artisan up" "$LOG" \
   && printf '%s' "$out" | grep -q "git reset --hard $v3" && printf '%s' "$out" | grep -q "composer install --no-dev" \
   && printf '%s' "$out" | grep -q "^  OPS_BACKUP_MADE=[^ ]*/before-back-[^ ]* ./ops.sh restore $bk$" && ! printf '%s' "$out" | grep -q "update --back"; then
  ok "update --back: a failed step after the code went back prints commands that need no new ops.sh"; else printf '%s\n' "$out"; fail "update --back failing after the reset"; fi
# review of P11: the backup of now is made before the code moves, so it names the version that ran then; a backup
# that fails leaves the code where it is and opens the application again
git -C "$WORK/upd/srv" reset -q --hard "$(head_of dev)"; h=$(head_of srv); : > "$LOG"
if out=$( (FAKE_DUMP_BAD=1 upd update --back "$bk" --yes) 2>&1); then st=0; else st=1; fi
if [ $st = 1 ] && [ "$(head_of srv)" = "$h" ] && printf '%s' "$out" | grep -q "backup of now failed" \
   && before "artisan down" "artisan up" && ! grep -q "compose up -d" "$LOG"; then
  ok "update --back: a failed backup of now changes nothing and opens again"; else printf '%s\n' "$out"; fail "update --back with a failed backup"; fi
rm -rf "$WORK"/upd/backups/before-back-* "$WORK"/upd/backups/before-restore-*
now_v=$(git -C "$WORK/upd/srv" rev-parse --short HEAD)
: > "$LOG"
if [ -n "$bk" ] && out=$(upd update --back "$bk" --yes 2>&1) && [ "$(head_of srv)" = "$v3" ] \
   && nb=$(ls -d "$WORK"/upd/backups/before-back-* 2>/dev/null | sed -n 1p) && [ -n "$nb" ] \
   && grep -qx "code version: $now_v" "$nb/README.txt" && [ -z "$(ls -d "$WORK"/upd/backups/before-restore-* 2>/dev/null)" ] \
   && [ "$(first mysqldump)" -lt "$(first "compose up -d")" ] && [ "$(grep -c mysqldump "$LOG")" = 1 ] \
   && [ "$(git -C "$WORK/upd/srv" symbolic-ref --short HEAD)" = master ] \
   && [ "$(first "artisan down")" -lt "$(first "compose up -d")" ] && before "compose up -d" "composer install --no-dev" \
   && before "composer install" "restart app scheduler" && before "restart app scheduler" "DROP DATABASE" \
   && before "DROP DATABASE" "artisan migrate --force" && before "artisan migrate --force" "artisan up" && ! grep -q -- "--build" "$LOG"; then
  ok "update --back: master moved back, libraries, restart, then restore of that backup"; else printf '%s\n' "$out"; fail "update --back"; fi
: > "$LOG"
if out=$(upd update --yes 2>&1) && ! printf '%s' "$out" | grep -q "Already the newest" && [ "$(head_of srv)" = "$(head_of dev)" ] \
   && grep -q "artisan migrate --force" "$LOG"; then
  ok "update after --back: the new version is new again, every step runs"; else printf '%s\n' "$out"; fail "update after --back"; fi
# review of P11: a damaged backup is refused before the application closes or the code moves
dmg="$WORK/upd/backups/before-update-2026-01-01_000000"; mkdir -p "$dmg"; cp "$bk/README.txt" "$dmg/"
echo "not gzip" > "$dmg/database.sql.gz"; h=$(head_of srv); : > "$LOG"
if out=$(upd update --back "$dmg" --yes 2>&1); then st=0; else st=1; fi
if [ $st = 1 ] && printf '%s' "$out" | grep -q "database.sql.gz is damaged" && [ "$(head_of srv)" = "$h" ] && ! grep -q "artisan down" "$LOG"; then
  ok "update --back: a damaged backup is refused before anything changes"; else printf '%s\n' "$out"; fail "update --back with a damaged backup"; fi
rm -rf "$dmg"
if ! upd update --back "$WORK/upd" --yes >/dev/null 2>&1 && ! upd update --bak --yes >/dev/null 2>&1; then
  ok "update --back: a folder that is not a backup, or a wrong option, stops it"; else fail "update --back checks"; fi
rm -rf "$WORK"/upd/srv/storage/app-before-restore-*
# --again: the steps once more on the same code
: > "$LOG"
if out=$(upd update --again --yes 2>&1) && grep -q "artisan migrate --force" "$LOG" && grep -q "artisan up" "$LOG" \
   && grep -q -- "up -d --build" "$LOG"; then
  ok "update --again: the steps again, the image rebuilt"; else printf '%s\n' "$out"; fail "update --again"; fi
# P24: a newer version on GitHub while --again runs: it is listed as NOT taken, the question does not say «UPDATE to the
# newest version», the code stays, the steps run, and the end says ./ops.sh update takes it; a plain update then does
push app.txt "v-again" "v-again: newer on GitHub"
h=$(head_of srv)
: > "$LOG"
if out=$(upd update --again --yes 2>&1) && [ "$(head_of srv)" = "$h" ] \
   && printf '%s\n' "$out" | grep -q "Newer on GitHub (1), NOT taken by --again" && printf '%s\n' "$out" | grep -q "v-again: newer on GitHub" \
   && printf '%s\n' "$out" | grep -q "The update's steps run again on the code the server has" \
   && ! printf '%s\n' "$out" | grep -q "UPDATE to the newest version" && printf '%s\n' "$out" | grep -q "2/2 The code stays as it is (--again)" \
   && printf '%s\n' "$out" | grep -q "a newer version is on GitHub: once this is done, ./ops.sh update takes it" \
   && grep -q "artisan migrate --force" "$LOG" && grep -q "artisan up" "$LOG"; then
  ok "update --again with a newer version on GitHub: says it is not taken, the code stays, the steps run (P24)"
else printf '%s\n' "$out"; fail "update --again with a newer version"; fi
if out=$(upd update --yes 2>&1) && [ "$(head_of srv)" = "$(head_of dev)" ] && printf '%s\n' "$out" | grep -q "UPDATE to the newest version" \
   && printf '%s\n' "$out" | grep -q "2/2 The new code" && ! printf '%s\n' "$out" | grep -q "NOT taken"; then
  ok "update after it: takes the newer version, worded as before (P24)"; else printf '%s\n' "$out"; fail "update after --again"; fi
# P22: the build asks Docker Desktop's credential helper, which an SSH session signed in with a key cannot reach:
# Docker's message, then what it means and the two ways on, then the usual STOPPED text; nothing else runs
: > "$LOG"
if out=$( (FAKE_CREDS_BAD=1 upd update --again --yes) 2>&1); then st=0; else st=1; fi
if [ "$st" = 1 ] && printf '%s\n' "$out" | grep -q "error getting credentials - err" \
   && printf '%s\n' "$out" | grep -q "^WHY: Docker could not read the logins it keeps" \
   && printf '%s\n' "$out" | grep -q "server's own Ubuntu window" \
   && printf '%s\n' "$out" | grep -qF "echo 'export DOCKER_CONFIG=\$HOME/.docker-nocreds' >> ~/.bashrc" \
   && printf '%s\n' "$out" | grep -qF 'echo $DOCKER_CONFIG' && printf '%s\n' "$out" | grep -q "remove that line from ~/.bashrc" \
   && printf '%s\n' "$out" | grep -q "If in doubt, check" \
   && [ "$(printf '%s\n' "$out" | grep -n "/.bashrc$" | head -1 | cut -d: -f1)" -lt "$(printf '%s\n' "$out" | grep -n "If in doubt" | cut -d: -f1)" ] \
   && printf '%s\n' "$out" | grep -q "DOCKER_CONFIG=~/.docker-nocreds docker compose ps && DOCKER_CONFIG=~/.docker-nocreds docker buildx version" \
   && printf '%s\n' "$out" | grep -q "DOCKER_CONFIG=~/.docker-nocreds ./ops.sh update --again" \
   && [ "$(printf '%s\n' "$out" | grep -n "error getting credentials - err" | cut -d: -f1)" -lt "$(printf '%s\n' "$out" | grep -n "^WHY:" | cut -d: -f1)" ] \
   && [ "$(printf '%s\n' "$out" | grep -n "^WHY:" | cut -d: -f1)" -lt "$(printf '%s\n' "$out" | grep -n "^STOPPED: the image could not be built" | cut -d: -f1)" ] \
   && printf '%s\n' "$out" | grep -q "run the steps again:  ./ops.sh update --again" && printf '%s\n' "$out" | grep -q "update --back .*before-update-" \
   && ! grep -q "composer install" "$LOG" && ! grep -q "artisan up" "$LOG"; then
  ok "update: a build refused for Docker's stored logins → Docker's message, the hint (the ~/.bashrc line first, P25), then STOPPED with --again / --back (P22)"
else printf '%s\n' "$out"; fail "update with the credential helper's failure"; fi
# another build failure: Docker's message and STOPPED as before, no hint
: > "$LOG"
if out=$( (FAKE_BUILD_BAD=1 upd update --again --yes) 2>&1); then st=0; else st=1; fi
if [ "$st" = 1 ] && printf '%s\n' "$out" | grep -q "apt-get update.* exit code: 100" && ! printf '%s\n' "$out" | grep -q "WHY:\|DOCKER_CONFIG" \
   && printf '%s\n' "$out" | grep -q "^STOPPED: the image could not be built" && ! grep -q "composer install" "$LOG"; then
  ok "update: another build failure stops as before, without the logins' hint (P22)"; else printf '%s\n' "$out"; fail "update with another build failure"; fi
# review of P09: far behind (more than a pipe holds of `git log`), the list is cut by git: no SIGPIPE stops the update
long=$(printf 'x%.0s' $(seq 1 3000))
(cd "$WORK/upd/dev" && for i in $(seq 1 40); do G commit -q --allow-empty -m "v5-$i $long"; done && G push -q origin HEAD:master 2>/dev/null)
: > "$LOG"
out=$(echo no | upd update 2>&1) || true
if printf '%s' "$out" | grep -q "you did not type yes" && [ "$(printf '%s\n' "$out" | grep -c ' v5-')" = 20 ] && ! grep -q "artisan down" "$LOG"; then
  ok "update: far behind, the 20 newest listed and the question asked (no SIGPIPE)"; else printf '%s\n' "$out" | cut -c1-80 | tail -5; fail "update far behind"; fi
# P10: cleanup. Backups made before changes beyond the newest 3 (by the date in the name), a restore's old files and
# .env copies after a week, the old server's copied files after a month; never the operator's own backups
rm -rf "$WORK/backups"/* "$WORK"/repo/storage/app-before-restore-* "$WORK"/repo/.env.before-backup-key-*
now=$(date +%Y-%m-%d_%H%M%S)
for d in before-update-2026-01-01_120000 before-update-2026-01-02_120000 before-update-2026-01-03_120000 \
         before-restore-2026-01-04_120000 before-update-2026-01-05_120000 before-import-old-2025-12-01_100000 \
         protocol-backup-2020-01-01_000000; do mkdir -p "$WORK/backups/$d"; echo x > "$WORK/backups/$d/database.sql.gz"; done
mkdir -p "$WORK/repo/storage/app-before-restore-2020-01-01_000000/arxeio" "$WORK/repo/storage/app-before-restore-$now"
mkdir -p "$WORK/repo/storage/app-before-restore-20200101-0930"   # a restore by hand (backups-and-restore.md)
echo k > "$WORK/repo/.env.before-backup-key-2020-01-01_000000"; echo k > "$WORK/repo/.env.before-backup-key-$now"
mkdir -p "$WORK/repo/local-data/server-files/arxeio"; touch -t 202001010000 "$WORK/repo/local-data/server-files"
cleaned() {   # every one of the expected deletions done, every kept thing still there
  [ ! -e "$WORK/backups/before-update-2026-01-01_120000" ] && [ ! -e "$WORK/backups/before-update-2026-01-02_120000" ] \
  && [ ! -e "$WORK/backups/before-import-old-2025-12-01_100000" ] && [ -d "$WORK/backups/before-update-2026-01-03_120000" ] \
  && [ -d "$WORK/backups/before-restore-2026-01-04_120000" ] && [ -d "$WORK/backups/before-update-2026-01-05_120000" ] \
  && [ -d "$WORK/backups/protocol-backup-2020-01-01_000000" ] \
  && [ ! -e "$WORK/repo/storage/app-before-restore-2020-01-01_000000" ] && [ ! -e "$WORK/repo/storage/app-before-restore-20200101-0930" ] && [ -d "$WORK/repo/storage/app-before-restore-$now" ] \
  && [ ! -e "$WORK/repo/.env.before-backup-key-2020-01-01_000000" ] && [ -f "$WORK/repo/.env.before-backup-key-$now" ] \
  && [ ! -e "$WORK/repo/local-data/server-files" ] && [ -f "$WORK/repo/.env" ] && [ -f "$WORK/repo/storage/app/arxeio/Φ.1/new.pdf" ]
}
: > "$LOG"
if ! out=$(echo no | ops cleanup 2>&1) && [ -d "$WORK/backups/before-update-2026-01-01_120000" ] && [ -d "$WORK/repo/local-data/server-files" ] \
   && printf '%s' "$out" | grep -q "before-update-2026-01-01_120000" && ! printf '%s' "$out" | grep -q "before-update-2026-01-05" \
   && ! printf '%s' "$out" | grep -q "protocol-backup-2020" && ! grep -q "prune" "$LOG"; then
  ok "cleanup: lists what it would delete, nothing without yes"; else printf '%s\n' "$out"; fail "cleanup without yes"; fi
# P17: the promise is what is really deleted (on the server: «RECLAIMABLE 836.5MB», then 0B freed); «at least» only
# when du failed on something
if printf '%s\n' "$out" | grep -q "^  total: [0-9.]* [kM]*B$" \
   && printf '%s\n' "$out" | grep -q "images with no name (left by an update that rebuilt the image): 2, 1.2 GB$" \
   && printf '%s\n' "$out" | grep -q "build cache older than 30 days: 0B (of all the build cache, 836.5MB; the newer part stays" \
   && ! printf '%s\n' "$out" | grep -q "at least\|RECLAIMABLE"; then
  ok "cleanup: lists what Docker will really delete; no «at least» when every folder was read (P17)"; else printf '%s\n' "$out"; fail "cleanup's listing"; fi
if ! ops cleanup --keep x >/dev/null 2>&1 && ! ops cleanup --kep 2 >/dev/null 2>&1; then ok "cleanup: a wrong option or number stops it"; else fail "cleanup options"; fi
: > "$LOG"
if out=$(echo yes | ops cleanup 2>&1) && cleaned && grep -q "docker image prune -f" "$LOG" && grep -q "docker builder prune -f --filter until=720h" "$LOG"; then
  ok "cleanup: keeps the newest 3 and your own backups, deletes the old ones, prunes Docker"; else printf '%s\n' "$out"; ls "$WORK/backups"; fail "cleanup"; fi
# P17: it ends with what it freed: the folders deleted (measured before) and what Docker reported
listed=$(printf '%s\n' "$out" | sed -n 's/^  total: //p')
if printf '%s\n' "$out" | grep -q "^  Docker: 1.2 GB$" \
   && printf '%s\n' "$out" | tail -n 1 | grep -q "^Done. Freed in all: 1.2 GB (folders and files $listed, Docker 1.2 GB).$"; then
  ok "cleanup: ends with the space freed, folders and Docker (P17)"; else printf '%s\n' "$out"; fail "cleanup's total freed"; fi
if out=$(ops cleanup --yes 2>&1) && printf '%s' "$out" | grep -q "nothing:"; then ok "cleanup: again, nothing left to delete"; else fail "cleanup twice"; fi
: > "$LOG"
if ops cleanup --keep 1 --yes >/dev/null 2>&1 && [ ! -e "$WORK/backups/before-update-2026-01-03_120000" ] \
   && [ ! -e "$WORK/backups/before-restore-2026-01-04_120000" ] && [ -d "$WORK/backups/before-update-2026-01-05_120000" ] \
   && [ -d "$WORK/backups/protocol-backup-2020-01-01_000000" ]; then
  ok "cleanup --keep 1: only the newest backup made before a change stays"; else ls "$WORK/backups"; fail "cleanup --keep 1"; fi

# review of P10: a restore's old folder with a part only the containers can read (mode 000 for this user) does not
# stop the clean-up: its size is not fully known, the rest is deleted, it is named «NOT deleted» (the fake container
# deletes nothing); as root everything is readable, so only as a normal user
if [ "$(id -u)" != 0 ]; then
  rm -rf "$WORK/backups"/*
  for d in before-update-2026-01-01_120000 before-update-2026-01-02_120000 before-update-2026-01-03_120000 before-update-2026-01-04_120000; do
    mkdir -p "$WORK/backups/$d"; done
  locked="$WORK/repo/storage/app-before-restore-2020-02-02_000000"; mkdir -p "$locked/www/inner"; echo f > "$locked/www/inner/f"
  chmod 000 "$locked/www"; : > "$LOG"
  if out=$(ops cleanup --yes 2>&1) && [ ! -e "$WORK/backups/before-update-2026-01-01_120000" ] \
     && printf '%s' "$out" | grep -q "NOT deleted.*app-before-restore-2020-02-02_000000" \
     && printf '%s' "$out" | grep -q "total: at least .* (a folder could not be read whole)" \
     && grep -q "exec -T app rm -rf /var/www/html/storage/app-before-restore-2020-02-02_000000" "$LOG"; then
    ok "cleanup: an unreadable folder does not stop it; tried in the container, named NOT deleted"; else printf '%s\n' "$out"; fail "cleanup with an unreadable folder"; fi
  chmod 755 "$locked/www"; rm -rf "$locked"
fi

# an older version chosen by hand (the way back of updates.md): says how to come back
git -C "$WORK/upd/srv" checkout -q HEAD~1; : > "$LOG"
if ! upd update --yes 2>&1 | grep -q "git checkout master" || grep -q "artisan down" "$LOG"; then
  fail "update on a detached HEAD"; else ok "update: on an older version by hand → says git checkout master"; fi

echo "bash: $("$BASH_BIN" -c 'echo $BASH_VERSION') · $(uname -s 2>/dev/null)"
# disk-report (P21): the drives' real free space for the application, from the user's cron
mkdir -p "$WORK/win/c/Users/office/AppData/Roaming/Docker" "$WORK/win/d/protocol-backups" "$WORK/win/e" "$WORK/repo/storage/conf" "$WORK/repo/storage/logs"
printf '{\n  "CustomWslDistroDir": "D:\\\\Docker",\n  "x": 1\n}\n' > "$WORK/win/c/Users/office/AppData/Roaming/Docker/settings-store.json"
CRONTAB="$WORK/crontab"   # with a rehearsal's lines in a folder whose name starts with this one's (review of P21)
printf '0 3 * * * echo mine\n*/30 * * * * cd x && ./ops.sh disk-report --quiet # protocol-disk-report %s-rehearsal\n' "$WORK/repo" > "$CRONTAB"
cat > "$WORK/bin/crontab" <<'FAKE'
#!/bin/sh
case "$1" in -l) [ -f "$FAKE_CRONTAB" ] && cat "$FAKE_CRONTAB" || exit 1 ;; -) cat > "$FAKE_CRONTAB" ;; esac
FAKE
cat > "$WORK/bin/pgrep" <<'FAKE'
#!/bin/sh
[ -n "${FAKE_CRON_OFF:-}" ] && exit 1; [ "$2" = cron ]
FAKE
chmod +x "$WORK/bin/crontab" "$WORK/bin/pgrep"
cp "$WORK/repo/.env" "$WORK/env.saved"; echo "OFFSITE_BACKUP_DIR=$WORK/win/d/protocol-backups" >> "$WORK/repo/.env"
dr() { (cd "$WORK/repo" && env PATH="$WORK/bin:$PATH" FAKE_LOG="$LOG" FAKE_CRONTAB="$CRONTAB" OPS_WIN_DRIVES="$WORK/win" "$BASH_BIN" ./ops.sh disk-report "$@" 2>&1); }
REPORT="$WORK/repo/storage/conf/host-disks.json"
out=$(OPS_WSL=1 OPS_UBUNTU_DRIVE=e dr) || true
holds() { python3 -c 'import json,sys; d=json.load(open(sys.argv[1])); print(" ".join(x["name"]+"="+",".join(x["holds"]) for x in d["drives"]), d["host"], all(x["size"]>0 and 0<=x["free"]<=x["size"] for x in d["drives"]))' "$REPORT"; }
if [ "$(holds)" = "C:= D:=database,offsite E:=files,archive wsl True" ] && printf '%s\n' "$out" | grep -q "^  D: .* free of .*(the database, the backups' folder)" \
   && ! ls "$WORK/repo/storage/conf" | grep -q tmp; then
  ok "disk-report on WSL: every drive, Docker's disk from its setting, Ubuntu's, the backups' folder (P21)"; else printf '%s\n' "$out"; holds || true; fail "disk-report on WSL"; fi
rm -f "$WORK/win/c/Users/office/AppData/Roaming/Docker/settings-store.json"; mkdir -p "$WORK/win/c/Users/office/AppData/Local/Docker/wsl"
out=$(OPS_WSL=1 OPS_UBUNTU_DRIVE=e dr --quiet) || true
if [ -z "$out" ] && [ "$(holds)" = "C:=database D:=offsite E:=files,archive wsl True" ]; then
  ok "disk-report --quiet: nothing printed; Docker's disk on C: by default (P21)"; else printf '%s\n' "$out"; holds || true; fail "disk-report --quiet"; fi
out=$(OPS_WSL=0 dr) || true
if holds | grep -q "files" && holds | grep -q " linux True$" && [ "$(holds | tr ' ' '\n' | grep -c files)" = 1 ]; then
  ok "disk-report on Linux: the filesystems of the data, each once (P21)"; else printf '%s\n' "$out"; holds || true; fail "disk-report on Linux"; fi
# --install: the report, then two cron lines marked with this folder; again changes nothing; other lines stay
out=$(OPS_WSL=1 OPS_UBUNTU_DRIVE=e dr --install) && out=$(OPS_WSL=1 OPS_UBUNTU_DRIVE=e dr --install) || true
if [ "$(grep -c "protocol-disk-report $WORK/repo\$" "$CRONTAB")" = 2 ] && grep -q '^0 3 \* \* \* echo mine$' "$CRONTAB" \
   && grep -q "protocol-disk-report $WORK/repo-rehearsal\$" "$CRONTAB" \
   && grep -q "^\*/30 \* \* \* \* cd '$WORK/repo' && OPS_WSL=1 OPS_UBUNTU_DRIVE=e OPS_DOCKER_DRIVE=c ./ops.sh disk-report --quiet > storage/logs/disk-report.log 2>&1 # " "$CRONTAB" \
   && grep -q "^@reboot sleep 90 && cd '$WORK/repo' && " "$CRONTAB" && ! printf '%s\n' "$out" | grep -q "WARNING"; then
  ok "disk-report --install: two marked cron lines with the drives, once; other lines kept (P21)"; else printf '%s\n' "$out"; cat "$CRONTAB"; fail "disk-report --install"; fi
out=$(FAKE_CRON_OFF=1 OPS_WSL=1 OPS_UBUNTU_DRIVE=e dr --install) || true
if printf '%s\n' "$out" | grep -q "WARNING: cron is not running" && printf '%s\n' "$out" | grep -q "systemd=true"; then
  ok "disk-report --install: says when cron does not run, and how on WSL (P21)"; else printf '%s\n' "$out"; fail "disk-report --install without cron"; fi
out=$(FAKE_CRONTAB="$CRONTAB" status_out)
out="$out
== end"   # the last section: section() drops the line before the next «== »
if section "$out" "Free space" | grep -q "^Report for the application: measured 20" && section "$out" "Free space" | grep -q "kept up to date by cron$"; then
  ok "status: the report's time and its cron lines (P21)"; else printf '%s\n' "$out"; fail "status with the report"; fi
out=$(dr --remove) || true
if ! grep -q "protocol-disk-report $WORK/repo\$" "$CRONTAB" && grep -q "protocol-disk-report $WORK/repo-rehearsal\$" "$CRONTAB" \
   && grep -q 'echo mine' "$CRONTAB" && [ -f "$REPORT" ] \
   && section "$(FAKE_CRONTAB="$CRONTAB" status_out; echo "== end")" "Free space" | grep -q "not kept up to date: ./ops.sh disk-report --install"; then
  ok "disk-report --remove: only its own lines go, not a rehearsal's in a folder of a longer name (P21)"; else cat "$CRONTAB"; fail "disk-report --remove"; fi
if ! dr --bogus >/dev/null && dr --bogus | grep -q "disk-report takes nothing, --install or --remove"; then
  ok "disk-report: an unknown option fails (P21)"; else fail "disk-report --bogus"; fi
cp "$WORK/env.saved" "$WORK/repo/.env"; rm -f "$WORK/bin/crontab" "$WORK/bin/pgrep" "$REPORT"

[ "$fails" -eq 0 ] || { echo "$fails failure(s)"; exit 1; }
echo "all ops.sh checks passed"
