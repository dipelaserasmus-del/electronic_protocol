#!/bin/sh
# Runs ./dev.sh with a fake `docker` (and `curl`) on PATH and checks the commands it would run.
# Purpose: dev.sh must work with macOS's bash 3.2 and BSD tools as well as on Linux (L02). CI runs this on
# ubuntu-latest and macos-latest. Usage: sh tests/shell/dev-sh.test.sh [bash binary]   (default: /bin/bash)
set -eu
BASH_BIN=${1:-/bin/bash}
ROOT=$(cd "$(dirname "$0")/../.." && pwd)
WORK=$(mktemp -d); trap 'rm -rf "$WORK"' EXIT
mkdir -p "$WORK/repo/docker/dev" "$WORK/bin"
cp "$ROOT/dev.sh" "$ROOT/.env.development.example" "$ROOT/.env.real.example" "$WORK/repo/"
cp "$ROOT/docker/dev/cloud-setup.sh" "$ROOT/docker/dev/test-mailbox.env.example" "$WORK/repo/docker/dev/"
LOG="$WORK/docker.log"

cat > "$WORK/bin/docker" <<'FAKE'
#!/bin/sh
echo "docker $*" >> "$FAKE_LOG"
case "$*" in
  *"version --format"*) echo 99.0 ;;
  *"compose version"*) echo 9.9 ;;
  *"up -d --build"*) [ -z "${FAKE_CREDS_BAD:-}" ] || { echo 'failed to solve: error getting credentials - err: exit status 1, out: `A specified logon session does not exist.`' >&2; exit 1; } ;;   # P22
  *"Schema::hasTable"*) echo 1 ;;
  *"imap://imap"*) echo "* 9 EXISTS" ;;
  *"--default-character-set=utf8mb4"*) cat > /dev/null ;;   # the import reads the whole dump, like mysql
  *"image inspect"*) [ -n "${FAKE_NO_IMAGE:-}" ] && exit 1 ;;   # Z21: cloud-setup.sh builds the app image
  *"electronic-protocol-real"*" up -d") echo "env APP_BIND=${APP_BIND:-} APP_EXTRA_HOSTS=${APP_EXTRA_HOSTS:-}" >> "$FAKE_LOG" ;;   # Z44
esac
exit 0
FAKE
printf '#!/bin/sh\necho 200\n' > "$WORK/bin/curl"
printf '#!/bin/sh\necho "${FAKE_UNAME:-Linux}"\n' > "$WORK/bin/uname"
# Z44: this computer's name and addresses, the same on Linux and macOS (a Docker bridge among them, an IPv6 one skipped)
printf '#!/bin/sh\ncase "$*" in -I) echo "172.17.0.1 10.11.0.5 fe80::1" ;; *) echo Office-PC.school.lan ;; esac\n' > "$WORK/bin/hostname"
printf '#!/bin/sh\necho "1.1.1.1 via 10.11.0.1 dev eth0 src 10.11.0.5 uid 1000"\n' > "$WORK/bin/ip"
chmod +x "$WORK/bin/docker" "$WORK/bin/curl" "$WORK/bin/uname" "$WORK/bin/hostname" "$WORK/bin/ip"

fails=0
run() {   # run <description> <expected substring in docker log | -> <dev.sh args...>
  desc=$1; want=$2; shift 2
  : > "$LOG"
  if ! out=$(cd "$WORK/repo" && env -u CI -u PLAYWRIGHT_BROWSERS_PATH -u E2E_HOST_NODE PATH="$WORK/bin:$PATH" FAKE_LOG="$LOG" \
             "$BASH_BIN" ./dev.sh "$@" 2>&1); then
    echo "FAIL $desc: exit code ≠ 0"; echo "$out" | sed 's/^/     /'; fails=$((fails+1)); return
  fi
  if [ "$want" != "-" ] && ! grep -qF -- "$want" "$LOG"; then
    echo "FAIL $desc: expected docker call containing: $want"; sed 's/^/     /' "$LOG"; fails=$((fails+1)); return
  fi
  echo "ok   $desc"
}

run "help"                          -                                   help
# P04: --help lists every command with examples; a mistyped command fails (it used to print the help and «succeed»)
helpout=$(cd "$WORK/repo" && "$BASH_BIN" ./dev.sh --help 2>&1)
if echo "$helpout" | grep -q "Examples:" && echo "$helpout" | grep -q "dev.sh doctor" && echo "$helpout" | grep -q "real artisan"; then
  echo "ok   --help: every command, with examples"; else echo "FAIL --help"; fails=$((fails+1)); fi
