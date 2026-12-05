#!/bin/sh
# The whole CI run, used by both workflows (pull requests and releases):
#   1. build the test image and run `composer check` (code style, PHPStan, tests on SQLite)
#   2. run the tests again on MariaDB, so database portability is checked, not assumed
#   3. build the app image and smoke-test it the way TrueNAS runs it
#
#   bin/ci.sh <app image tag> [app version]
#
# Everything runs in containers started here, so it works the same on the Gitea runner and on
# any machine with Docker.
set -eu

APP_IMAGE=${1:?usage: bin/ci.sh <app image tag> [version]}
VERSION=${2:-dev}
RUN_ID="imprimatur-ci-$$"
TEST_IMAGE="$RUN_ID-test"

cleanup() {
    docker rm -f "$RUN_ID-db" >/dev/null 2>&1 || true
    docker network rm "$RUN_ID" >/dev/null 2>&1 || true
    docker image rm "$TEST_IMAGE" >/dev/null 2>&1 || true
}
trap cleanup EXIT

echo "==== test image"
docker build --target test -t "$TEST_IMAGE" .

echo "==== checks on SQLite"
docker run --rm "$TEST_IMAGE" composer check

echo "==== tests on MariaDB"
docker network create "$RUN_ID" >/dev/null
docker run -d --name "$RUN_ID-db" --network "$RUN_ID" --tmpfs /var/lib/mysql \
    -e MARIADB_ROOT_PASSWORD=secret -e MARIADB_DATABASE=imprimatur_test \
    mariadb:11.4 >/dev/null
i=0
until docker exec "$RUN_ID-db" healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1; do
    i=$((i + 1))
    [ "$i" -lt 60 ] || { echo "MariaDB not ready after 60s"; docker logs "$RUN_ID-db"; exit 1; }
    sleep 1
done
docker run --rm --network "$RUN_ID" \
    -e DATABASE_TEST_URL="mysql://root:secret@$RUN_ID-db/imprimatur_test" \
    "$TEST_IMAGE" composer test

echo "==== app image"
docker build --target app --build-arg APP_VERSION="$VERSION" -t "$APP_IMAGE" .

echo "==== smoke test"
sh bin/smoke-test.sh "$APP_IMAGE"
