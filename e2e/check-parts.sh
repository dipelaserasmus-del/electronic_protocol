#!/bin/sh
# Z45: the parts of e2e/parts.txt together run every browser test exactly once, and CI's matrix runs every part.
# Lists the tests (no browser, no stack needed): run in e2e/ after `npm ci`.
#   sh check-parts.sh
set -eu
cd "$(dirname "$0")"
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
fail() { echo "FAIL: $*"; exit 1; }

# only the test lines of `--list`: «  [chromium] › file.spec.js:12:1 › title»
list() { npx playwright test --list "$@" | grep -E '^ +\[[a-z]+\] › ' | sed 's/^ *//' | sort; }

list > "$tmp/all"
[ -s "$tmp/all" ] || fail "playwright lists no tests"
parts=$(grep -v -e '^#' -e '^ *$' parts.txt)
n=0
: > "$tmp/union"
echo "$parts" | while IFS= read -r args; do
  n=$((n + 1))
  # shellcheck disable=SC2086 # the line is a list of arguments
  list $args > "$tmp/part$n"
  [ -s "$tmp/part$n" ] || fail "part $n ($args) has no tests"
  echo "part $n: $(wc -l < "$tmp/part$n" | tr -d ' ') tests ($args)"
  cat "$tmp/part$n" >> "$tmp/union"
done
sort "$tmp/union" > "$tmp/union.sorted"
dups=$(uniq -d "$tmp/union.sorted")
[ -z "$dups" ] || { echo "$dups"; fail "these tests run in more than one part"; }
missing=$(comm -23 "$tmp/all" "$tmp/union.sorted")
[ -z "$missing" ] || { echo "$missing"; fail "these tests run in no part"; }

# CI's matrix: part: [1, 2, …] has one entry for each line
count=$(echo "$parts" | wc -l | tr -d ' ')
matrix=$(sed -n 's/^ *part: \[\([0-9, ]*\)\].*/\1/p' ../.github/workflows/ci.yml | head -n 1 | tr -d ' ')
expected=$(seq -s, 1 "$count")
[ "$matrix" = "$expected" ] || fail "ci.yml's matrix part: [$matrix] does not match the $count parts of parts.txt"

echo "OK: $(wc -l < "$tmp/all" | tr -d ' ') tests, each in exactly one of $count parts"
