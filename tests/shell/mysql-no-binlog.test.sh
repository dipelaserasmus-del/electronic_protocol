#!/bin/sh
# Z27: MySQL runs without binary logs (docker/mysql/my.cnf: skip-log-bin). Before Z27 it kept a copy of every write
# for 30 days, which nothing used.
#
# Needs the running demo stack (./dev.sh up). Uses no data.
#   sh tests/shell/mysql-no-binlog.test.sh
set -eu
cd "$(dirname "$0")/../.."

compose() { docker compose -p electronic-protocol-dev --env-file "${ENV_FILE:-.env.development}" -f docker-compose.yml -f docker-compose.dev.yml "$@"; }

value=$(compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" -N -B -e "SELECT @@log_bin" 2>/dev/null')
if [ "$value" != 0 ]; then
  echo "FAIL: MySQL's log_bin is '$value', expected 0 (is skip-log-bin in docker/mysql/my.cnf?)"
  exit 1
fi
echo "OK: MySQL runs without binary logs"
