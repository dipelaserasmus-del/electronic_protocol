#!/usr/bin/env bash
# Local development / preview helper (developers' computers only; the server uses ops.sh).
#
#   ./dev.sh up            build + start the stack, install deps, migrate + seed on first run
#   ./dev.sh cloud-up      same as up, inside a Claude Code cloud sandbox (see docker/dev/cloud-setup.sh)
#   ./dev.sh down          stop the stack (the demo database is kept)
#   ./dev.sh reset         wipe the dev database and re-seed it (the demo data)
#   ./dev.sh mail          (re)generate test emails and reload the mock IMAP mailbox
#   ./dev.sh assets        build the frontend of the new pages if its sources changed (Vite, in the app container)
#   ./dev.sh test [args]   run the PHPUnit test suite inside the app container (MySQL "testing" DB, wiped first);
#                          args go to phpunit
#   ./dev.sh e2e [args]    browser tests (Playwright) against the running stack; args go to «playwright test»;
#                          EVIDENCE=<ID> saves screenshots to docs/reports/img/<ID>/;
#                          MANUAL=1 retakes the manual's screenshots (docs/manual/img)
#   ./dev.sh artisan ...   run an artisan command in the app container
#   ./dev.sh shell         open a shell in the app container
#   ./dev.sh logs          follow the containers' logs
#   ./dev.sh doctor        check the set-up (versions and status only, no data) — safe to send
#   ./dev.sh help          this text (also -h, --help)
#
#   ./dev.sh real ...      local copy of production data on :8081 — see docs/LOCAL-REAL-DATA.md
#     real up              start it (creates .env.real and local-data/ folders the first time)
#     real load [dump]     newest dump in local-data/db (or the one given) + files from local-data/server-files
#                          + the folder glossary; replaces the copy's database
#     real down            stop it              real wipe    delete its database volume (local-data/ untouched)
#     real logs            follow its logs      real artisan ...   an artisan command in its app container
#     real check-names [--list]   attachment names too long for Linux, paths too long and names differing only in capitals for Windows (counts only)
#
# Examples:
#   ./dev.sh up && ./dev.sh doctor                      start, then check that everything answers
#   ./dev.sh test --filter=FullRestoreTest              one test class
#   ./dev.sh test tests/Feature/BackupTest.php          one test file
#   ./dev.sh e2e backup.spec.js -g "restore"            one browser test
#   EVIDENCE=R6s ./dev.sh e2e backup.spec.js -g "R6s"   the same, saving its screenshots as a task's evidence
#   MANUAL=1 ./dev.sh e2e manual-screens.spec.js -g "user: the list"   retake one picture of the manual
#   ./dev.sh artisan migrate --force                    the database to the code's version (after git pull)
#   ./dev.sh artisan backups:full --list                the full backups of the demo
#   ./dev.sh real load local-data/db/protocol-2026-12-01.sql.gz   load a given dump into the real copy
#   ./dev.sh real artisan migrate --force               the same for the real copy
#
# App: http://localhost:8080 (demo users admin / anathetis / writer / reader, password: password)
# Outgoing mail (Mailpit): http://localhost:8025
# Uses .env.development (created from .env.development.example); your normal .env is not touched.
set -euo pipefail
cd "$(dirname "$0")"

# the header comment above, whatever its length
usage() { awk 'NR > 1 { if (!/^#/) exit; print }' "$0" | sed 's/^# \{0,1\}//'; }

ENV_FILE=.env.development
[ -f "$ENV_FILE" ] || cp .env.development.example "$ENV_FILE"

