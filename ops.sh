#!/usr/bin/env bash
# The system operator's tool for the production server (not inside the application's pages; developers use dev.sh).
# Run it in the Ubuntu window, in the code folder (cd ~/electronic_protocol). Guide: docs/manual/sysops/ops-sh.md
#
#   ./ops.sh status                          containers, version, pending database changes, last backup, free space
#   ./ops.sh backup [folder]                 everything: database + files + .env, in <folder>/protocol-backup-<date>
#                                            (default ~/protocol-backups); checked before it says «done»
#   ./ops.sh restore <backup folder>         puts a backup back (database and files); what is there now is backed up first
#   ./ops.sh restore-full [name]             puts an in-app full backup back (full-…, as on the backups page): checked
#                                            first, a safety backup, put back on a failure; without a name: the list
#   ./ops.sh restore-full --recover <folder> emergency: a restore and its roll-back both failed (the application stayed
#                                            closed): the backup in <folder> (named by the failure's message) loaded
#                                            without reading the database first
#   ./ops.sh export-full [name] [folder]     a full backup written out as an ordinary folder: database.sql.gz and
#                                            files/ with every file under its real name, each checked (the application
#                                            does not change); without a name: the list
#   ./ops.sh restore-test                    a test restore now: the newest in-app full backup loaded into a scratch
#                                            database and checked (the application does not change); the first time it
#                                            also gives the database user the right to create that database
#   ./ops.sh backup-key [--new]              the key of the encrypted full backups: made, written into .env (BACKUP_KEY)
#                                            and shown once with its fingerprint; already there: its fingerprint only;
#                                            --new replaces it (the old one kept in BACKUP_OLD_KEYS, its backups readable)
#   ./ops.sh import-old <dump> <old files>   OLD → NEW: the old version's database (phpMyAdmin export: .sql, .sql.gz or
#                                            .zip) and its storage\app folder replace the new version's data (the move,
#                                            or the way forward again after a way back); a backup is made first
#   ./ops.sh export-old [folder]             NEW → OLD (the way back): closes the new version, backs it up, writes the
#                                            database for the old version (XAMPP) and copies the files, in
#                                            <folder>/for-old-version-<date> (default local-data); prints the Windows steps
#   ./ops.sh update [--again]                the newest version from GitHub: what is new, «yes», a backup, the
#                                            application closed, the code, the containers (image rebuilt if needed), PHP
#                                            libraries, database changes, restart, open; --again: the steps once more
#   ./ops.sh update --back [backup folder]   back to the version before an update with its data (default: the newest
#                                            before-update-… backup): code, image, libraries, restart, then restore
#   ./ops.sh cleanup [--keep <n>]            deletes what piles up: the backups made before changes (all but the newest
#                                            3, or <n>), a restore's old files and the copies of .env after a week, the
#                                            old server's copied files after a month, Docker's unused images and old
#                                            build cache; lists it with sizes and asks «yes» first
#   ./ops.sh disk-report [--install|--remove] the drives' real free space, for the application's «Αντίγραφα ασφαλείας»
#                                            page (storage/conf/host-disks.json); --install: every 30 minutes and at
#                                            start-up by this user's cron, --remove: no longer
#   ./ops.sh help                            this text (also -h, --help)
#
# Commands that replace data ask «yes» first; --yes (or OPS_YES=1) answers it (for scripts).
# OPS_BACKUP_DIR: where backups go (default ~/protocol-backups). OPS_COMPOSE replaces «docker compose» (developers).
#
# Examples:
#   ./ops.sh status                                          is everything running? how much space is left?
#   ./ops.sh backup                                          a backup in ~/protocol-backups
#   ./ops.sh backup /mnt/e/protocol-backups                  a backup straight onto drive E: (a USB disk)
#   OPS_BACKUP_DIR=/mnt/e/protocol-backups ./ops.sh restore ~/protocol-backups/protocol-backup-2026-12-04_210000
#                                                            restore; the backup of «now» goes to E: too
#   ./ops.sh restore-full                                    the in-app full backups, newest first
#   ./ops.sh restore-full full-2026-12-04_210000             restore one of them
#   ./ops.sh export-full full-2026-12-04_210000 /mnt/e/exports
#                                                            that backup as normal folders on drive E:
#   ./ops.sh backup-key                                      a key for encrypted full backups (write it down)
#   ./ops.sh import-old /mnt/c/move/protocol.sql "/mnt/c/xampp/htdocs/protocol/storage/app"
#                                                            the move: the old version's data into the new one
#   ./ops.sh export-old /mnt/c/move                          the way back: the data for the old version, on C:
#   ./ops.sh update                                          a new version: shows what is new, asks yes, does it all
#   ./ops.sh cleanup                                         what piles up over the months, with sizes; asks yes
#   ./ops.sh disk-report --install                           the free space on the backups page, kept up to date
set -euo pipefail
# errexit also inside $(…) (bash 4.4+, as on the server); every step of a backup is checked explicitly as well
shopt -s inherit_errexit 2>/dev/null || true
cd "$(dirname "$0")"

COMPOSE=${OPS_COMPOSE:-docker compose}
DOCKER=${OPS_DOCKER:-docker}           # P10: docker itself (image and build-cache clean-up)
BACKUPS=${OPS_BACKUP_DIR:-$HOME/protocol-backups}   # backups, and the ones made before each change
compose() { $COMPOSE "$@"; }            # word splitting of $COMPOSE intended
in_app() { compose exec -T app "$@"; }
artisan() { in_app php artisan "$@"; }
# R6s: as www-data, like the web pages and the scheduler (the files it writes stay theirs to delete)
artisan_www() { compose exec -T -u www-data app php artisan "$@"; }
# Z33 (C22): a root `artisan migrate` takes the full backups' lock (R6z's migration), and the file cache's folders it
# made were root's: the scheduler (www-data) could never take that lock again. config/cache.php opens new ones; this
# opens those made before, after every root migrate. Z33 (R7): files too exactly 0777 (a+rwx, not a+rwX's 0666): with
# 'permission' set the store chmods a file of another mode after every write, which only its owner (root) may
open_cache() { in_app chmod -R a+rwx storage/framework/cache || true; }
# a command in the db container with its own passwords ($MYSQL_ROOT_PASSWORD, $MYSQL_DATABASE never leave it)
in_db() { compose exec -T db sh -c "$1"; }
STAMP=$(date +%Y-%m-%d_%H%M%S)
YES=${OPS_YES:-}
ARGS=()
for a in "$@"; do if [ "$a" = "--yes" ]; then YES=1; else ARGS+=("$a"); fi; done
set -- "${ARGS[@]+"${ARGS[@]}"}"

