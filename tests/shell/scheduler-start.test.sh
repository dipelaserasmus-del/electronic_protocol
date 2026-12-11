#!/bin/sh
# P15: the scheduler container's start (docker/app/scheduler-start.sh) waits until the application loads instead of
# failing (no libraries yet, or only half of them: composer writes vendor/autoload.php before its last file), then
# releases the locks (R6x) and runs schedule:work. A fake php plays artisan; no Docker, no data.
#   sh tests/shell/scheduler-start.test.sh
set -eu
root=$(cd "$(dirname "$0")/../.." && pwd)
script="$root/docker/app/scheduler-start.sh"
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
fail() { echo "FAIL: $*"; exit 1; }

mkdir -p "$tmp/bin" "$tmp/code"
# artisan --version works only once the libraries are complete (vendor/complete stands for composer having finished)
cat > "$tmp/bin/php" <<'EOF'
#!/bin/sh
if [ "$*" = "artisan --version" ]; then
  [ -f vendor/autoload.php ] || { echo "PHP Warning:  require(vendor/autoload.php): Failed to open stream" >&2; exit 255; }
  [ -f vendor/complete ] || { echo "PHP Fatal error:  Failed opening required autoload_real.php" >&2; exit 255; }
  echo "Laravel Framework 13"; exit 0
fi
echo "php $*" >> "$PHP_CALLS"
EOF
chmod +x "$tmp/bin/php"
export PATH="$tmp/bin:$PATH" PHP_CALLS="$tmp/calls" SCHEDULER_WAIT_SECONDS=0.1
printf 'php artisan schedule:clear-cache\nphp artisan schedule:work\n' > "$tmp/expected"
running() { kill -0 "$1" 2>/dev/null; }

# 1. the libraries are there: the locks are released, then schedule:work, nothing else said
(cd "$tmp/code" && mkdir -p vendor && : > vendor/autoload.php && : > vendor/complete && sh "$script" > "$tmp/out1")
cmp -s "$tmp/calls" "$tmp/expected" || { cat "$tmp/calls"; fail "1: clear-cache then schedule:work"; }
[ ! -s "$tmp/out1" ] || fail "1: says nothing when the application loads"

# 2. no libraries yet: it waits (nothing scheduled) and says to run composer install
rm -rf "$tmp/code/vendor" "$tmp/calls"
(cd "$tmp/code" && sh "$script" > "$tmp/out2") &
pid=$!
sleep 1
running "$pid" || fail "2: it stopped instead of waiting"
[ ! -e "$tmp/calls" ] || fail "2: something ran before the libraries were there"
grep -q 'run composer install' "$tmp/out2" || fail "2: it does not say what it waits for"

# 3. half of them (vendor/autoload.php written, composer not finished): still waiting, and once a minute (12 tries)
#    it shows the error
mkdir -p "$tmp/code/vendor"; : > "$tmp/code/vendor/autoload.php"
sleep 1.6
running "$pid" || fail "3: it stopped on half the libraries"
[ ! -e "$tmp/calls" ] || fail "3: something ran on half the libraries"
grep -q 'autoload_real.php' "$tmp/out2" || { cat "$tmp/out2"; fail "3: it does not show the error"; }

# 4. composer has finished: it starts by itself
: > "$tmp/code/vendor/complete"
i=0; while running "$pid" && [ "$i" -lt 50 ]; do sleep 0.1; i=$((i + 1)); done
running "$pid" && { kill "$pid"; fail "4: it did not start after composer install"; }
wait "$pid" || fail "4: it ended with an error"
cmp -s "$tmp/calls" "$tmp/expected" || { cat "$tmp/calls"; fail "4: clear-cache then schedule:work"; }

# 5. the compose file starts the scheduler with this script
grep -q '^    command: \["sh", "docker/app/scheduler-start.sh"\]$' "$root/docker-compose.yml" || fail "5: docker-compose.yml"

echo "scheduler-start: all checks passed"