# own project name => own containers, network and database volume (never the normal installation's)
# Folders the web server writes to are made writable for everyone (a+rwX) instead of being handed to
# the container's www-data user: files then stay manageable by you on the host (VS Code, git, rm).
compose() { docker compose -p electronic-protocol-dev --env-file "$ENV_FILE" -f docker-compose.yml -f docker-compose.dev.yml "$@"; }
# P22: as ops.sh's compose_up: the image build asks Docker's stored logins first (Docker Desktop: Windows' Credential
# Manager or the macOS keychain), which a terminal opened over SSH cannot reach; after that failure, say so
compose_up_build() {
  local out rc
  out=$(mktemp)
  if compose up -d --build 2>&1 | tee "$out"; then rc=0; else rc=${PIPESTATUS[0]}; [ "$rc" != 0 ] || rc=1; fi
  if [ "$rc" != 0 ] && grep -qi -e 'error getting credentials' -e 'logon session does not exist' "$out"; then
    printf '\n%s\n' "WHY: Docker could not read the logins it keeps («error getting credentials»): with Docker Desktop they are in \
Windows' Credential Manager or the macOS keychain, which a terminal opened over SSH cannot reach. Run ./dev.sh up in a \
terminal on that computer itself (docs/manual/sysops/updates.md, «If a step fails»)." >&2
  fi
  rm -f "$out"
  return "$rc"
}
in_app() { compose exec -T app "$@"; }

# frontend of the rebuilt pages (N03): npm + Vite run inside the app container, as your user (no Node on the host)
build_assets() {   # $1 = compose function of the stack
  "$1" exec -T -u "$(id -u):$(id -g)" -e HOME=/tmp -e npm_config_update_notifier=false app \
    sh /var/www/html/docker/app/build-assets.sh   # skips the build when nothing changed
}

