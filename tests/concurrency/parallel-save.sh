#!/usr/bin/env bash
# B08: fires N simultaneous "save new protocol" calls at the running dev stack, as N users pressing «Αποθήκευση» at
# the same moment, and reports how many protocols were stored and whether every one got its own number.
# Z01c: each call is its own PHP process in the app container saving through ProtocolWriter, the code the protocol
# form (Livewire) calls; the old form's POST /home is gone.
# Usage: tests/concurrency/parallel-save.sh [N] [app-container]
set -uo pipefail
N=${1:-20}; APP=${2:-ep-dev-app}
WORK=$(mktemp -d); trap 'rm -rf "$WORK"' EXIT
TAG="parallel-$(date +%s)"

for i in $(seq 1 "$N"); do
  docker exec "$APP" php artisan tinker --execute="
    \$u = App\\Models\\User::where('username', 'admin')->firstOrFail();
    auth()->login(\$u);
    try {
        \$r = app(App\\Services\\Protocols\\ProtocolWriter::class)->create(\$u, ['thema' => '$TAG #$i', 'protocolnum' => '',
            'protocoldate' => now()->format('d/m/Y'), 'etos' => now()->year]);
        echo 'saved '.\$r->protocol->protocolnum;
    } catch (Throwable \$e) {
        echo 'error '.get_class(\$e).': '.\$e->getMessage();
    }" > "$WORK/$i" 2>&1 &
done; wait

numbers=$(docker exec "$APP" php artisan tinker --execute="echo App\\Models\\Protocol::where('thema', 'like', '$TAG #%')->pluck('protocolnum')->implode(' ');" | tail -1)
stored=$(echo "$numbers" | wc -w | tr -d ' ')
distinct=$(echo "$numbers" | tr ' ' '\n' | grep . | sort -u | wc -l | tr -d ' ')

echo "Saves started:     $N (at the same moment)"
echo "Saved:             $(grep -l '^saved' "$WORK"/* 2>/dev/null | wc -l | tr -d ' ')"
echo "Refused / failed:  $(grep -L '^saved' "$WORK"/* 2>/dev/null | wc -l | tr -d ' ')"
grep -h '^error' "$WORK"/* 2>/dev/null | sort | uniq -c | head -5
echo "Stored protocols:  $stored, distinct numbers: $distinct"
echo "TAG=$TAG"
[ "$stored" = "$N" ] && [ "$distinct" = "$N" ]