say() { printf '\n== %s\n' "$*"; }
# the header comment, whatever its length
usage() { awk 'NR > 1 { if (!/^#/) exit; print }' "$0" | sed 's/^# \{0,1\}//'; }
die() { printf '\nSTOPPED: %s\n' "$*" >&2; exit 1; }
confirm() {   # confirm <what will happen>
  printf '\n%s\n' "$1"
  [ -n "$YES" ] && return 0
  printf 'Type yes to go on: '
  local answer; read -r answer || true
  [ "$answer" = "yes" ] || die "nothing was changed (you did not type yes)."
}
# R6u: a value of .env (the last line that sets it, quotes and CR removed), and one set in place (same file, same rights)
env_value() { sed -n "s/^$1=//p" .env | tail -n 1 | tr -d '"\r'"'"; }
set_env() {   # set_env <NAME> <value>
  local tmp; tmp=$(mktemp)
  awk -v k="$1" -v v="$2" 'BEGIN { done = 0 } $0 ~ "^" k "=" { if (!done) print k "=" v; done = 1; next } { print } END { if (!done) print k "=" v }' .env > "$tmp" \
    && cat "$tmp" > .env || { rm -f "$tmp"; die "$1 could not be written into .env."; }
  rm -f "$tmp"
}
abs() { case "$1" in /*) echo "$1" ;; *) echo "$PWD/$1" ;; esac; }
# P14 (owner, the rehearsal 2026-12-11): the code ships placeholders in the data folders (storage/app/arxeio/emails/dummy,
# trash/dummy, arxeio/protocol.sqlite*). import-old (and a restore) empty those folders, and update then took the
# placeholders for code files changed on the server and stopped. Put back only the MISSING ones: a placeholder that was
# changed, and any code file outside storage/, are still the update's «changed on the server».
restore_placeholders() {
  git rev-parse --git-dir >/dev/null 2>&1 || return 0
  local gone n
  gone=$(git ls-files -d -- storage 2>/dev/null) || return 0
  [ -n "$gone" ] || return 0
  n=$(printf '%s\n' "$gone" | wc -l | tr -d ' ')
  git ls-files -z -d -- storage | xargs -0 git checkout -q -- 2>/dev/null \
    || { in_app chmod -R a+rwX storage/app 2>/dev/null; git ls-files -z -d -- storage | xargs -0 git checkout -q -- 2>/dev/null; } || true
  # Codex review on #362: git recreates a missing folder (arxeio/emails, trash) as this user's, 0755, where the web
  # server (www-data) could no longer write: opened again, as import-old does
  in_app chmod -R a+rwX storage/app 2>/dev/null || true
  echo "  $n placeholder file(s) of the code put back in storage/ (a data step had emptied their folder)."
}
running() { [ -n "$(compose ps -q app 2>/dev/null)" ]; }
# P22 (the owner, over SSH, 2026-12-16): building the image asks Docker's credential helper first, even for public
# images; under Docker Desktop that helper is Windows' Credential Manager (credsStore "desktop.exe"), which a Windows
# OpenSSH session signed in with a key cannot reach: «error getting credentials … A specified logon session does not
# exist». compose_up runs `compose up` with its output shown as it comes and kept, and after a failure that shows that
# message prints what it means and the ways on (the caller's STOPPED text follows). The empty Docker configuration is
# not used automatically: the CLI then finds compose and buildx only in the system's plugin folders (docker/cli,
# cli-plugins/manager: <config dir>/cli-plugins, cliPluginsExtraDirs, then /usr/{local/,}{lib,libexec}/docker/cli-plugins),
# which nobody could check on the server's Docker Desktop: the hint had the owner check it first. P25 (owner, 2026-12-18):
# confirmed on the server (Docker Desktop's WSL integration: compose and buildx found, the image rebuilt, public images
# pulled without a login), so the hint now puts the permanent way first (DOCKER_CONFIG in ~/.bashrc) and keeps the
# check for «if in doubt».
creds_hint() {   # creds_hint <file with Docker's output>
  grep -qi -e 'error getting credentials' -e 'logon session does not exist' "$1" 2>/dev/null || return 0
  cat >&2 <<'EOF'

WHY: Docker could not read the logins it keeps («error getting credentials»). It asks for them before it builds the
image, even when it only needs public images. With Docker Desktop they are kept in Windows' Credential Manager, which
only a session with the Windows sign-in can reach: a terminal opened over SSH with a key (no password) cannot.
Ways on:
  - over SSH, once for good (recommended; it works with Docker Desktop's WSL integration): an empty Docker
    configuration for your Ubuntu sessions (public images need no login):
      mkdir -p ~/.docker-nocreds && echo '{}' > ~/.docker-nocreds/config.json
      echo 'export DOCKER_CONFIG=$HOME/.docker-nocreds' >> ~/.bashrc
    then sign in again (a new SSH session), check that  echo $DOCKER_CONFIG  shows that folder, and run the command
    below again. To undo it: remove that line from ~/.bashrc.
  - or only this once: put DOCKER_CONFIG=~/.docker-nocreds in front of the command below, e.g.
      DOCKER_CONFIG=~/.docker-nocreds ./ops.sh update --again
  - or run the command below again in the server's own Ubuntu window (at the server itself, or over a remote desktop).
  If in doubt, check that Docker still finds its parts with the empty configuration (both commands must answer; if
  one fails, use the server's own window):
      DOCKER_CONFIG=~/.docker-nocreds docker compose ps && DOCKER_CONFIG=~/.docker-nocreds docker buildx version
Manual: docs/manual/sysops/remote-terminal.md (building the image) and updates.md («If a step fails»).
EOF
}
compose_up() {   # compose_up <compose up's options>
  local out rc
  out=$(mktemp)
  if compose up "$@" 2>&1 | tee "$out"; then rc=0; else rc=${PIPESTATUS[0]}; [ "$rc" != 0 ] || rc=1; fi
  [ "$rc" = 0 ] || creds_hint "$out"
  rm -f "$out"
  return "$rc"
}
# P16 (the owner's rehearsal, 2026-12-11): Laravel makes every folder it creates 0700 (Flysystem's «private» default),
# owned by www-data: stamped/, livewire-tmp/, mail-cache/, a new folder Φ.… under arxeio/. This tool runs as the
# server's own user, so tar and cp could not open them («Permission denied»: no backup, and so no update). Before the
# host reads storage/app they are opened for reading (a+rX: read, and enter folders; nothing becomes writable), from
# inside the container, as root. config/filesystems.php makes new folders 0755; this opens those made before.
open_for_reading() { if running; then in_app chmod -R a+rX storage/app || true; fi; }
# P10: the date-time a folder or file carries at the end of its name (…-2026-12-04_210000), or nothing
# (also …-20261204-2130, the form of a restore done by hand in backups-and-restore.md, as 2026-12-04_213000)
stamp_of() {
  printf '%s\n' "$1" | sed -n -e 's/.*\([0-9]\{4\}-[0-9][0-9]-[0-9][0-9]_[0-9]\{6\}\)$/\1/p' \
    -e 's/.*-\([0-9]\{4\}\)\([0-9][0-9]\)\([0-9][0-9]\)-\([0-9][0-9]\)\([0-9][0-9]\)$/\1-\2-\3_\4\500/p'
}
# P10: the date-time <n> days ago in the same form (GNU date on the server; BSD date on a Mac)
days_ago() { date -d "$1 days ago" +%Y-%m-%d_%H%M%S 2>/dev/null || date -v-"$1"d +%Y-%m-%d_%H%M%S; }
# P17: «<date-time>\t<path>» of the newest <n> of the paths given, by the date-time in their names (sed, not head: a
# closed pipe would end the loop with SIGPIPE under pipefail)
newest() {   # newest <n> <path>...
  local n=$1 p st; shift
  for p in "$@"; do
    [ -e "$p" ] || continue
    st=$(stamp_of "$p"); [ -n "$st" ] || continue
    printf '%s\t%s\n' "$st" "$p"
  done | sort -r | sed -n "1,${n}p"
}
# P17: what made a backup, from its name
made_by() {
  case "$(basename "$1")" in
    protocol-backup-*) echo "./ops.sh backup" ;;
    before-update-*) echo "before an update" ;;
    before-back-*) echo "before update --back" ;;
    before-restore-*) echo "before a restore" ;;
    before-import-old-*) echo "before import-old" ;;
    before-export-old-*) echo "before export-old" ;;
    .env.before-backup-key-*) echo "before backup-key (.env only)" ;;
    *) echo "before a change" ;;
  esac
}
# P17: sizes added up exactly: Docker's («836.5MB», «1.2GB», «0B»; powers of 1000) to bytes, and bytes for people
to_bytes() {
  printf '%s\n' "$1" | awk '{ v = $0; sub(/[A-Za-z]+$/, "", v); u = substr($0, length(v) + 1)
    if (v == "" || v !~ /^[0-9.]+$/) { print ""; exit }
    m = 1; if (u == "kB" || u == "KB") m = 1e3; else if (u == "MB") m = 1e6; else if (u == "GB") m = 1e9; else if (u == "TB") m = 1e12
    else if (u != "B") { print ""; exit }
    printf "%.0f\n", v * m }'
}
human() {   # human <bytes>
  awk -v b="$1" 'BEGIN { split("B kB MB GB TB", u, " "); i = 1; while (b >= 1000 && i < 5) { b /= 1000; i++ }
    if (i == 1) printf "%d B\n", b; else printf "%.1f %s\n", b, u[i] }'
}
WIN_DRIVES=${OPS_WIN_DRIVES:-/mnt}   # where WSL shows the Windows drives (tests point it elsewhere)
# P03: the Windows folder of this Ubuntu's disk (from WSL's registry entry), or nothing outside WSL
wsl_disk_folder() {
  [ -n "${WSL_DISTRO_NAME:-}" ] && command -v powershell.exe >/dev/null 2>&1 || return 0
  powershell.exe -NoProfile -Command "(Get-ChildItem 'HKCU:\\Software\\Microsoft\\Windows\\CurrentVersion\\Lxss' | ForEach-Object { Get-ItemProperty \$_.PSPath } | Where-Object { \$_.DistributionName -eq '$WSL_DISTRO_NAME' }).BasePath" 2>/dev/null \
    | tr -d '\r' | sed 's/^\\\\?\\//' | head -n 1 || true
}

# P21 (owner, 2026-12-16): the drives' real free space for the application. The containers cannot see it (on WSL the
# code folder is on Ubuntu's virtual disk, whose df is its 1 TB maximum), so it is measured here, on the server, by
# the user's cron, and written where the app reads it (storage/ is the containers' /var/www/html/storage).
DISK_REPORT=storage/conf/host-disks.json
DISK_MARK="# protocol-disk-report $PWD"   # each folder its own cron lines (the rehearsal and the real one)
is_wsl() {
  case "${OPS_WSL:-}" in 1) return 0 ;; 0) return 1 ;; esac
  [ -e /proc/sys/fs/binfmt_misc/WSLInterop ] || grep -qi microsoft /proc/version 2>/dev/null
}
# the drive letter (lower case) of Ubuntu's disk: given by the cron line (cron has no WSL_DISTRO_NAME), else asked
ubuntu_drive() {
  if [ -n "${OPS_UBUNTU_DRIVE:-}" ]; then echo "$OPS_UBUNTU_DRIVE"; return; fi
  wsl_disk_folder | cut -c1 | tr 'A-Z' 'a-z'
}
# the drive of Docker Desktop's disk (the database): its setting «disk image location», else C: where Docker is installed
docker_drive() {
  if [ -n "${OPS_DOCKER_DRIVE:-}" ]; then echo "$OPS_DOCKER_DRIVE"; return; fi
  local f d
  for f in "$WIN_DRIVES"/c/Users/*/AppData/Roaming/Docker/settings-store.json "$WIN_DRIVES"/c/Users/*/AppData/Roaming/Docker/settings.json; do
    [ -f "$f" ] || continue
    d=$(sed -n 's/.*"CustomWslDistroDir"[[:space:]]*:[[:space:]]*"\([A-Za-z]\):.*/\1/p' "$f" | head -n 1 | tr 'A-Z' 'a-z')
    if [ -n "$d" ]; then echo "$d"; return; fi
  done
  for f in "$WIN_DRIVES"/c/Users/*/AppData/Local/Docker/wsl; do [ -d "$f" ] && { echo c; return; }; done
  return 0
}
host_path() {   # a folder of .env (OFFSITE_BACKUP_DIR, ARCHIVE_DIR) as an absolute path, its default if empty
  local v; v=$(env_value "$1" 2>/dev/null || true); [ -n "$v" ] || v=$2
  case "$v" in ./*) v="$PWD/${v#./}" ;; /*) ;; *) v="$PWD/$v" ;; esac
  echo "$v"
}
df_line() {   # df_line <path>: «size free device mount» in bytes (df -P -k: the same on Linux, WSL and macOS)
  df -P -k "$1" 2>/dev/null | awk 'NR == 2 { m = $6; for (i = 7; i <= NF; i++) m = m " " $i; printf "%.0f %.0f %s %s\n", $2 * 1024, $4 * 1024, $1, m }'
}
# one line per drive: name, mount, size, free, what it holds (database, files, offsite, archive; comma-separated)
disk_rows() {
  local offsite archive
  offsite=$(host_path OFFSITE_BACKUP_DIR ./storage/offsite); archive=$(host_path ARCHIVE_DIR ./storage/archive)
  if is_wsl; then
    local ub dk d l holds line od ad
    ub=$(ubuntu_drive); dk=$(docker_drive)
    letter_of() { case "$1" in "$WIN_DRIVES"/[a-z]|"$WIN_DRIVES"/[a-z]/*) echo "${1#"$WIN_DRIVES"/}" | cut -c1 ;; *) echo "$ub" ;; esac; }
    od=$(letter_of "$offsite"); ad=$(letter_of "$archive")
    for d in "$WIN_DRIVES"/[a-z]; do
      [ -d "$d" ] || continue
      l=$(basename "$d"); holds=""
      [ "$l" = "$dk" ] && holds="$holds,database"
      [ "$l" = "$ub" ] && holds="$holds,files"
      [ "$l" = "$od" ] && holds="$holds,offsite"
      [ "$l" = "$ad" ] && holds="$holds,archive"
      line=$(df_line "$d") || continue; [ -n "$line" ] || continue
      set -- $line
      printf '%s\t%s\t%s\t%s\t%s\n' "$(echo "$l" | tr 'a-z' 'A-Z'):" "$d" "$1" "$2" "${holds#,}"
    done
  else
    local root role p
    root=$($DOCKER info -f '{{.DockerRootDir}}' 2>/dev/null || true); [ -n "$root" ] || root=/var/lib/docker
    for role in database files offsite archive; do
      case $role in database) p=$root ;; files) p="$PWD/storage/app" ;; offsite) p=$offsite ;; archive) p=$archive ;; esac
      line=$(df_line "$p") || continue; [ -n "$line" ] || continue
      printf '%s\t%s\n' "$role" "$line"
    done | awk -F'\t' '{ split($2, a, " "); m = substr($2, length(a[1]) + length(a[2]) + length(a[3]) + 4)
        # one filesystem once: a /dev/… device seen under two mounts (Docker'"'"'s folder bind-mounted) is the same disk
        k = (a[3] ~ /^\/dev\//) ? a[3] : m
        if (!(k in size)) { order[++n] = k; size[k] = a[1]; free[k] = a[2]; holds[k] = $1; mnt[k] = m }
        else { holds[k] = holds[k] "," $1; if (length(m) < length(mnt[k])) mnt[k] = m } }
      END { for (i = 1; i <= n; i++) { k = order[i]; printf "%s\t%s\t%s\t%s\t%s\n", mnt[k], mnt[k], size[k], free[k], holds[k] } }'
  fi
}
disk_report() {   # disk_report [--quiet]: measures and writes $DISK_REPORT (a temporary file, then renamed)
  local rows tmp
  rows=$(disk_rows)
  [ -n "$rows" ] || die "no drive could be measured (df gave nothing)."
  mkdir -p "$(dirname "$DISK_REPORT")"
  tmp="$DISK_REPORT.tmp.$$"
  ( umask 022
    printf '%s\n' "$rows" | awk -F'\t' -v at="$(date -u +%Y-%m-%dT%H:%M:%SZ)" -v host="$(is_wsl && echo wsl || echo linux)" '
      function q(s) { gsub(/\\/, "\\\\", s); gsub(/"/, "\\\"", s); return "\"" s "\"" }
      BEGIN { printf "{\"format\":1,\"measured_at\":%s,\"host\":%s,\"drives\":[", q(at), q(host) }
      { h = ""; n = split($5, r, ","); for (i = 1; i <= n; i++) if (r[i] != "") h = h (h == "" ? "" : ",") q(r[i])
        printf "%s{\"name\":%s,\"mount\":%s,\"size\":%.0f,\"free\":%.0f,\"holds\":[%s]}", (NR > 1 ? "," : ""), q($1), q($2), $3, $4, h }
      END { print "]}" }' > "$tmp" ) || { rm -f "$tmp"; die "cannot write $DISK_REPORT."; }
  mv -f "$tmp" "$DISK_REPORT" || { rm -f "$tmp"; die "cannot write $DISK_REPORT."; }
  [ "${1:-}" = "--quiet" ] && return 0
  echo "Written: $DISK_REPORT ($(date '+%Y-%m-%d %H:%M'))"
  printf '%s\n' "$rows" | while IFS="$(printf '\t')" read -r name mount size free holds; do
    printf '  %-4s %9s free of %9s  %s\n' "$name" "$(human "$free")" "$(human "$size")" "${holds:+(}$(printf '%s' "$holds" | sed 's/database/the database/;s/files/attachments and backups/;s/offsite/the backups'"'"' folder/;s/archive/the old years'"'"' archive/;s/,/, /g')${holds:+)}"
  done
}
cron_running() { pgrep -x cron >/dev/null 2>&1 || pgrep -x crond >/dev/null 2>&1; }
# a line is this folder's when it ENDS with the whole marker (review of P21: /srv/protocol must not take
# /srv/protocol-rehearsal's lines)
own_cron() { awk -v m="$DISK_MARK" -v keep="$1" '{ own = length($0) >= length(m) && substr($0, length($0) - length(m) + 1) == m } (keep == "own") == own'; }
cron_lines() { crontab -l 2>/dev/null | own_cron others || true; }

dump_db() {   # dump_db <file.sql.gz>: the whole database, checked
  in_db 'mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction --quick --no-tablespaces --routines --default-character-set=utf8mb4 "$MYSQL_DATABASE" 2>/dev/null' | gzip > "$1"
  gunzip -c "$1" | tail -n 1 | grep -q '^-- Dump completed' || { rm -f "$1"; die "the database copy is incomplete (no «-- Dump completed» at its end)."; }
}

load_db() {   # load_db <.sql|.sql.gz|.zip>: replaces the whole database
  local f=$1
  in_db 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" -e "DROP DATABASE IF EXISTS \`$MYSQL_DATABASE\`; CREATE DATABASE \`$MYSQL_DATABASE\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT ALL ON \`$MYSQL_DATABASE\`.* TO \`$MYSQL_USER\`@\`%\`;" 2>&1 | grep -v "Using a password" || true'
  # CREATE DATABASE / USE lines are left out, so a dump made with --databases still goes into this database
  { case "$f" in *.gz) gunzip -c "$f" ;; *.zip) unzip -p "$f" ;; *) cat "$f" ;; esac; } \
    | sed -E '/^(CREATE DATABASE|USE) /d' \
    | in_db 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" --default-character-set=utf8mb4 "$MYSQL_DATABASE" 2>&1 | grep -v "Using a password"; exit 0' > "${TMPDIR:-/tmp}/ops-load-$STAMP.log"
  if [ -s "${TMPDIR:-/tmp}/ops-load-$STAMP.log" ]; then
    cat "${TMPDIR:-/tmp}/ops-load-$STAMP.log" >&2
    die "the database did not load (above). The application stays closed; fix the file, or restore the backup made before (./ops.sh restore …)."
  fi
  rm -f "${TMPDIR:-/tmp}/ops-load-$STAMP.log"
}

grant_restore_test() {   # R6v: the right to create the test restore's scratch database (<database>_restore_test)
  in_db 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" -e "GRANT ALL ON \`${MYSQL_DATABASE}_restore_test\`.* TO \`$MYSQL_USER\`@\`%\`;" 2>&1 | grep -v "Using a password"; exit 0' \
    | grep . >&2 && die "the database user could not be given the right to create the test restore's database (above)."
  return 0
}

do_backup() {   # do_backup <parent folder> [name]: prints the backup folder on the last line
  local dir; dir="$(abs "$1")/${2:-protocol-backup-$STAMP}"
  mkdir -p "$dir" || die "cannot create the backup folder $dir."
  echo "Database..." >&2
  dump_db "$dir/database.sql.gz" || die "the database copy failed."
  echo "Files (storage/app: attachments, trash, stamp, logo, the daily backups; not the full backups' store)..." >&2
  # R6q: the in-app full backups (arxeio/backups/full-backups; plires before R6z) are a backup already, and hold every
  # file of every year again
  open_for_reading
  local rc=0; tar -czf "$dir/files.tar.gz" --exclude=app/arxeio/backups/full-backups --exclude=app/arxeio/backups/plires --exclude=app/mail-cache -C storage app || rc=$?
  [ "$rc" -le 1 ] || die "the files could not be archived (tar exit $rc). «Permission denied» above: a folder the application made is closed to you; with the containers running (docker compose up -d), ./ops.sh opens it first: run it again."
  [ "$rc" -eq 0 ] || echo "  (a file changed while it was copied: someone was working; the archive is still usable)" >&2
  if [ -f .env ]; then   # readable only by you from the first byte (umask), checked: a backup without it is not a backup
    (umask 077 && cp .env "$dir/env.txt") || die "the .env file could not be copied into the backup ($dir is incomplete)."
    [ -s "$dir/env.txt" ] || die "the copy of .env in the backup is empty ($dir is incomplete)."
  fi
  { echo "Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ backup, $STAMP"
    echo "code version: $(git rev-parse --short HEAD 2>/dev/null || echo unknown)"
    echo "database.sql.gz  the whole database (mysqldump)"
    echo "files.tar.gz     storage/app (put back with: tar -xzf files.tar.gz -C storage)"
    echo "env.txt          the .env file: passwords. Keep this folder private."
    echo "Restore: ./ops.sh restore $dir"; } > "$dir/README.txt" || die "cannot write $dir/README.txt."
  echo "$dir"
}

case "${1:-help}" in
  status)
    say "Containers"; compose ps
    running || die "the application is not running: docker compose up -d"
    say "Version"; echo "code: $(git log -1 --format='%h %cd' --date=short 2>/dev/null || echo unknown)"
    artisan about --only=environment 2>/dev/null | sed -n '1,8p' || true
    # P12: artisan writes a failed command's exception to stdout (Laravel renders it on the console's output, not
    # stderr; exec -T has no TTY), so «2>/dev/null» never hid it: on a new server's empty database (DEPLOYMENT.md §4,
    # before import-old) the full backups' list printed a SQLSTATE page, and migrate:status's «Migration table not
    # found» passed for «none». Each answer is read first: an empty database and a table not created yet are said in
    # one line, any other failure is shown whole.
    say "Database changes not applied yet"
    db_empty=""
    if mstatus=$(artisan migrate:status --no-ansi 2>&1); then
      printf '%s\n' "$mstatus" | grep -i pending || echo "none"
    elif printf '%s\n' "$mstatus" | grep -q "Migration table not found"; then
      db_empty=1
      echo "all of them: the database is still empty (no tables yet)."
      echo "  Expected on a new server before its data is loaded: ./ops.sh import-old (docs/DEPLOYMENT.md §5)."
    else
      printf '%s\n' "$mstatus"
      echo "could not read the database's changes (the error above)"
    fi
    # P17 (owner, the rehearsal 2026-12-14): yours (./ops.sh backup) and those ops.sh made before a change (update,
    # update --back, restore, import-old, export-old; backup-key's copy of .env, in the code folder), newest first
    say "Last backups ($BACKUPS)"
    own=$(newest 3 "$BACKUPS"/protocol-backup-*)
    befores=$(newest 5 "$BACKUPS"/before-* .env.before-backup-key-*)
    n_own=$(newest 100000 "$BACKUPS"/protocol-backup-* | grep -c . || true)
    n_before=$(newest 100000 "$BACKUPS"/before-* | grep -c . || true)
    if [ -z "$own$befores" ]; then
      echo "none there"
    else
      printf '%s\n%s\n' "$own" "$befores" | grep . | sort -r | while IFS="$(printf '\t')" read -r st p; do
        size=$(du -sh "$p" 2>/dev/null | cut -f1 || true)
        printf '  %s %s:%s  %-6s %-30s %s\n' "${st%_*}" "$(printf '%s' "${st#*_}" | cut -c1-2)" "$(printf '%s' "${st#*_}" | cut -c3-4)" \
          "${size:-?}" "$(made_by "$p")" "$(abs "$p")"
      done
    fi
    echo "  In all: $n_own made by ./ops.sh backup, $n_before made before changes (./ops.sh cleanup keeps the newest 3 of these)."
    say "Last full backups in the application (R6q)"
    if [ -n "$db_empty" ]; then
      echo "none: the database is still empty"
    elif flist=$(artisan backups:full --list --no-ansi 2>&1); then
      printf '%s\n' "$flist"
    elif printf '%s\n' "$flist" | grep -q "Base table or view not found.*full_backups"; then
      echo "none: their table is not there yet (database changes not applied, see above)"
    else
      printf '%s\n' "$flist"
      echo "could not list them (the error above)"
    fi
    say "Free space"
    # R6r/P03: on Windows (WSL) the code folder is on Ubuntu's virtual disk (ext4.vhdx), which shows its maximum size,
    # not a drive's real space: say where that file is, and every Windows drive's real free space
    base=$(wsl_disk_folder)
    if [ -n "$base" ]; then
      # printf with the path as an argument: «\e» of E:\WSL must not become an escape character
      printf '%s%s%s\n' "Ubuntu's disk (code, attachments, in-app backups): " "$base" '\ext4.vhdx'
      echo "  (keep the data on another drive: docs/manual/sysops/data-on-another-drive.md)"
    fi
    drives=$(ls -d "$WIN_DRIVES"/[a-z] 2>/dev/null || true)
    if [ -n "$drives" ]; then
      for d in $drives; do
        df -h "$d" 2>/dev/null | tail -1 | awk -v n="$(basename "$d" | tr 'a-z' 'A-Z'):" '{print "  " n "  " $4 " free of " $2}'
      done
    else
      df -h . | tail -1
    fi
    # P21: the report the application reads, and whether cron keeps it up to date
    if [ -f "$DISK_REPORT" ]; then
      echo "Report for the application: measured $(sed -n 's/.*"measured_at":"\([^"]*\)".*/\1/p' "$DISK_REPORT") (UTC)"
    else
      echo "Report for the application: none yet (./ops.sh disk-report --install)"
    fi
    if [ -n "$(crontab -l 2>/dev/null | own_cron own)" ]; then echo "  kept up to date by cron$(cron_running || echo ', but cron is NOT running')"
    else echo "  not kept up to date: ./ops.sh disk-report --install"; fi
    ;;

  disk-report)
    case "${2:-}" in
      "") disk_report ;;
      --quiet) disk_report --quiet ;;
      --install)
        command -v crontab >/dev/null 2>&1 || die "cron is not installed: sudo apt install cron, then this again."
        case "$PWD" in *"'"*|*%*) die "this folder's name has ' or %, which a cron line cannot hold: $PWD" ;; esac
        envs=""
        if is_wsl; then
          ub=$(ubuntu_drive); dk=$(docker_drive)
          [ -n "$ub" ] || die "the drive of Ubuntu's disk could not be found (run it in the Ubuntu window, not through sudo)."
          envs="OPS_WSL=1 OPS_UBUNTU_DRIVE=$ub ${dk:+OPS_DOCKER_DRIVE=$dk }"
        fi
        disk_report
        cmdline="cd '$PWD' && ${envs}./ops.sh disk-report --quiet > storage/logs/disk-report.log 2>&1"
        others=$(cron_lines)   # read whole before crontab - replaces it
        { [ -z "$others" ] || printf '%s\n' "$others"
          echo "*/30 * * * * $cmdline $DISK_MARK"
          echo "@reboot sleep 90 && $cmdline $DISK_MARK"; } | crontab - || die "the cron lines could not be written (crontab)."
        say "Set up"
        echo "This user's cron measures the drives every 30 minutes and 90 seconds after the server starts."
        echo "The application's «Αντίγραφα ασφαλείας» page shows it. To stop it: ./ops.sh disk-report --remove"
        if ! cron_running; then
          echo
          echo "WARNING: cron is not running, so the report will not be kept up to date."
          if is_wsl; then
            echo "  On WSL cron runs with systemd: in /etc/wsl.conf put the lines «[boot]» and «systemd=true»"
            echo "  (sudo nano /etc/wsl.conf), then in Windows PowerShell «wsl --shutdown» and open Ubuntu again."
          fi
          echo "  Start it: sudo systemctl enable --now cron   (or: sudo service cron start)"
        fi
        ;;
      --remove)
        command -v crontab >/dev/null 2>&1 || die "cron is not installed: nothing to remove."
        others=$(cron_lines)
        { [ -z "$others" ] || printf '%s\n' "$others"; } | crontab - || die "the cron lines could not be written (crontab)."
        echo "The free-space report is no longer kept up to date by cron (the last one stays in $DISK_REPORT;"
        echo "the application calls it old after 2 hours)."
        ;;
      *) die "disk-report takes nothing, --install or --remove." ;;
    esac
    ;;

  backup)
    say "Backup of the database, the files and .env"
    dir=$(do_backup "${2:-$BACKUPS}" | tail -n 1)
    du -sh "$dir"/* | sed 's/^/  /'
    echo; echo "Done: $dir"
    echo "Copy this folder to a disk outside the PC (it holds the passwords of .env: keep it private)."
    ;;

  restore)
    src=${2:-}; [ -n "$src" ] && [ -f "$src/database.sql.gz" ] || die "give a backup folder that holds database.sql.gz (./ops.sh restore ~/protocol-backups/protocol-backup-…)."
    src=$(abs "$src")
    gunzip -t "$src/database.sql.gz" || die "$src/database.sql.gz is damaged."
    running || die "the application is not running: docker compose up -d"
    confirm "RESTORE $src: the database$([ -f "$src/files.tar.gz" ] && echo ' and the files') are replaced by the backup's. Everything registered after it is lost (a backup of the present state is made first)."
    artisan down || true
    if [ -n "${OPS_BACKUP_MADE:-}" ] && [ -f "$OPS_BACKUP_MADE/database.sql.gz" ]; then
      # review of P11: update --back backed up the present state before it moved the code back (with the version that
      # ran then); a second backup here would name the older version for the newer data
      say "1/4 Backup of the present state: made already"; echo "  $OPS_BACKUP_MADE"
    else
      say "1/4 Backup of the present state"
      before=$(do_backup "$BACKUPS" "before-restore-$STAMP" | tail -n 1); echo "  $before"
    fi
    say "2/4 The database"
    # Z33 (C27): the in-app backups' records and settings stay as they are now (their folders stay too, step 3), as a
    # restore from the page keeps them: else the full backups made since vanish from the page and are never pruned
    kept="storage/framework/kept-backup-records-$STAMP.json"
    artisan backups:keep-records "$kept" --no-ansi || { kept=""; echo "WARNING: the backups' records could not be kept (above): the backups page shows them as the backup has them." >&2; }
    load_db "$src/database.sql.gz"
    artisan migrate --force
    open_cache
    if [ -n "$kept" ]; then
      artisan backups:keep-records "$kept" --put-back --no-ansi || echo "WARNING: the backups' records were not put back (above): the backups page shows them as the backup has them." >&2
      in_app rm -f "$kept" || true
    fi
    if [ -f "$src/files.tar.gz" ]; then
      say "3/4 The files (the present ones are moved to storage/app-before-restore-$STAMP)"
      mv storage/app "storage/app-before-restore-$STAMP"
      tar -xzf "$src/files.tar.gz" -C storage
      # R6q: the in-app backups stay as they are now (newer than the ones in the archive, and the full backups' store)
      if [ -d "storage/app-before-restore-$STAMP/arxeio/backups" ]; then
        rm -rf storage/app/arxeio/backups; mkdir -p storage/app/arxeio
        mv "storage/app-before-restore-$STAMP/arxeio/backups" storage/app/arxeio/backups
      fi
      in_app chmod -R a+rwX storage/app
    else
      say "3/4 No files.tar.gz: the files stay as they are"
    fi
    # AR01c: a year detached to ΑΡΙΑΔΝΗ stays out of the application (its rows, if the backup had them, deleted again)
    artisan_www archive:detach --heal --no-ansi || echo "archive:detach --heal did not finish (above): check «Διαχείριση → Παλαιά έτη (ΑΡΙΑΔΝΗ)» before opening." >&2
    say "4/4 Open"
    artisan up
    echo "Restored. Check: sign in, «Λίστα», open two attachments. When all is well, delete storage/app-before-restore-$STAMP."
    ;;

  restore-full)
    name=${2:-}
    running || die "the application is not running: docker compose up -d"
    if [ -z "$name" ]; then
      say "Full backups that can be restored (newest first)"
      artisan_www backups:restore --list --no-ansi
      echo; echo "Then: ./ops.sh restore-full <name>"
      exit 0
    fi
    if [ "$name" = "--recover" ]; then
      folder=${3:-}
      [ -n "$folder" ] || die "give the backup's folder, as the failure's message names it: ./ops.sh restore-full --recover <folder>"
      confirm "EMERGENCY RESTORE from $folder: the database and the files become as in that backup, with no safety backup of the present (broken) state. Everyone signs in again."
      artisan_www backups:restore --recover="$folder" --no-ansi || die "the emergency restore did not finish (above)."
      artisan_www archive:detach --heal --no-ansi || true   # AR01c
      echo "Restored. Check: sign in, «Λίστα», open two attachments."
      exit 0
    fi
    confirm "RESTORE the full backup $name: the database and the files become as they were then; what was registered after it leaves the application (a safety backup of now is made first, and put back if anything fails). Everyone signs in again."
    artisan_www backups:restore "$name" --no-ansi || die "the restore did not finish (above). If the application stayed closed, the message says which safety backup to restore."
    artisan_www archive:detach --heal --no-ansi || true   # AR01c: the restore already re-applied the detached years; again, harmless
    echo "Restored. Check: sign in, «Λίστα», open two attachments."
    ;;

  export-full)
    # P05 (owner, 2026-12-05): a full backup as an ordinary folder, for looking things up or handing over
    name=${2:-}; dest=${3:-}
    running || die "the application is not running: docker compose up -d"
    if [ -z "$name" ]; then
      say "Full backups that can be exported (newest first)"
      artisan_www backups:restore --list --no-ansi
      echo; echo "Then: ./ops.sh export-full <name> <folder>"
      exit 0
    fi
    [ -n "$dest" ] || die "give the folder to write into: ./ops.sh export-full $name /mnt/e/exports"
    mkdir -p "$dest" || die "cannot create the folder $dest."
    dest=$(abs "$dest")
    [ ! -e "$dest/$name" ] || die "$dest/$name exists already: choose another folder or delete it."
    # the containers write as www-data: into a staging folder open to them, then the result is handed to you and moved
    # into place (the same disk: instant); as root the export could leave cache files the scheduler cannot write
    stage="$dest/.export-$STAMP"
    mkdir -p "$stage" && chmod a+rwx "$stage" || die "cannot prepare $stage."
    say "Export of $name into $dest (the application does not change)"
    if ! compose run --rm --no-deps -T -e ASSETS_AUTO_BUILD=0 -u www-data -v "$stage:/export" app php artisan backups:export "$name" /export --no-ansi; then
      rm -rf "$stage"
      die "the export did not finish (above); nothing was left in $dest."
    fi
    compose run --rm --no-deps -T -e ASSETS_AUTO_BUILD=0 -u 0 -v "$stage:/export" app chown -R "$(id -u):$(id -g)" "/export/$name" >/dev/null 2>&1 || true
    mv "$stage/$name" "$dest/$name" && rmdir "$stage" || die "the export is in $stage/$name but could not be moved to $dest."
    du -sh "$dest/$name" | sed 's/^/  /'
    echo; echo "Done: $dest/$name   (database.sql.gz, files/, manifest.json, README.txt)"
    case "$dest" in /mnt/[a-z]/*) d=${dest#/mnt/}; printf '%s\n' "From Windows: $(printf '%s' "${d%%/*}" | tr 'a-z' 'A-Z'):\\$(printf '%s' "${d#*/}/$name" | tr '/' '\\')" ;; esac
    echo "It holds the protocols and their attachments: keep it private."
    ;;

  restore-test)
    running || die "the application is not running: docker compose up -d"
    say "The right to create the test database (once)"
    grant_restore_test; echo "  ok"
    say "Test restore (the application does not change)"
    artisan_www backups:restore-test --no-ansi || die "the test restore failed (above)."
    ;;

  backup-key)
    # R6u: the key never goes to the backup disk: .env only, and the operator's paper / password manager
    [ -f .env ] || die "there is no .env in $PWD (run it in the code folder)."
    current=$(env_value BACKUP_KEY)
    if [ -n "$current" ] && [ "${2:-}" != "--new" ]; then
      say "The key of the encrypted full backups is in .env already"
      if running; then artisan backups:key --no-ansi || true; fi
      echo "It is not shown again. To replace it: ./ops.sh backup-key --new"
      exit 0
    fi
    if [ -n "$current" ]; then
      confirm "A NEW key for the encrypted full backups. The current one moves to BACKUP_OLD_KEYS: the backups made with it stay readable. New backups use the new key (each file is stored once more, under the new key)."
    fi
    key=$(head -c 32 /dev/urandom | base64 | tr -d '\n')
    [ ${#key} -eq 44 ] || die "the key could not be made."
    (umask 077 && cp .env ".env.before-backup-key-$STAMP") || die "the .env file could not be copied first."
    set_env BACKUP_KEY "$key"
    if [ -n "$current" ]; then old=$(env_value BACKUP_OLD_KEYS); set_env BACKUP_OLD_KEYS "${old:+$old,}$current"; fi
    # review of R6u: a configuration cached by `config:cache` (installations made with the old docker-install.sh,
    # removed in RD02, ran it) would keep the old key
    if [ -f bootstrap/cache/config.php ]; then
      if running; then artisan config:clear --no-ansi >/dev/null || die "the cached configuration could not be cleared: docker compose exec app php artisan config:clear"
      else rm -f bootstrap/cache/config.php || die "remove bootstrap/cache/config.php, or the application keeps the old key."; fi
    fi
    say "The key of the encrypted full backups (shown this once)"
    printf '\n    %s\n\n' "$key"
    if running; then artisan backups:key --no-ansi || true; else echo "(its fingerprint: on the backups page, once the application runs)"; fi
    echo
    echo "Write it down or print it, or keep it in a password manager (e.g. Bitwarden), with its fingerprint:"
    echo "NOT on the backup disk. Without it nobody can read the encrypted backups, not even to restore them."
    echo "It is in .env (BACKUP_KEY); the .env before this change: .env.before-backup-key-$STAMP (delete it once checked)."
    echo "Then turn it on: «Ρυθμίσεις → Αντίγραφα ασφαλείας → Κρυπτογράφηση των πλήρων αντιγράφων»."
    ;;

  import-old)
    dump=${2:-}; files=${3:-}
    [ -n "$dump" ] && [ -f "$dump" ] || die "give the old database file: ./ops.sh import-old /mnt/c/move/protocol.sql \"/mnt/c/xampp/htdocs/<old folder>/storage/app\""
    [ -n "$files" ] && [ -d "$files/arxeio" ] || die "give the old version's storage/app folder (the one with arxeio inside) as the second argument."
    running || die "the application is not running: docker compose up -d"
    # P13: a folder inside the code folder is used in place, so a link in it (a Windows junction shows as one) would
    # reach the container as a link it cannot follow: refused before anything changes
    case "$(abs "$files")" in
      "$PWD"/*) for d in arxeio trash; do
                  [ ! -L "$files/$d" ] || die "$files/$d is a link (a Windows junction?), which the application cannot follow. Copy the old folder with its files instead: cp -rL \"<old storage/app>/.\" local-data/server-files/"
                done ;;
    esac
    confirm "OLD → NEW: the new version's database and files are REPLACED by the old version's ($(basename "$dump"), $files). A backup of the new version's present state is made first."
    artisan down || true
    say "1/7 Backup of the new version's present state"
    before=$(do_backup "$BACKUPS" "before-import-old-$STAMP" | tail -n 1); echo "  $before"
    # the app container sees only the code folder: the old files are copied (only read) into local-data/server-files
    files=$(abs "$files")
    case "$files" in
      "$PWD"/*) rel=${files#"$PWD"/} ;;
      *) say "2/7 Copy of the old files into local-data/server-files (the old folder is only read)"
         rm -rf local-data/server-files; mkdir -p local-data/server-files
         # P13: -L copies what a link points to: the old arxeio (or storage) may be a Windows junction to another
         # drive, which WSL shows as a link; copied as a link, the container would find no arxeio folder
         if ! cp -rL "$files/." local-data/server-files/ 2> "local-data/copy-errors-$STAMP.txt"; then
           cat "local-data/copy-errors-$STAMP.txt" >&2
           die "some files could not be copied (above; «File name too long»: rename it on the old server). Nothing was loaded."
         fi
         rm -f "local-data/copy-errors-$STAMP.txt"; rel=local-data/server-files ;;
    esac
    say "3/7 The old database"
    load_db "$dump"
    grant_restore_test   # R6v: the monthly test restore's scratch database
    say "4/7 The tables to the new version (nothing is deleted)"
    artisan migrate:adopt-legacy
    artisan migrate --force
    open_cache
    # AR01c: a year already detached to ΑΡΙΑΔΝΗ on this server stays out (the old database still has its rows): before
    # the files are copied, so none of its files comes back
    artisan_www archive:detach --heal --no-ansi || die "archive:detach --heal did not finish (above). The database is loaded; the application stays closed."
    say "5/7 The files into place, by the database"
    # R6q: the in-app backups (arxeio/backups: the daily archives, the full backups' store) are kept, not replaced
    in_app sh -c 'k=storage/app/.backups-kept; rm -rf "$k"; [ ! -d storage/app/arxeio/backups ] || mv storage/app/arxeio/backups "$k"; rm -rf storage/app/arxeio storage/app/trash; mkdir -p storage/app/arxeio; [ ! -d "$k" ] || mv "$k" storage/app/arxeio/backups'
    artisan attachments:import "$rel" --apply --no-ansi || die "not all files were copied (above). The database is loaded; the application stays closed."
    artisan attachments:fill-metadata --no-ansi
    artisan folders:glossary --apply --brief --no-ansi
    say "6/7 The stamp"
    if [ -f local-data/stamp/template.json ]; then artisan stamp:import local-data/stamp --no-ansi || echo "STAMP NOT LOADED (above): the rest is loaded." >&2
    else echo "No local-data/stamp/template.json: the stamp stays as it is."; fi
    artisan stamp:old --no-ansi || true
    echo "(«PDFs whose old stamp is taken out» must be 0; if not: docker compose exec app php artisan stamp:old --none-stamped)"
    # Z33 (C30): after the stamp too (stamp:import runs as root: its emblem and folder were root's, and the stamp
    # designer, www-data, could neither replace nor remove the emblem, nor even see it)
    in_app chmod -R a+rwX storage/app
    restore_placeholders   # P14: step 5/7 emptied arxeio and trash, with the code's placeholders in them
    say "7/7 Open"
    artisan up
    echo "Done. Check in the browser (manual: Move from the old version, step 6). The new version's state before: $before"
    ;;

  export-old)
    parent=$(abs "${2:-local-data}")
    out="$parent/for-old-version-$STAMP"
    running || die "the application is not running: docker compose up -d"
    confirm "NEW → OLD: the new version is CLOSED now (nobody can register; the pages say the application is not available), backed up, and its data written for the old version into $out."
    artisan down
    say "1/4 Backup of the new version"
    before=$(do_backup "$BACKUPS" "before-export-old-$STAMP" | tail -n 1); echo "  $before"
    say "2/4 The database for the old version"
    mkdir -p local-data
    sqlrel="local-data/protocol-for-old-version-$STAMP.sql"
    artisan legacy:export "$sqlrel" --no-ansi
    mkdir -p "$out/storage-app"
    mv "$sqlrel" "$out/protocol-for-old-version.sql"
    tail -n 1 "$out/protocol-for-old-version.sql" | grep -q '^-- Export completed' || die "the SQL file is incomplete."
    say "3/4 The files (storage/app/arxeio and trash)"
    open_for_reading   # P16: folders the application made since the backup above
    for d in arxeio trash; do
      [ ! -d "storage/app/$d" ] || cp -r "storage/app/$d" "$out/storage-app/" || die "storage/app/$d could not be copied (above) into $out. The new version stays CLOSED; to open it again: docker compose exec app php artisan up"
    done
    # names Windows cannot hold (the new version never makes them; a file copied in by hand might)
    bad=$(find "$out/storage-app" \( -name '*[:*?"<>|\\]*' -o -name '*.' -o -name '* ' \) 2>/dev/null | wc -l | tr -d ' ')
    [ "$bad" = 0 ] || echo "WARNING: $bad file name(s) Windows cannot hold; list: find \"$out/storage-app\" -name '*[:*?\"<>|\\\\]*'" >&2
    say "4/4 The steps on Windows"
    cat > "$out/README-for-old-version.txt" <<EOF
The way back to the old version (XAMPP), $STAMP. Manual: docs/manual/sysops/back-to-the-old-version.md

1. XAMPP Control Panel: Start MySQL (not Apache yet).
2. Keep the old version's data as it is now: phpMyAdmin (http://localhost/phpmyadmin) → the database → Export → Quick → SQL.
3. Load this file into the old database, in a Command Prompt (cmd):
     C:\\xampp\\mysql\\bin\\mysql.exe -u root -p --default-character-set=utf8mb4 <old database name> < protocol-for-old-version.sql
   (no password set for root in XAMPP: leave out -p)
4. The files: in C:\\xampp\\htdocs\\<old folder>\\storage\\app rename arxeio to arxeio-before-return and trash to
   trash-before-return; copy this folder's storage-app\\arxeio and storage-app\\trash there.
   If it prints an ERROR, some tables are already replaced: load the copy of step 2 back the same way and check it
   loads without an error BEFORE starting Apache.
5. Docker gives port 80 back (Ubuntu window): docker compose stop
6. XAMPP Control Panel: Start Apache. Sign in, open the list and two attachments.
The new version stays closed until: docker compose exec app php artisan up
EOF
    du -sh "$out"/* | sed 's/^/  /'
    echo; echo "Ready: $out"
    echo "From Windows: \\\\wsl\$\\Ubuntu$(echo "$out" | tr '/' '\\')"
    echo "Next: the steps in $out/README-for-old-version.txt. The new version stays CLOSED; to open it again instead:"
    echo "  docker compose exec app php artisan up"
    ;;

  update)
    # P09 (owner, 2026-12-09): the update of docs/manual/sysops/updates.md in one command. This part checks, backs up,
    # closes and pulls; the steps after the pull run in the NEW ops.sh (_update-steps), so a version that needs one more
    # step brings it with itself
    again=""; back=""; newer=""
    case "${2:-}" in
      --again) again=1 ;;
      --back) back=1 ;;
      "") ;;
      *) die "unknown option «$2»: ./ops.sh update [--again | --back [backup folder]]" ;;
    esac
    [ -f .env ] || die "there is no .env in $PWD (run it in the code folder)."
    running || die "the application is not running: docker compose up -d"
    git rev-parse --git-dir >/dev/null 2>&1 || die "$PWD is not the code's git folder."
    branch=$(git symbolic-ref --quiet --short HEAD) \
      || die "the code is on an older version chosen by hand (git checkout <commit>), not on a branch. To come back to the newest: git checkout master, then ./ops.sh update"
    upstream=$(git rev-parse --abbrev-ref --symbolic-full-name '@{u}' 2>/dev/null) \
      || die "the branch $branch does not follow GitHub's (no upstream): git branch --set-upstream-to=origin/master"
    restore_placeholders
    changed=$(git status --porcelain --untracked-files=no)
    if [ -n "$changed" ]; then
      printf '%s\n' "$changed" | sed 's/^/  /' >&2
      die "files of the code were changed on the server (above), and an update would overwrite or refuse them. Settings belong in .env. To take the official file back: git checkout -- <file> (docs/manual/sysops/updates.md, «If the update stops before it starts»)."
    fi
    if [ -n "$back" ]; then
      # P11 (review of P09): back to the version before an update, with that update's backup. The branch itself is moved
      # back (not a detached checkout), so a later `./ops.sh update` finds the new version new again and does every step
      bk=${3:-}
      if [ -z "$bk" ]; then
        bk=$(for d in "$BACKUPS"/before-update-*; do [ -f "$d/README.txt" ] && [ -n "$(stamp_of "$d")" ] && printf '%s\t%s\n' "$(stamp_of "$d")" "$d"; done \
          | sort -r | sed -n 1p | cut -f2- || true)
        [ -n "$bk" ] || die "no backup made before an update in $BACKUPS: give its folder: ./ops.sh update --back <folder>"
      fi
      bk=$(abs "$bk")
      [ -f "$bk/database.sql.gz" ] && [ -f "$bk/README.txt" ] || die "$bk is not a backup made by ./ops.sh (database.sql.gz, README.txt)."
      # review of P11: checked before anything changes (restore checks it too, but only after the code went back)
      gunzip -t "$bk/database.sql.gz" 2>/dev/null || die "$bk/database.sql.gz is damaged: nothing was changed. Choose another backup: ./ops.sh update --back <folder>"
      [ ! -f "$bk/files.tar.gz" ] || gzip -t "$bk/files.tar.gz" 2>/dev/null \
        || die "$bk/files.tar.gz is damaged: nothing was changed. Choose another backup: ./ops.sh update --back <folder>"
      version=$(sed -n 's/^code version: //p' "$bk/README.txt" | sed -n 1p)
      target=$(git rev-parse --verify --quiet "${version:-none}^{commit}") \
        || die "the backup does not name a version this code folder has («code version: ${version:-?}» in $bk/README.txt)."
      cur=$(git rev-parse HEAD)
      build=""; [ -z "$(git diff --name-only "$cur" "$target" -- Dockerfile docker/ 2>/dev/null)" ] || build=" --build"
      # review of P11: once the code is moved back, ./ops.sh is that version's, which may not know «update --back» (an
      # older one would take it for a forward update): a failure prints the rest as commands that need no new ops.sh
      back_failed() {
        printf '\nSTOPPED: %s\n' "$1" >&2
        cat >&2 <<EOF

The application stays CLOSED. The data of before the way back is saved in $now
(with the version that ran then). The code goes back to $version, whose ./ops.sh may be older than this way back.
After fixing the cause, finish the way back with these commands, in the code folder:
  git reset --hard $target
  docker compose up -d$build
  docker compose exec -u "\$(id -u):\$(id -g)" -e COMPOSER_HOME=/tmp/composer app composer install --no-dev --optimize-autoloader --no-interaction
  docker compose restart app scheduler
  OPS_BACKUP_MADE=$now ./ops.sh restore $bk
Manual: docs/manual/sysops/updates.md («If an update goes wrong»).
EOF
        exit 1
      }
      confirm "BACK to the version before the update ($(git log -1 --format='%h %cd %s' --date=short "$target")), with the database and the files of $bk: what was registered after that backup leaves the application (a backup of now is made first). The application closes for a few minutes."
      artisan down || true
      # review of P11: the backup of now is made before the code moves, so its README names the version that runs now
      # (a backup made by restore after the move would name the older version for the newer data)
      say "1/5 A backup of now (database, files, .env), with the version running now ($(git rev-parse --short HEAD))"
      now=$(do_backup "$BACKUPS" "before-back-$STAMP" | tail -n 1) || {
        artisan up || true
        die "the backup of now failed (above): nothing was changed, the application is open again."
      }
      echo "  $now"
      if [ "$target" = "$cur" ]; then
        say "2/5 The code is at that version already"
      else
        say "2/5 The code of that version"
        git reset --hard --quiet "$target" || back_failed "the code could not be moved back (above)."
      fi
      if [ -n "$build" ]; then
        say "3/5 The containers, the app image rebuilt as that version had it (this can take some minutes)"
        compose_up -d --build || back_failed "the image could not be built (above)."
      else
        say "3/5 The containers"
        compose_up -d || back_failed "the containers did not start (above)."
      fi
      say "4/5 The PHP libraries of that version, and a restart"
      compose exec -T -u "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer app composer install --no-dev --optimize-autoloader --no-interaction \
        || back_failed "the PHP libraries could not be installed (above)."
      compose restart app scheduler || back_failed "the containers did not restart (above)."
      say "5/5 The data of that backup (./ops.sh restore $bk)"
      echo "Later, to try the newest version again: ./ops.sh update"
      # the restore of the version just put back (its ops.sh, read from the start): loads, opens. OPS_BACKUP_MADE tells it
      # the backup of now is made; an ops.sh older than that makes one more (before-restore-*, naming the older version)
      OPS_BACKUP_MADE="$now" exec "${BASH:-bash}" ./ops.sh restore "$bk" --yes
    fi
    say "Looking for a new version ($upstream)"
    git fetch --quiet || die "the new version could not be downloaded (internet? GitHub?). Nothing was changed."
    old=$(git rev-parse HEAD)
    if git merge-base --is-ancestor "$upstream" HEAD; then
      if [ -z "$again" ]; then
        echo "Already the newest version: $(git log -1 --format='%h %cd %s' --date=short)."
        echo "Nothing was changed. (To run the update's steps again, e.g. after a failed update: ./ops.sh update --again)"
        exit 0
      fi
      plan="The code is the newest already; the update's steps run again (--again)."
    else
      git merge-base --is-ancestor HEAD "$upstream" \
        || die "the code on the server has its own commits that GitHub's version lacks: ask the developer. Nothing was changed."
      if [ -n "$again" ]; then
        echo "Newer on GitHub ($(git rev-list --count "HEAD..$upstream")), NOT taken by --again, newest first:"
      else
        echo "New changes ($(git rev-list --count "HEAD..$upstream")), newest first:"
      fi
      # review of P09: limited by git, not by `head`: a closed pipe ended git with SIGPIPE and, under pipefail, the update
      git log --max-count=20 --format='  %h %cd %s' --date=short "HEAD..$upstream"
      # P24 (owner, 2026-12-16): --again never takes new code (it repeats the steps on the code there is); its question
      # said «UPDATE to the newest version» when GitHub had a newer one
      if [ -n "$again" ]; then
        newer=1
        plan="The update's steps run again on the code the server has ($(git log -1 --format='%h %cd' --date=short HEAD); --again). The newer version above is NOT taken: afterwards ./ops.sh update takes it."
      else
        plan="UPDATE to the newest version ($(git log -1 --format='%h %cd' --date=short "$upstream"))."
      fi
    fi
    confirm "$plan The application CLOSES for a few minutes (the pages say it is under maintenance; nobody can register); first a backup of the database, the files and .env. Do it outside office hours."
    artisan down || true
    say "1/2 Backup of the present state"
    before=$(do_backup "$BACKUPS" "before-update-$STAMP" | tail -n 1) \
      || { artisan up || true; die "the backup failed (above), so nothing was updated; the application is open again."; }
    echo "  $before"
    if [ -n "$again" ]; then say "2/2 The code stays as it is (--again)"; else say "2/2 The new code"; fi
    if [ -z "$again" ] && ! git merge --ff-only --quiet "$upstream"; then
      artisan up || true
      die "the new code could not be taken (above); the application is open again on the version it had."
    fi
    git log -1 --format='  now: %h %cd %s' --date=short
    [ -z "${newer:-}" ] || echo "  (a newer version is on GitHub: once this is done, ./ops.sh update takes it)"
    # the steps from the new ops.sh, read from the start: this one may have been replaced under it
    exec "${BASH:-bash}" ./ops.sh _update-steps "$old" "$before" ${again:+--again}
    ;;

  _update-steps)
    # P09: the update's steps after the pull, run by `./ops.sh update` (from the new code); <old commit> <backup folder>
    old=${2:-}; before=${3:-}; again=""; [ "${4:-}" = "--again" ] && again=1
    [ -n "$old" ] && [ -n "$before" ] || die "this is a part of ./ops.sh update; run that instead."
    update_failed() {
      printf '\nSTOPPED: %s\n' "$1" >&2
      cat >&2 <<EOF

The application stays CLOSED (the pages say it is under maintenance). Either:
  - fix the cause (the message above) and run the steps again:  ./ops.sh update --again
  - or go back to the version before the update, with its data (code, libraries, database, files):
      ./ops.sh update --back $before
    Later, to try the newest version again: ./ops.sh update
Manual: docs/manual/sysops/updates.md («If an update goes wrong»).
EOF
      exit 1
    }
    # the image again when the new version changed what it is built from (its PHP, the start scripts), or with --again
    if [ -n "$again" ] || [ -n "$(git diff --name-only "$old" HEAD -- Dockerfile docker/ 2>/dev/null)" ]; then
      say "1/5 The containers, the app image rebuilt (Dockerfile or docker/ changed: this can take some minutes)"
      compose_up -d --build || update_failed "the image could not be built or the containers did not start (above)."
      rebuilt=1
    else
      say "1/5 The containers (one the new version added starts too)"
      compose_up -d || update_failed "the containers did not start (above)."
    fi
    say "2/5 The PHP libraries of the new version"
    compose exec -T -u "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer app composer install --no-dev --optimize-autoloader --no-interaction \
      || update_failed "the PHP libraries could not be installed (above)."
    say "3/5 The database's tables for the new version (nothing is deleted)"
    artisan migrate --force || update_failed "the database could not be changed for the new version (above)."
    open_cache
    say "4/5 Restart: PHP reads the new code (the pages' styles are rebuilt if they changed: a minute or two more)"
    compose restart app scheduler || update_failed "the containers did not restart (above)."
    say "5/5 Open"
    artisan up || update_failed "the application could not be opened (above)."
    pending=$(artisan migrate:status 2>/dev/null | grep -i pending || true)
    [ -z "$pending" ] || echo "WARNING: database changes still not applied (docker compose exec app php artisan migrate:status)." >&2
    echo
    echo "Updated: $(git log -1 --format='%h %cd %s' --date=short)"
    echo "Check: sign in, «Λίστα», open one protocol. The first page may take a minute while the styles are built."
    # P10: the image the rebuild replaced is left with no name (a «dangling» image): removed, it is never used again
    if [ -n "${rebuilt:-}" ]; then $DOCKER image prune -f >/dev/null 2>&1 || true; fi
    echo "The backup made before: $before"
    n=$(ls -1d "$(dirname "$before")"/before-* 2>/dev/null | wc -l | tr -d ' ')
    [ "$n" -le 3 ] || echo "There are $n backups made before changes in $(dirname "$before"): ./ops.sh cleanup keeps the newest 3."
    exit 0
    ;;

  cleanup)
    # P10 (owner, 2026-12-09): what ops.sh and the updates leave behind and nothing else deletes. The application's own
    # data, its in-app backups (thinned by the scheduler) and your own `backup` folders are never touched
    keep=3
    if [ "${2:-}" = "--keep" ]; then keep=${3:-}; elif [ -n "${2:-}" ]; then die "unknown option «$2»: ./ops.sh cleanup [--keep <n>]"; fi
    case "$keep" in ''|*[!0-9]*) die "--keep needs a number: ./ops.sh cleanup --keep 5" ;; esac
    week=$(days_ago 7); month=$(days_ago 30)
    list=$(mktemp); sized=$(mktemp); trap 'rm -f "$list" "$sized"' EXIT
    # 1. the backups made before a change (update, restore, import-old, export-old), newest first by the date in the name
    if [ -d "$BACKUPS" ]; then
      for d in "$BACKUPS"/before-*; do [ -d "$d" ] && [ -n "$(stamp_of "$d")" ] && printf '%s\t%s\n' "$(stamp_of "$d")" "$d"; done \
        | sort -r | tail -n +$((keep + 1)) | cut -f2- >> "$list" || true
    fi
    # 2. the files as they were before a restore, and 3. the copies of .env before a new key: older than a week
    for p in storage/app-before-restore-* .env.before-backup-key-*; do
      [ -e "$p" ] || continue
      st=$(stamp_of "$p"); [ -n "$st" ] && [[ "$st" < "$week" ]] && abs "$p" >> "$list"
    done
    # 4. the old server's files copied in by import-old (the application has its own copy): after a month
    [ -d local-data/server-files ] && [ -n "$(find local-data -maxdepth 1 -name server-files -mtime +30 2>/dev/null)" ] \
      && abs local-data/server-files >> "$list"
    say "To delete (your own ./ops.sh backup folders and the application's data are never touched)"
    tab=$(printf '\t')
    if [ -s "$list" ]; then
      # review of P10: a folder with a part you cannot read makes du fail (with what it could count): sizes are only
      # shown, never a reason to stop before the deleting, which has its own way in through the container.
      # P17: measured once here (KiB), kept for the «freed» total; «at least» only where du really failed
      partial=""; total=0
      while IFS= read -r p; do
        # «-» or «1» (a tab is whitespace to read: an empty field between two would vanish)
        if kb=$(du -sk "$p" 2>/dev/null); then low=-; else low=1; partial=1; fi
        kb=$(printf '%s' "$kb" | cut -f1); case "$kb" in ''|*[!0-9]*) kb=0; low=1; partial=1 ;; esac
        total=$((total + kb))
        printf '%s\t%s\t%s\n' "$kb" "$low" "$p" >> "$sized"
        printf '  %s%s\t%s\n' "$([ "$low" = 1 ] && echo 'at least ')" "$(human $((kb * 1024)))" "$p"
      done < "$list"
      echo "  total: ${partial:+at least }$(human $((total * 1024)))${partial:+ (a folder could not be read whole)}"
    else
      echo "  nothing: at most $keep backups made before changes, nothing older than a week from a restore or a new key."
    fi
    # P17 (owner, the rehearsal 2026-12-14): what Docker will really delete, not `system df`'s RECLAIMABLE (every unused
    # image and all the build cache, while only the nameless images and the cache older than 30 days go)
    echo "  Docker:"
    dangling=$($DOCKER image ls --filter dangling=true --format '{{.Size}}' 2>/dev/null || true)
    n_img=$(printf '%s\n' "$dangling" | grep -c . || true); img_b=0
    for z in $dangling; do b=$(to_bytes "$z"); img_b=$((img_b + ${b:-0})); done
    echo "    images with no name (left by an update that rebuilt the image): $n_img, $(human "$img_b")"
    old_cache=$($DOCKER buildx du --filter until=720h 2>/dev/null | sed -n 's/^Reclaimable:[[:space:]]*//p' | tail -n 1 || true)
    all_cache=$($DOCKER buildx du 2>/dev/null | sed -n 's/^Reclaimable:[[:space:]]*//p' | tail -n 1 || true)
    if [ -n "$old_cache" ]; then
      echo "    build cache older than 30 days: $old_cache (of all the build cache, $all_cache; the newer part stays: it makes the next rebuild faster)"
    else
      echo "    build cache older than 30 days (its size could not be read; the newer cache stays: it makes the next rebuild faster)"
    fi
    confirm "CLEAN UP: the folders and files above are DELETED (keep the newest $keep backups made before changes; ./ops.sh cleanup --keep <n> keeps more), and Docker's nameless images and build cache older than 30 days."
    say "Deleting"
    freed=0; freed_low=""
    while IFS="$tab" read -r kb low p; do
      [ -n "$p" ] || continue
      rm -rf "$p" 2>/dev/null || true
      if [ -e "$p" ]; then   # a folder the containers wrote (owned by www-data or root): deleted from inside
        case "$p" in "$PWD"/*) running && in_app rm -rf "/var/www/html/${p#"$PWD"/}" || true ;; esac
      fi
      if [ -e "$p" ]; then echo "  NOT deleted (no right to): $p" >&2
      else echo "  deleted: $p"; freed=$((freed + kb * 1024)); [ "$low" != 1 ] || freed_low=1; fi
    done < "$sized"
    docker_b=0; docker_unknown=""
    # «Total reclaimed space: 1.2GB» (images) and «Total: 836.5MB» (build cache): the last word of the last line
    for what in images cache; do
      if [ "$what" = images ]; then out=$($DOCKER image prune -f 2>/dev/null) || docker_unknown=1
      else out=$($DOCKER builder prune -f --filter until=720h 2>/dev/null) || docker_unknown=1; fi
      [ -n "$out" ] || continue   # nothing to delete: nothing said
      z=$(printf '%s\n' "$out" | tail -n 1 | awk '{ print $NF }'); b=$(to_bytes "$z")
      if [ -n "$b" ]; then docker_b=$((docker_b + b)); else docker_unknown=1; fi
    done
    echo "  Docker: $(human "$docker_b")${docker_unknown:+ (or more: Docker did not say all it freed)}"
    echo
    echo "On Windows the space returns to the drive only after the virtual disks are compacted (rarely needed):"
    echo "docs/manual/sysops/data-on-another-drive.md, «Free space, and getting it back»."
    echo "Done. Freed in all: ${freed_low:+at least }$(human $((freed + docker_b))) (folders and files $(human "$freed"), Docker $(human "$docker_b"))."
    ;;

  help|-h|--help)
    usage
    ;;

  *)
    # P04: a mistyped command is an error, not the help with «success»
    usage >&2
    die "unknown command «$1» (the list is above)."
    ;;
esac