# R6u: a key of the dev stack's own (git-ignored .env.development), so encrypted full backups can be tried and tested
dev_backup_key() {
  grep -q '^BACKUP_KEY=.' "$ENV_FILE" || printf 'BACKUP_KEY=%s\n' "$(head -c 32 /dev/urandom | base64 | tr -d '\n')" >> "$ENV_FILE"
}
grant_restore_test() {   # $1 = compose function. R6v: the test restore's scratch database (<database>_restore_test); also
  # for a database made before R6v (docker/mysql/init runs only on a new volume). Best effort: the page says if it is missing
  "$1" exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" -e "GRANT ALL ON \`${MYSQL_DATABASE}_restore_test\`.* TO \`$MYSQL_USER\`@\`%\`; GRANT ALL ON \`testing_restore_test\`.* TO \`$MYSQL_USER\`@\`%\`;"' >/dev/null 2>&1 || true
}
load_mail() {
  # "$@": --no-private for the browser tests (their screenshots are committed: never the owner's e-mails, R5i)
  in_app php docker/dev/make-emails.php tests/fixtures/emails/synthetic docker/dev/mail-preload "$@"
  compose up -d --force-recreate imap >/dev/null
  # wait until the mock mailbox answers (GreenMail is a JVM and loads the files on start)
  local n=""
  for _ in $(seq 1 60); do
    n=$(compose exec -T app curl -s --max-time 3 --user 'protocol@school.test:secret' 'imap://imap:3143/INBOX' -X 'EXAMINE INBOX' 2>/dev/null | grep -o '[0-9]* EXISTS' || true)
    [ -n "$n" ] && break; sleep 2
  done
  [ -n "$n" ] || { echo "Mock mailbox did not start:" >&2; compose logs --tail 40 imap >&2; return 1; }
  echo "Mock mailbox: protocol@school.test / secret (IMAP imap:3143) - $n"
}

# ---- local copy of production data (owner's computer only; see docs/LOCAL-REAL-DATA.md) ----
REAL_ENV=.env.real
compose_real() { docker compose -p electronic-protocol-real --env-file "$REAL_ENV" -f docker-compose.yml -f docker-compose.real.yml "$@"; }
in_real() { compose_real exec -T app "$@"; }

# Z44: APP_BIND in .env.real says who can open the copy's web page: 127.0.0.1 (default) this computer only, 0.0.0.0
# every computer on the network (or one of this computer's IPv4 addresses: that network only). The database and the
# caught e-mails stay on this computer. Opened to the network, the app must answer to the names the others type
# (Z35 TrustedHosts): this computer's name, name.local and its IPv4 addresses are added to APP_EXTRA_HOSTS for the
# containers, each `up`, so a new address from DHCP needs no edit.
real_env_value() { { grep "^$1=" "$REAL_ENV" 2>/dev/null || true; } | tail -1 | cut -d= -f2- | tr -d "\"' \r"; }
real_bind() { b=$(real_env_value APP_BIND); echo "${b:-127.0.0.1}"; }
real_on_network() { case "$(real_bind)" in 127.*|localhost) return 1 ;; *) return 0 ;; esac; }
real_ipv4s() {   # this computer's IPv4 addresses, the one with the default route first; not 127.x
  { if [ "$(real_bind)" != 0.0.0.0 ]; then real_bind
    else
      { ip -4 route get 1.1.1.1 2>/dev/null || true; } | sed -n 's/.* src \([0-9.]*\).*/\1/p'
      { hostname -I 2>/dev/null || ifconfig 2>/dev/null | awk '/inet /{print $2}' || true; } | tr ' ' '\n' | { grep -E '^[0-9]+(\.[0-9]+){3}$' || true; }
    fi; } | { grep -v '^127\.' || true; } | awk 'NF && !seen[$0]++'
}
real_names() {   # this computer's names as others may type them: name, name.local, the full name
  full=$({ hostname 2>/dev/null || true; } | tr 'A-Z' 'a-z'); short=${full%%.*}
  [ -n "$short" ] || return 0
  printf '%s\n%s.local\n%s\n' "$short" "$short" "$full" | awk 'NF && !seen[$0]++'
}
real_extra_hosts() {   # .env.real's APP_EXTRA_HOSTS, plus this computer's names and addresses when on the network
  { real_env_value APP_EXTRA_HOSTS | tr ',' '\n'
    if real_on_network; then real_names; real_ipv4s; fi; } | awk 'NF && !seen[$0]++' | paste -sd, -
}

real_cmd() {
  [ -f "$REAL_ENV" ] || cp .env.real.example "$REAL_ENV"
  mkdir -p local-data/db local-data/storage/app local-data/mail-preload local-data/archive   # AR01a: the real years' packages
  # L03: login of the optional test mailbox (left empty = no test account)
  [ -f local-data/test-mailbox.env ] || cp docker/dev/test-mailbox.env.example local-data/test-mailbox.env
  # an older file: add the (empty) outgoing-mail lines, nothing else is changed
  grep -q '^TEST_SMTP_HOST=' local-data/test-mailbox.env || sed -n '/^# Outgoing mail/,$p' docker/dev/test-mailbox.env.example >> local-data/test-mailbox.env
  # Z44: an address Docker can listen on, nothing else (a name or a typo would stop `up` with Docker's own error)
  if ! real_bind | grep -qE '^[0-9]+(\.[0-9]+){3}$'; then
    echo "APP_BIND=$(real_bind) in $REAL_ENV: write 127.0.0.1 (this computer only) or 0.0.0.0 (the network)" >&2; exit 1
  fi
  APP_BIND=$(real_bind); APP_EXTRA_HOSTS=$(real_extra_hosts); export APP_BIND APP_EXTRA_HOSTS
  case "${1:-help}" in
    up)
      # optional private e-mails for the local test mailbox
      mkdir -p "local-data/mail-preload/protocol@school.test/INBOX"
      find "local-data/mail-preload/protocol@school.test/INBOX" -name '*.eml' -delete
      cp local-data/emails/*.eml "local-data/mail-preload/protocol@school.test/INBOX/" 2>/dev/null || true
      compose_real up -d
      compose_real up -d --force-recreate imap >/dev/null 2>&1   # reload the test mailbox
      # fresh checkout: install PHP dependencies (as your user) before running artisan
      [ -f vendor/autoload.php ] || compose_real exec -T -u "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer app composer install --no-interaction --no-progress
      build_assets compose_real   # only when the frontend sources changed (e.g. after a git pull)
      grant_restore_test compose_real   # R6v: a copy loaded before R6v gets the right too
      in_real chmod -R a+rwX storage bootstrap/cache
      in_real chmod a+rwx /mnt/archive   # AR01a: the scheduler writes the year packages there
      grep -q '^APP_KEY=base64' "$REAL_ENV" || in_real php artisan key:generate --force
      # N08: after an update the copy is brought up to date by this command alone (the frontend above, the database
      # here): `git pull` + `real artisan migrate` left an old frontend with new pages (the notepad's buttons did nothing).
      # Not when called by load / check-names (load migrates after importing; a copy never loaded has no tables)
      if [ -z "${REAL_UP_QUIET:-}" ] && [ "$(in_real php artisan tinker --execute='echo \Schema::hasTable("roles") ? 1 : 0;' 2>/dev/null | tail -1 | tr -d "[:space:]")" = "1" ]; then
        in_real php artisan migrate --force
      fi
      port=$(real_env_value APP_PORT); port=${port:-8081}
      echo "Local copy: http://localhost:$port  ·  caught e-mails: http://localhost:8026"
      if real_on_network; then   # Z44
        echo "Also on the network (APP_BIND=$(real_bind)): $(real_names | head -2 | sed "s|.*|http://&:$port|" | paste -sd' ' -) $(real_ipv4s | head -1 | sed "s|.*|http://&:$port|")"
        echo "  Anyone on this network can reach the sign-in page of a copy with real data. Back to this computer only: APP_BIND=127.0.0.1 in $REAL_ENV, then ./dev.sh real up"
      fi
      if grep -qE '^TEST_IMAP_HOST=.+' local-data/test-mailbox.env; then
        echo "Test mailbox: set (local-data/test-mailbox.env) - choose it in «Ρυθμίσεις → E-mail → Λογαριασμός εισερχομένων»"
      fi
      if grep -qE '^TEST_SMTP_HOST=.+' local-data/test-mailbox.env; then
        echo "Test SMTP: set - e-mails reach only TEST_MAIL_ONLY_TO (default: the test mailbox); others stay off"
      fi
      ;;
    load)
      # newest dump in local-data/db (or the file given): .sql, .sql.gz or .zip (phpMyAdmin export)
      local dump="${2:-$(ls -t local-data/db/*.sql local-data/db/*.sql.gz local-data/db/*.zip 2>/dev/null | head -1)}"
      [ -n "$dump" ] && [ -f "$dump" ] || { echo "No dump found. Put the production backup (.sql, .sql.gz or .zip) in local-data/db/"; exit 1; }
      REAL_UP_QUIET=1 real_cmd up >/dev/null
      local db; db=$(grep '^DB_DATABASE=' "$REAL_ENV" | cut -d= -f2)
      local rootpw; rootpw=$(grep '^DB_ROOT_PASSWORD=' "$REAL_ENV" | cut -d= -f2 || true); rootpw=${rootpw:-myStrongRootP@ss}
      for _ in $(seq 1 60); do compose_real exec -T db mysqladmin ping -uroot -p"$rootpw" --silent >/dev/null 2>&1 && break; sleep 2; done
      echo "Importing $(basename "$dump") into database '$db' (replaces its current content)..."
      compose_real exec -T db mysql -uroot -p"$rootpw" -e "DROP DATABASE IF EXISTS \`$db\`; CREATE DATABASE \`$db\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT ALL ON \`$db\`.* TO 'laravel'@'%';" 2>/dev/null
      # strip CREATE DATABASE / USE lines so a dump made with --databases still goes into this database
      local importlog; importlog=$(mktemp)
      if ! { case "$dump" in *.gz) gunzip -c "$dump" ;; *.zip) unzip -p "$dump" ;; *) cat "$dump" ;; esac; } \
          | sed -E '/^(CREATE DATABASE|USE) /d' \
          | compose_real exec -T db mysql -uroot -p"$rootpw" --default-character-set=utf8mb4 "$db" 2>"$importlog"; then
        grep -v "Using a password" "$importlog" >&2 || true
        rm -f "$importlog"
        echo "IMPORT FAILED — the local copy is incomplete. Nothing else was done. Fix the backup file and run again." >&2
        exit 1
      fi
      rm -f "$importlog"
      # a backup of an installation made without the migrations table: record its existing tables first
      in_real php artisan migrate:adopt-legacy
      # bring the imported schema up to the current code (only new migrations run; data is kept)
      in_real php artisan migrate --force
      grant_restore_test compose_real
      # D10: the app's files (local-data/storage/app) are rebuilt from the server's copy (local-data/server-files),
      # by the database; the server's copy is only read. Without it, the files already there are used as they are.
      if [ -d local-data/server-files/arxeio ]; then
        echo "Files: rebuilding local-data/storage/app from local-data/server-files (only read), by the database..."
        in_real rm -rf storage/app/arxeio storage/app/trash
        in_real php artisan attachments:import local-data/server-files --apply --no-ansi \
          || { echo "FILES NOT ALL COPIED (see above). The database is loaded; fix and run load again." >&2; exit 1; }
      elif [ -d local-data/server-files ]; then
        echo "local-data/server-files has no arxeio folder: copy the server's whole storage/app folder into it. Nothing was loaded from it." >&2
        exit 1
      else
        echo "No local-data/server-files: the files already in local-data/storage/app are used as they are."
      fi
      # D03: size + SHA-256 of the attachment files (counts only; only files not measured yet)
      in_real php artisan attachments:fill-metadata --no-ansi
      # D07/D09: the folder glossary and the merges (Φ.43 → Φ.46), as in the move to the new version. Only on files
      # rebuilt from server-files: the merge moves files, and the next load of the same dump needs them where it says
      if [ -d local-data/server-files/arxeio ]; then
        in_real php artisan folders:glossary --apply --brief --no-ansi \
          || { echo "FOLDER GLOSSARY NOT APPLIED (see above)." >&2; exit 1; }
      else
        echo "Folder glossary not applied: it moves files (Φ.43 → Φ.46), so load applies it only with local-data/server-files."
      fi
      # D12 (owner, 2026-11-30): the official stamp kept in local-data/stamp (template.json + emblem.png), as the move to
      # the new version loads it (DEPLOYMENT.md). A stamp that does not load leaves the rest loaded: a warning only.
      if [ -f local-data/stamp/template.json ]; then
        in_real php artisan stamp:import local-data/stamp --no-ansi \
          || echo "STAMP NOT LOADED (see above). The rest is loaded; fix local-data/stamp and run: ./dev.sh real artisan stamp:import local-data/stamp" >&2
      else
        echo "No local-data/stamp/template.json: the stamp stays as the backup has it."
      fi
      # safety: the e-mail page of the local copy uses the local test mailbox, never the real account
      in_real php artisan tinker --execute='\App\Models\Config::setConfigValueOf("defaultImapEmail", "default");' >/dev/null
      in_real chmod -R a+rwX storage/app
      # summary: counts only, no data is printed
      in_real php artisan tinker --execute='
        $files = 0; foreach (\App\Models\Attachment::whereNotNull("savedPath")->pluck("savedPath") as $p) { if (\Storage::exists($p)) $files++; }
        echo "Loaded: ", \App\Models\Protocol::count(), " protocols, ", \App\Models\User::count(), " users, ", \App\Models\Attachment::count(), " attachments (", $files, " files found in local-data/storage/app)\n";
        if (\Schema::hasTable("legacy_invalid_dates")) echo "Dates that were not real dates (kept in legacy_invalid_dates, D04): ", \DB::table("legacy_invalid_dates")->count(), "\n";'
      ;;
    down) compose_real down ;;
    wipe) compose_real down -v; echo "Local copy removed (database volume deleted). Files in local-data/ are untouched." ;;
    logs) compose_real logs -f ;;
    artisan) shift; in_real php artisan "$@" ;;
    # F08: attachment file names that don't fit Linux's 255 bytes (counts only; add --list to see them)
    check-names) shift; REAL_UP_QUIET=1 real_cmd up >/dev/null; in_real php tools/check-attachment-names.php storage/app "$@" || true ;;
    help|-h|--help) echo "usage: ./dev.sh real up|load [dump]|down|wipe|logs|artisan ...|check-names [--list]" ;;
    *) echo "usage: ./dev.sh real up|load [dump]|down|wipe|logs|artisan ...|check-names [--list]" >&2
       echo "unknown: ./dev.sh real $1 (./dev.sh help lists every command)" >&2; exit 1 ;;
  esac
}

case "${1:-help}" in
  real) shift; real_cmd "$@" ;;
  up)
    mkdir -p docker/dev/mail-preload
    compose_up_build
    # as your own user, so vendor/ stays yours (not root's) on the host
    compose exec -T -u "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer app composer install --no-interaction --no-progress
    build_assets compose
    in_app chmod -R a+rwX storage bootstrap/cache
    grep -q '^APP_KEY=base64' "$ENV_FILE" || in_app php artisan key:generate --force
    dev_backup_key
    if [ "$(in_app php artisan tinker --execute='echo \Schema::hasTable("roles") ? 1 : 0;' 2>/dev/null | tail -1 | tr -d "[:space:]")" != "1" ]; then
      in_app php artisan migrate --force --seed
      in_app php artisan db:seed --force --class=DevSeeder
    else
      in_app php artisan migrate --force
    fi
    grant_restore_test compose
    # again after seeding: the demo seeder (root) creates attachment folders the web server could not write into,
    # so an upload into one of them silently failed (flaky e2e F08 upload test in CI)
    in_app chmod -R a+rwX storage
    load_mail
    echo "Ready: http://localhost:$(grep '^APP_PORT=' "$ENV_FILE" | cut -d= -f2)"
    ;;
  cloud-up)
    # Claude Code cloud sandbox: start Docker if needed, start the stack WITHOUT rebuilding
    # (images come from docker/dev/cloud-setup.sh), then migrate/seed on first run
    docker info >/dev/null 2>&1 || { (dockerd > /tmp/dockerd.log 2>&1 &); for _ in $(seq 1 30); do docker info >/dev/null 2>&1 && break; sleep 1; done; }
    bash docker/dev/cloud-setup.sh >/dev/null
    mkdir -p docker/dev/mail-preload
    compose up -d
    in_app php artisan package:discover >/dev/null
    [ -f public/build/manifest.json ] || build_assets compose
    in_app chmod -R a+rwX storage bootstrap/cache
    grep -q '^APP_KEY=base64' "$ENV_FILE" || in_app php artisan key:generate --force
    dev_backup_key
    for _ in $(seq 1 30); do in_app php artisan migrate:status >/dev/null 2>&1 && break; sleep 2; done
    if [ "$(in_app php artisan tinker --execute='echo \Schema::hasTable("roles") ? 1 : 0;' 2>/dev/null | tail -1 | tr -d "[:space:]")" != "1" ]; then
      in_app php artisan migrate --force --seed
      in_app php artisan db:seed --force --class=DevSeeder
    else
      in_app php artisan migrate --force
    fi
    grant_restore_test compose
    # again after seeding: the demo seeder (root) creates attachment folders the web server could not write into,
    # so an upload into one of them silently failed (flaky e2e F08 upload test in CI)
    in_app chmod -R a+rwX storage
    load_mail
    echo "Ready: http://localhost:$(grep '^APP_PORT=' "$ENV_FILE" | cut -d= -f2)"
    ;;
  e2e)
    # browser tests against the running dev stack.
    # CI and the Claude cloud sandbox have Node + browsers installed: use them. Your computer: the Playwright
    # container (no Node needed), run as your user so e2e/node_modules is not owned by root.
    shift
    # fresh mock mailbox every run: the e-mail registration test moves a message out of the inbox
    [ -n "${APP_URL:-}" ] || load_mail --no-private
    if [ -n "${CI:-}" ] || [ -n "${PLAYWRIGHT_BROWSERS_PATH:-}" ] || [ -n "${E2E_HOST_NODE:-}" ]; then
      (cd e2e && { [ -d node_modules ] || npm install --no-audit --no-fund; } && npx playwright test "$@")
    else
      port=$(grep '^APP_PORT=' "$ENV_FILE" | cut -d= -f2); port=${port:-8080}
      if [ "$(uname -s)" = Darwin ]; then
        # Docker Desktop for Mac: containers reach the Mac through host.docker.internal (no host network)
        net="--add-host=host.docker.internal:host-gateway"; url=${APP_URL:-http://host.docker.internal:$port}
      else
        net="--network=host"; url=${APP_URL:-http://localhost:$port}
      fi
      docker run --rm "$net" -u "$(id -u):$(id -g)" -e HOME=/tmp -e EVIDENCE -e MANUAL -e ARIADNE_E2E -e APP_URL="$url" \
        -v "$PWD:/work:z" -w /work/e2e \
        mcr.microsoft.com/playwright:v1.65.2-noble sh -c 'npm install --no-audit --no-fund >/dev/null && npx playwright test "$@"' -- "$@"
    fi
    ;;
  doctor)
    # set-up check: versions and status only (never data) — safe to copy and send
    echo "Computer:   $(uname -s) $(uname -m)"
    echo "Docker:     $(docker version --format '{{.Server.Version}}' 2>/dev/null || echo 'NOT RUNNING or not installed')"
    echo "Compose:    $(docker compose version --short 2>/dev/null || echo 'missing')"
    echo "Git:        $(git --version 2>/dev/null) · branch $(git rev-parse --abbrev-ref HEAD 2>/dev/null) @ $(git rev-parse --short HEAD 2>/dev/null)"
    echo "Changes:    $(git status --porcelain 2>/dev/null | wc -l | tr -d ' ') uncommitted file(s)"
    for svc in "Demo app|http://localhost:$(grep '^APP_PORT=' "$ENV_FILE" | cut -d= -f2)/login" "Demo e-mails|http://localhost:8025" \
               "Real copy|http://localhost:8081/login" "Real e-mails|http://localhost:8026"; do
      code=$(curl -s -o /dev/null -m 5 -w '%{http_code}' "${svc#*|}" 2>/dev/null || true)
      printf '%-14s %s → %s\n' "${svc%%|*}:" "${svc#*|}" "$([ "$code" = 200 ] && echo OK || echo "not running (${code:-no answer})")"
    done
    echo "local-data: $(ls local-data/db 2>/dev/null | grep -cE '\.sql(\.gz)?$' || true) backup file(s), $(find local-data/storage/app -type f 2>/dev/null | wc -l | tr -d ' ') attachment file(s), $(find local-data/server-files -type f 2>/dev/null | wc -l | tr -d ' ') server file(s)"
    ;;
  mail) load_mail ;;
  test) shift
    # always start from an empty test database, like CI does (only the "testing" database is wiped)
    in_app php artisan db:wipe --env=testing --force >/dev/null
    in_app php vendor/bin/phpunit "$@" ;;
  assets) build_assets compose && echo "Frontend built: public/build" ;;
  # the seeders run as root and make the demo's folders 0700: opened again, as up does (the scheduler is www-data)
  reset) in_app php artisan migrate:fresh --force --seed && in_app php artisan db:seed --force --class=DevSeeder \
           && in_app chmod -R a+rwX storage ;;
  artisan) shift; in_app php artisan "$@" ;;
  shell) compose exec app bash ;;
  logs) compose logs -f ;;
  down) compose down ;;
  help|-h|--help) usage ;;
  # P04: a mistyped command is an error, not the help with «success»
  *) usage >&2; echo "unknown command: ./dev.sh $1 (the list is above)" >&2; exit 1 ;;
esac