if ! (cd "$WORK/repo" && PATH="$WORK/bin:$PATH" FAKE_LOG="$LOG" "$BASH_BIN" ./dev.sh tset >/dev/null 2>&1) \
   && (cd "$WORK/repo" && PATH="$WORK/bin:$PATH" FAKE_LOG="$LOG" "$BASH_BIN" ./dev.sh tset 2>&1) | grep -q "unknown command"; then
  echo "ok   a mistyped command fails and says so"; else echo "FAIL mistyped command"; fails=$((fails+1)); fi
if ! (cd "$WORK/repo" && PATH="$WORK/bin:$PATH" FAKE_LOG="$LOG" "$BASH_BIN" ./dev.sh real lod >/dev/null 2>&1); then
  echo "ok   a mistyped real command fails"; else echo "FAIL mistyped real command"; fails=$((fails+1)); fi
run "test without arguments"        "exec -T app php vendor/bin/phpunit" test
run "test with filter"              "phpunit --filter Foo"               test --filter Foo
run "artisan"                       "php artisan migrate:status"         artisan migrate:status
run "up (existing database)"        "artisan migrate --force"            up
# storage is opened up again after migrate/seed (files the seeder creates as root must be writable by the web server)
last() { grep -n -- "$1" "$LOG" | tail -1 | cut -d: -f1; }
if [ "$(last 'chmod -R a+rwX storage')" -gt "$(last 'artisan migrate')" ]; then echo "ok   up: storage writable after seeding"
else echo "FAIL up: chmod of storage must come after migrate/seed"; fails=$((fails+1)); fi
# Z35 (P3, P10): nothing under public/ is made world-writable (public/tmp is gone)
if ! grep -q "public/" "$LOG"; then echo "ok   up: nothing under public/ made writable"
else echo "FAIL up: a chmod under public/"; fails=$((fails+1)); fi
# P22: a build refused for Docker's stored logins (a terminal over SSH): dev.sh stops, Docker's message then the hint
: > "$LOG"
if out=$(cd "$WORK/repo" && env FAKE_CREDS_BAD=1 PATH="$WORK/bin:$PATH" FAKE_LOG="$LOG" "$BASH_BIN" ./dev.sh up 2>&1); then st=0; else st=1; fi
if [ "$st" = 1 ] && echo "$out" | grep -q "error getting credentials - err" && echo "$out" | grep -q "^WHY: Docker could not read the logins" \
   && ! grep -q "composer install" "$LOG"; then echo "ok   up: a build refused for the stored logins stops, with the hint (P22)"
else echo "FAIL up with the credential helper's failure"; echo "$out" | sed 's/^/     /'; fails=$((fails+1)); fi
run "mail"                          "force-recreate imap"                mail
run "down"                          "compose -p electronic-protocol-dev" down
run "e2e on Linux: host network"    "--network=host"                     e2e
run "e2e reloads the mock mailbox"  "force-recreate imap"                e2e
FAKE_UNAME=Darwin run "e2e on macOS: host.docker.internal" "APP_URL=http://host.docker.internal:8080" e2e
FAKE_UNAME=Darwin run "e2e on macOS: passes arguments" "-- --grep smoke" e2e --grep smoke
run "doctor"                        "version --format"                   doctor
run "real up"                       "compose -p electronic-protocol-real" real up
# L03: the optional test mailbox file is created empty (no account) and kept once filled in
if [ -f "$WORK/repo/local-data/test-mailbox.env" ] && ! grep -qE '^TEST_IMAP_HOST=.+' "$WORK/repo/local-data/test-mailbox.env"; then
  echo "ok   real up creates an empty local-data/test-mailbox.env"; else echo "FAIL real up: local-data/test-mailbox.env"; fails=$((fails+1)); fi
printf 'TEST_IMAP_HOST=imap.example.org\nTEST_IMAP_USERNAME=demo@example.org\n' > "$WORK/repo/local-data/test-mailbox.env"
if (cd "$WORK/repo" && PATH="$WORK/bin:$PATH" FAKE_LOG="$LOG" "$BASH_BIN" ./dev.sh real up 2>&1) | grep -q "Test mailbox: set" \
   && grep -q '^TEST_IMAP_HOST=imap.example.org' "$WORK/repo/local-data/test-mailbox.env"; then
  echo "ok   real up keeps a filled-in test mailbox and says so"; else echo "FAIL real up with a test mailbox"; fails=$((fails+1)); fi
