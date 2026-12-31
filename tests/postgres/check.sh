#!/bin/sh
# Run only against a fresh loopback-only instance. No app environment is read.
set -eu
cd "$(dirname "$0")/../.."

export PGHOST=127.0.0.1 PGUSER=postgres PGDATABASE=skill_test
PGPASSWORD=$(openssl rand -hex 24)
export PGPASSWORD POSTGRES_PASSWORD="$PGPASSWORD"
# PostgreSQL 18.7 (trixie), multi-architecture image index.
image=postgres@sha256:64c8b0d31e4ab6ea665e8426ea406a94bf52de3c05b3a4a8bf713704eefa9328
fixture=$(docker run --rm -d --tmpfs /var/lib/postgresql:rw \
    -e POSTGRES_DB=skill_test -e POSTGRES_PASSWORD -p 127.0.0.1::5432 "$image")
trap 'docker stop "$fixture" >/dev/null' EXIT
trap 'exit 1' HUP INT TERM
PGPORT=$(docker port "$fixture" 5432/tcp | cut -d: -f2)
export PGPORT

attempts=30
until docker exec "$fixture" pg_isready -h 127.0.0.1 -U postgres -d skill_test >/dev/null; do
    attempts=$((attempts - 1))
    if [ "$attempts" -le 0 ]; then
        echo 'Temporary PostgreSQL did not become ready.' >&2
        exit 1
    fi
    sleep 1
done

php tests/postgres/run.php
php tests/laravel/postgres.php
