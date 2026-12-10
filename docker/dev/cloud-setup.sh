#!/usr/bin/env bash
# One-time preparation of a Claude Code *cloud* sandbox (not needed on your own computer).
# Works around the sandbox's network limits: Docker Hub rate limit, no Debian/Alpine mirrors,
# no GitHub downloads from inside containers. Idempotent; safe to run again.
#
# Used by the cloud environment's setup script, or manually:  bash docker/dev/cloud-setup.sh
# Afterwards start the dev stack with:                         ./dev.sh cloud-up
set -euo pipefail
cd "$(dirname "$0")/../.."

started_here=0
if ! docker info >/dev/null 2>&1; then
  (dockerd > /tmp/dockerd.log 2>&1 &)
  for _ in $(seq 1 30); do docker info >/dev/null 2>&1 && break; sleep 1; done
  started_here=1
fi

# Images from the Google mirror of Docker Hub, re-tagged with the names the compose files and the Dockerfile use
# (tests/shell/dev-sh.test.sh checks that this list has every one of them: V03)
for img in library/mysql:8.4 library/nginx:stable library/ubuntu:26.04 library/node:26-trixie-slim greenmail/standalone:2.1.17 axllent/mailpit:latest; do
  docker image inspect "${img#library/}" >/dev/null 2>&1 && continue
  docker pull -q "mirror.gcr.io/$img"
  docker tag "mirror.gcr.io/$img" "${img#library/}"
done

# App image: apt needs host networking in the sandbox. npm in the Node image does not trust the sandbox's network
# proxy (SELF_SIGNED_CERT_IN_CHAIN): its certificate, which the sandbox names in NODE_EXTRA_CA_CERTS, goes to the
# build as a secret, used only by the frontend build and not stored in the image (Z21)
ca_secret=()
[ -s "${NODE_EXTRA_CA_CERTS:-}" ] && ca_secret=(--secret "id=extra_ca,src=$NODE_EXTRA_CA_CERTS")
docker image inspect electronic-protocol-app >/dev/null 2>&1 \
  || docker build -q --network host ${ca_secret[@]+"${ca_secret[@]}"} -t electronic-protocol-app .

# PHP dependencies on the host (the host's PHP may be older; the container runs PHP 8.5)
[ -f vendor/autoload.php ] || COMPOSER_ALLOW_SUPERUSER=1 composer install --no-interaction --no-progress --no-scripts --ignore-platform-req=php

[ -f .env.development ] || cp .env.development.example .env.development

# leave no background daemon behind when run as a setup script
if [ "$started_here" = 1 ] && [ "${KEEP_DOCKERD:-0}" != 1 ]; then pkill dockerd || true; fi
echo "cloud-setup: done"