# an older file without the SMTP lines gets them appended once, its own lines kept
printf 'TEST_IMAP_HOST=imap.example.org\n' > "$WORK/repo/local-data/test-mailbox.env"
(cd "$WORK/repo" && PATH="$WORK/bin:$PATH" FAKE_LOG="$LOG" "$BASH_BIN" ./dev.sh real up >/dev/null 2>&1)
(cd "$WORK/repo" && PATH="$WORK/bin:$PATH" FAKE_LOG="$LOG" "$BASH_BIN" ./dev.sh real up >/dev/null 2>&1)
if [ "$(grep -c '^TEST_SMTP_HOST=$' "$WORK/repo/local-data/test-mailbox.env")" = 1 ] && grep -q '^TEST_IMAP_HOST=imap.example.org' "$WORK/repo/local-data/test-mailbox.env"; then
  echo "ok   real up adds the SMTP lines to an older test mailbox file once"; else echo "FAIL real up: SMTP lines"; fails=$((fails+1)); fi
# Z44: the web page on this computer only unless APP_BIND opens it; then the app answers to this computer's names
run "real up: this computer only (Z44)" "env APP_BIND=127.0.0.1 APP_EXTRA_HOSTS=" real up
if grep -qx "env APP_BIND=127.0.0.1 APP_EXTRA_HOSTS=" "$LOG"; then echo "ok   real up: no extra names by default"
else echo "FAIL real up: extra names by default"; sed 's/^/     /' "$LOG"; fails=$((fails+1)); fi
renv="$WORK/repo/.env.real"; cp "$renv" "$WORK/env.real.saved"
grep -v '^APP_BIND=' "$WORK/env.real.saved" > "$renv"   # an .env.real of before Z44: no APP_BIND line
run "real up: an older .env.real stays on this computer (Z44)" "env APP_BIND=127.0.0.1 " real up
sed -e 's/^APP_BIND=.*/APP_BIND=0.0.0.0/' -e 's/^APP_EXTRA_HOSTS=.*/APP_EXTRA_HOSTS="protocol.example"/' "$WORK/env.real.saved" > "$renv"
: > "$LOG"; netout=$(cd "$WORK/repo" && PATH="$WORK/bin:$PATH" FAKE_LOG="$LOG" "$BASH_BIN" ./dev.sh real up 2>&1 || true)
if grep -qx "env APP_BIND=0.0.0.0 APP_EXTRA_HOSTS=protocol.example,office-pc,office-pc.local,office-pc.school.lan,10.11.0.5,172.17.0.1" "$LOG" \
   && echo "$netout" | grep -qF "http://office-pc:8081 http://office-pc.local:8081 http://10.11.0.5:8081" \
   && echo "$netout" | grep -q "Anyone on this network"; then
  echo "ok   real up: APP_BIND=0.0.0.0 answers to this computer's names and addresses, says so"
else echo "FAIL real up on the network"; echo "$netout" | sed 's/^/     /'; sed 's/^/     /' "$LOG"; fails=$((fails+1)); fi
sed 's/^APP_BIND=.*/APP_BIND=office-pc/' "$WORK/env.real.saved" > "$renv"
if ! (cd "$WORK/repo" && PATH="$WORK/bin:$PATH" FAKE_LOG="$LOG" "$BASH_BIN" ./dev.sh real up 2>&1) | grep -q "write 127.0.0.1"; then
  echo "FAIL real up: a wrong APP_BIND must stop it"; fails=$((fails+1)); else echo "ok   real up: a wrong APP_BIND stops it"; fi
cp "$WORK/env.real.saved" "$renv"
if grep -qF '${APP_BIND:-127.0.0.1}:${APP_PORT:-8081}:80' "$ROOT/docker-compose.real.yml" \
   && [ "$(grep -c '127.0.0.1:\${' "$ROOT/docker-compose.real.yml")" = 2 ]; then
  echo "ok   docker-compose.real.yml: only the web page follows APP_BIND; database and Mailpit on 127.0.0.1"
