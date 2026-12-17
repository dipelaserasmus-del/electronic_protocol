# Application image: Ubuntu 26.04 LTS + distribution PHP (security updates from Ubuntu until 2031).
# The PHP version is a build argument so it can be changed in one place (see task N01).
# V03: Node.js (build only: Vite compiles public/build) comes from the official image of the current LTS line, not from
# Ubuntu (26.04 ships Node 22, end of life 2027-04-30). Change the line in one place: NODE_VERSION.
ARG NODE_VERSION=26
FROM node:${NODE_VERSION}-trixie-slim AS node

FROM ubuntu:26.04

ARG PHP_VERSION=8.5
ENV DEBIAN_FRONTEND=noninteractive \
    PHP_VERSION=${PHP_VERSION} \
    COMPOSER_ALLOW_SUPERUSER=1

# F09: an Ubuntu mirror that stops answering (security.ubuntu.com, 2026-11-23) made apt wait without end and the CI
# image builds hang for an hour: every request now gives up after 30 s and is tried again, up to 5 times.
# F11: while Ubuntu's mirror was being updated (2026-12-16, for more than an hour) `apt-get update` failed with «File
# has unexpected size … Mirror sync in progress?»: the index list (InRelease) was new, a Packages file still the old one.
# Indexes are fetched by their hash (Acquire::By-Hash "force"; the archive announces «Acquire-By-Hash: yes»), whose files
# never change, so a new list cannot meet an old file; and `apt-get update` is tried again below (apt_update).
RUN printf 'Acquire::Retries "5";\nAcquire::http::Timeout "30";\nAcquire::https::Timeout "30";\nAcquire::By-Hash "force";\n' \
      > /etc/apt/apt.conf.d/80-retries

# ext-imap is intentionally NOT installed: it was removed from PHP core in 8.4, depends on the
# unmaintained c-client library, and webklex/php-imap talks IMAP over native sockets.
# mysql-client provides mysqldump for Ρυθμίσεις → Backup (B10).
# Node.js and npm build the frontend with Vite (N03; copied from the node image below, V03; it needs libatomic1 and
# libstdc++6); no Node on the host.
# F10: some security.ubuntu.com servers answered 404 for hours for a security update the index already listed
# (libtiff6, 2026-11-26), and every other build failed. If the install fails, the security updates are taken from the
# image's main archive instead (the first URIs of ubuntu.sources: archive.ubuntu.com, for amd64 and arm64 alike on
# 26.04), which carries the same «-security» suite.
# F11: apt_update tries `apt-get update` up to five times, 30 s, 1, 2 and 4 minutes apart, each time from empty lists
# (a half-fetched index is not kept), and says so in the build's output; the fifth failure stops the build as before.
RUN apt_update() { \
      for pause in 30 60 120 240 stop; do \
        apt-get update && return 0; \
        [ "$pause" != stop ] || return 1; \
        echo "F11: apt-get update failed (an Ubuntu mirror being updated?); trying again in $pause s"; \
        sleep "$pause"; rm -rf /var/lib/apt/lists/*; mkdir -p /var/lib/apt/lists/partial; \
      done; \
    } \
 && packages="ca-certificates curl unzip git tzdata \
      php${PHP_VERSION}-fpm php${PHP_VERSION}-cli \
      php${PHP_VERSION}-mysql php${PHP_VERSION}-sqlite3 \
      php${PHP_VERSION}-mbstring php${PHP_VERSION}-xml php${PHP_VERSION}-zip \
      php${PHP_VERSION}-gd php${PHP_VERSION}-intl php${PHP_VERSION}-bcmath \
      php${PHP_VERSION}-bz2 php${PHP_VERSION}-curl \
      composer \
      mysql-client \
      libatomic1 libstdc++6" \
 && sources=/etc/apt/sources.list.d/ubuntu.sources \
 && apt_update \
 && if ! apt-get install -y --no-install-recommends $packages; then \
      main="$(sed -n 's/^URIs: *//p' "$sources" | head -n 1)"; \
      echo "F10: security.ubuntu.com failed; security updates from $main"; \
      sed -i "s|http://security.ubuntu.com/ubuntu/|$main|" "$sources" \
      && apt_update && apt-get install -y --no-install-recommends $packages; \
    fi \
 && apt-get clean && rm -rf /var/lib/apt/lists/*

# PHP-FPM: listen on TCP 9000 for the nginx container, log to stderr, keep env vars.
# Z17d (second security review): Ubuntu's pool has 5 workers: five slow requests (an inbox waiting for the mail
# server, an Excel file) made everybody else wait or get 502/504. 12 workers (most requests use 20–60 MB of the 256 MB
# limit), each request cut off after 200 s (nginx waits 180 s), a worker renewed after 500 requests.
RUN sed -i -e 's|^listen = .*|listen = 9000|' \
           -e 's|^;clear_env = no|clear_env = no|' \
           -e 's|^pm.max_children = .*|pm.max_children = 12|' \
           -e 's|^pm.start_servers = .*|pm.start_servers = 3|' \
           -e 's|^pm.min_spare_servers = .*|pm.min_spare_servers = 2|' \
           -e 's|^pm.max_spare_servers = .*|pm.max_spare_servers = 5|' \
           -e 's|^;pm.max_requests = .*|pm.max_requests = 500|' \
           -e 's|^;request_terminate_timeout = .*|request_terminate_timeout = 200s|' \
           /etc/php/${PHP_VERSION}/fpm/pool.d/www.conf \
 && grep -q '^pm.max_children = 12' /etc/php/${PHP_VERSION}/fpm/pool.d/www.conf \
 && grep -q '^request_terminate_timeout = 200s' /etc/php/${PHP_VERSION}/fpm/pool.d/www.conf \
 && sed -i -e 's|^error_log = .*|error_log = /proc/self/fd/2|' /etc/php/${PHP_VERSION}/fpm/php-fpm.conf \
 && ln -s /usr/sbin/php-fpm${PHP_VERSION} /usr/local/sbin/php-fpm \
 && mkdir -p /run/php

COPY docker/php/local.ini /etc/php/${PHP_VERSION}/fpm/conf.d/99-laravel.ini
COPY docker/php/local.ini /etc/php/${PHP_VERSION}/cli/conf.d/99-laravel.ini

# Node.js + npm from the official image (V03): the binary and npm's own folder; npm / npx as the image links them
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules/npm /usr/local/lib/node_modules/npm
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
 && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx \
 && node --version && npm --version

WORKDIR /var/www/html
COPY docker/app/build-assets.sh /usr/local/bin/build-assets
COPY docker/app/entrypoint.sh /usr/local/bin/app-entrypoint
COPY --chown=www-data:www-data . /var/www/html
# frontend for rebuilt pages (public/build). When the source folder is mounted over /var/www/html (docker-compose.yml),
# the container builds it again at start if the sources changed (docker/app/entrypoint.sh).
# An extra CA certificate for npm can be handed in as the build secret extra_ca (only the Claude Code cloud sandbox
# does, docker/dev/cloud-setup.sh: Z21); without it nothing changes, and it is never stored in the image
RUN --mount=type=secret,id=extra_ca build-assets && rm -rf node_modules

EXPOSE 9000
ENTRYPOINT ["app-entrypoint"]
CMD ["php-fpm", "-F"]
