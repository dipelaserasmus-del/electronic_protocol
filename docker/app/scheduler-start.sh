#!/bin/sh
# The scheduler container's start (docker-compose.yml, service scheduler), run from the code folder.
#
# P15 (owner, 2026-12-11, at the rehearsal): on a new server `docker compose up -d` starts the scheduler before
# `composer install` has put the libraries in the code folder (DEPLOYMENT.md §4). It then failed with «Failed opening
# required vendor/autoload.php» and Docker restarted it again and again until they were there. It now waits until the
# application loads (`artisan --version`: not only vendor/autoload.php, which composer writes before its last file),
# saying why once a minute: «run composer install» while the libraries are missing, the error itself otherwise.
#
# R6x: then the «without overlapping» locks of the jobs it ran before a restart are released (those processes died with
# the container; a lock left behind made the scheduler skip the job silently for up to 12 hours), and it runs.
#
# SCHEDULER_WAIT_SECONDS: how long it waits between two tries (tests: a fraction).
wait=${SCHEDULER_WAIT_SECONDS:-5}
tries=0
until error=$(php artisan --version 2>&1 >/dev/null); do
  if [ $((tries % 12)) -eq 0 ]; then   # once a minute at 5 s a try
    if [ ! -f vendor/autoload.php ]; then
      echo "The scheduler waits for the libraries (vendor/autoload.php): run composer install (DEPLOYMENT.md §4)."
    else
      echo "The scheduler waits: the application does not load yet (composer install still running?):"
      printf '%s\n' "$error" | head -n 5
    fi
  fi
  sleep "$wait"
  tries=$((tries + 1))
done
php artisan schedule:clear-cache >/dev/null 2>&1 || true
exec php artisan schedule:work