else echo "FAIL docker-compose.real.yml: ports"; fails=$((fails+1)); fi
run "real check-names (F08)"       "php tools/check-attachment-names.php storage/app" real check-names
# N08: after an update, real up alone brings the copy up to date: the frontend, then the database (not load / check-names)
run "real up migrates an existing copy (N08)" "artisan migrate --force" real up
if [ "$(last 'build-assets.sh')" -lt "$(last 'artisan migrate --force')" ]; then echo "ok   real up: frontend built, then migrated"
else echo "FAIL real up: build-assets before migrate"; sed 's/^/     /' "$LOG"; fails=$((fails+1)); fi
run "real check-names does not migrate" - real check-names
if grep -q "artisan migrate" "$LOG"; then echo "FAIL real check-names migrated"; fails=$((fails+1)); else echo "ok   real check-names does not migrate"; fi
run "real load: no dump → message"  -                                    real help
mkdir -p "$WORK/repo/local-data/db"; echo "SELECT 1;" | gzip > "$WORK/repo/local-data/db/test.sql.gz"
run "real load (.sql.gz)"           "artisan migrate --force"            real load
if [ "$(grep -c 'artisan migrate --force' "$LOG")" = 1 ]; then echo "ok   real load migrates once, after the import (N08)"
else echo "FAIL real load: migrate must run once"; sed 's/^/     /' "$LOG"; fails=$((fails+1)); fi
run "real load adopts old backups"  "artisan migrate:adopt-legacy"       real load
run "real load measures attachments (D03)" "artisan attachments:fill-metadata" real load
# D10: without local-data/server-files the app's files stay as they are, and nothing moves them (no glossary merge)
: > "$LOG"; (cd "$WORK/repo" && PATH="$WORK/bin:$PATH" FAKE_LOG="$LOG" "$BASH_BIN" ./dev.sh real load >/dev/null 2>&1)
if ! grep -q "rm -rf storage/app/arxeio" "$LOG" && ! grep -q "attachments:import" "$LOG" && ! grep -q "folders:glossary" "$LOG"; then
  echo "ok   real load without server-files keeps the app's files"; else echo "FAIL real load without server-files"; fails=$((fails+1)); fi
# D10: with it, the app's files are rebuilt from it by the database, after migrate, before measuring and the glossary
mkdir -p "$WORK/repo/local-data/server-files/arxeio"
run "real load copies the server's files (D10)" "artisan attachments:import local-data/server-files --apply" real load
run "real load applies the folder glossary (D10)" "artisan folders:glossary --apply --brief" real load
if [ "$(last 'artisan migrate --force')" -lt "$(last 'rm -rf storage/app/arxeio storage/app/trash')" ] \
   && [ "$(last 'rm -rf storage/app/arxeio')" -lt "$(last 'attachments:import')" ] \
   && [ "$(last 'attachments:import')" -lt "$(last 'attachments:fill-metadata')" ] \
   && [ "$(last 'attachments:fill-metadata')" -lt "$(last 'folders:glossary')" ]; then
  echo "ok   real load: migrate → files → measure → glossary"; else echo "FAIL real load order"; sed 's/^/     /' "$LOG"; fails=$((fails+1)); fi
# D12: the stamp of local-data/stamp is loaded when it is there, after the files and the glossary; not without it
if ! grep -q "stamp:import" "$LOG"; then echo "ok   real load without local-data/stamp loads no stamp"; else echo "FAIL real load stamp without folder"; fails=$((fails+1)); fi
mkdir -p "$WORK/repo/local-data/stamp"; echo '{}' > "$WORK/repo/local-data/stamp/template.json"
run "real load loads the stamp (D12)" "artisan stamp:import local-data/stamp" real load
if [ "$(last 'folders:glossary')" -lt "$(last 'stamp:import')" ]; then
  echo "ok   real load: glossary → stamp"; else echo "FAIL real load stamp order"; fails=$((fails+1)); fi
rm -r "$WORK/repo/local-data/stamp"
# D10: a server-files folder without arxeio/ stops before anything is deleted
rmdir "$WORK/repo/local-data/server-files/arxeio"; : > "$LOG"
if ! (cd "$WORK/repo" && PATH="$WORK/bin:$PATH" FAKE_LOG="$LOG" "$BASH_BIN" ./dev.sh real load >/dev/null 2>&1) && ! grep -q "rm -rf" "$LOG"; then
  echo "ok   real load: server-files without arxeio stops, deletes nothing"; else echo "FAIL real load: server-files without arxeio"; fails=$((fails+1)); fi
rm -rf "$WORK/repo/local-data/server-files"
rm -f "$WORK/repo/local-data/db/"*; (cd "$WORK" && echo "SELECT 1;" > dump.sql && zip -q repo/local-data/db/export.zip dump.sql)
run "real load (.zip from phpMyAdmin)" "artisan migrate --force"          real load
run "real down"                     "compose -p electronic-protocol-real" real down

# no dump → must exit with a clear message (non-zero)
rm -f "$WORK/repo/local-data/db/"*
if (cd "$WORK/repo" && PATH="$WORK/bin:$PATH" FAKE_LOG="$LOG" "$BASH_BIN" ./dev.sh real load 2>&1) | grep -q "No dump found"; then
  echo "ok   real load without a dump says so"; else echo "FAIL real load without a dump"; fails=$((fails+1)); fi

# V03: the cloud sandbox pre-loads every image from a mirror (docker/dev/cloud-setup.sh); a version changed in a compose
# file or the Dockerfile but not in that list breaks ./dev.sh cloud-up
cloud=" $(sed -n 's/^for img in \(.*\); do$/\1/p' "$ROOT/docker/dev/cloud-setup.sh" | head -n 1) "
node_v=$(sed -n 's/^ARG NODE_VERSION=//p' "$ROOT/Dockerfile")
for img in $(sed -n 's/^ *image: *//p' "$ROOT/docker-compose.yml" "$ROOT/docker-compose.dev.yml" | grep -v '^electronic-protocol') \
           $(sed -n 's/^FROM \([^ ]*\).*/\1/p' "$ROOT/Dockerfile" | sed "s/\${NODE_VERSION}/$node_v/"); do
  case "$cloud" in
    *" $img "*|*" library/$img "*) echo "ok   cloud-setup pre-loads $img" ;;
    *) echo "FAIL cloud-setup.sh does not pre-load $img (used by a compose file or the Dockerfile)"; fails=$((fails+1)) ;;
  esac
done

# Z21: in the cloud sandbox npm (Node 26 image) does not trust the sandbox's network proxy; cloud-setup.sh hands the
# proxy's certificate to the image build as a build secret (nothing is stored in the image), and only when there is one
printf '#!/bin/sh\nexit 0\n' > "$WORK/bin/composer"; chmod +x "$WORK/bin/composer"
printf -- '-----BEGIN CERTIFICATE-----\nfake\n-----END CERTIFICATE-----\n' > "$WORK/ca.crt"
cloud_setup() {   # cloud_setup <CA file or empty>
  : > "$LOG"
  (cd "$WORK/repo" && env -u SSL_CERT_FILE NODE_EXTRA_CA_CERTS="$1" FAKE_NO_IMAGE=1 PATH="$WORK/bin:$PATH" FAKE_LOG="$LOG" \
     "$BASH_BIN" docker/dev/cloud-setup.sh >/dev/null 2>&1)
}
if cloud_setup "$WORK/ca.crt" && grep -qF -- "build -q --network host --secret id=extra_ca,src=$WORK/ca.crt" "$LOG"; then
  echo "ok   cloud-setup: the proxy's certificate goes to the image build as a secret"
else echo "FAIL cloud-setup: no --secret for the proxy certificate"; sed 's/^/     /' "$LOG"; fails=$((fails+1)); fi
if cloud_setup "" && grep -q -- "build -q --network host -t electronic-protocol-app" "$LOG" && ! grep -q -- "--secret" "$LOG"; then
  echo "ok   cloud-setup: no certificate, no secret"
else echo "FAIL cloud-setup without a certificate"; sed 's/^/     /' "$LOG"; fails=$((fails+1)); fi
# the image build uses the secret only if given: the Dockerfile mounts it, build-assets reads it when present
if grep -q -- '--mount=type=secret,id=extra_ca' "$ROOT/Dockerfile" && grep -q '/run/secrets/extra_ca' "$ROOT/docker/app/build-assets.sh"; then
  echo "ok   Dockerfile / build-assets: the optional certificate secret"
else echo "FAIL Dockerfile / build-assets: no optional certificate secret"; fails=$((fails+1)); fi

echo "bash: $("$BASH_BIN" -c 'echo $BASH_VERSION') · $(uname -s 2>/dev/null)"
[ "$fails" -eq 0 ] || { echo "$fails failure(s)"; exit 1; }
echo "all dev.sh checks passed"
