#!/bin/sh
# Starts a built image the way TrueNAS runs it and checks that it works:
#   uid 568, read-only filesystem, /tmp as tmpfs, a real volume on /data.
# Then restarts it and checks that state (database, secrets) survived and a backup was taken.
#
#   bin/smoke-test.sh <image>
set -eu

IMAGE=${1:?usage: bin/smoke-test.sh <image>}
NAME="imprimatur-smoke-$$"
VOLUME="imprimatur-smoke-$$"
SITE_HOST=www.example.test
ADMIN_HOST=admin.example.test

cleanup() {
    status=$?
    if [ "$status" -ne 0 ]; then
        echo "---- container log ----"
        docker logs "$NAME" 2>&1 | tail -n 80 || true
    fi
    docker rm -f "$NAME" >/dev/null 2>&1 || true
    docker volume rm "$VOLUME" >/dev/null 2>&1 || true
    exit "$status"
}
trap cleanup EXIT

fail() { echo "FAIL: $*" >&2; exit 1; }

# A volume owned by 568, like the TrueNAS dataset.
docker volume create "$VOLUME" >/dev/null
docker run --rm --user 0 --entrypoint chown -v "$VOLUME:/data" "$IMAGE" 568:568 /data

start() {
    docker run -d --name "$NAME" \
        --user 568:568 --read-only --tmpfs /tmp:mode=1777 \
        -v "$VOLUME:/data" \
        -e SITE_URL="https://$SITE_HOST" -e ADMIN_URL="https://$ADMIN_HOST" \
        "$IMAGE" >/dev/null
}

# curl inside the container: prints the status code for <port> <host> <path>.
code() {
    docker exec "$NAME" curl -s -o /dev/null -w '%{http_code}' -H "Host: $2" "http://127.0.0.1:$1$3"
}

expect() { # <expected> <port> <host> <path>
    got=$(code "$2" "$3" "$4")
    [ "$got" = "$1" ] || fail "port $2 host $3 $4: expected $1, got $got"
    echo "ok   $1  :$2 $3$4"
}

wait_healthy() {
    i=0
    until docker exec "$NAME" curl -fsS http://127.0.0.1:8080/healthz >/dev/null 2>&1; do
        i=$((i + 1))
        [ "$i" -lt 60 ] || fail "not healthy after 60s"
        if [ "$(docker inspect -f '{{.State.Running}}' "$NAME")" != "true" ]; then
            fail "container exited"
        fi
        sleep 1
    done
}

echo "== first start"
start
wait_healthy
docker exec "$NAME" curl -fsS http://127.0.0.1:8080/healthz; echo

# A fresh site has no home page yet: the theme's 404 page.
expect 404 8080 "$SITE_HOST" /
expect 200 8080 "$SITE_HOST" /themes/bootstrap/css/theme.css
expect 200 8080 127.0.0.1 /healthz
expect 404 8080 "$SITE_HOST" /admin
expect 404 8080 "$SITE_HOST" /Admin/
expect 404 8080 "$SITE_HOST" /api/site
expect 404 8080 "$SITE_HOST" /index.php
expect 404 8080 "$SITE_HOST" /.env
expect 400 8080 evil.test /
expect 400 8080 "$ADMIN_HOST" /
expect 302 8081 "$ADMIN_HOST" /admin
expect 200 8081 "$ADMIN_HOST" /admin/login
expect 404 8080 "$SITE_HOST" /admin/login
expect 404 8080 "$SITE_HOST" /login

# Published media answer Range requests on both doors: Safari plays and seeks a video only with 206.
sha=$(printf '%064d' 0)
docker exec "$NAME" sh -c "mkdir -p /data/media/public/$sha && head -c 5000 /dev/zero > /data/media/public/$sha/clip.mp4" \
    || fail "could not write a test video"
for door in "8080 $SITE_HOST" "8081 $ADMIN_HOST"; do
    # shellcheck disable=SC2086
    set -- $door
    got=$(docker exec "$NAME" curl -s -o /dev/null -w '%{http_code} %{size_download} %{content_type}' \
        -H "Host: $2" -H 'Range: bytes=1000-1099' "http://127.0.0.1:$1/m/$sha/clip.mp4")
    [ "$got" = "206 100 video/mp4" ] || fail "port $1 Range request on a video: expected 206 100 video/mp4, got $got"
    echo "ok   206  :$1 a video, part of it"
done
docker exec "$NAME" rm -r "/data/media/public/$sha"

# A fresh install prints the one-time link to create the first admin.
docker logs "$NAME" 2>&1 | grep -q "/admin/setup/[0-9a-f]\{64\}" || fail "no first-admin setup link in the log"
echo "ok   setup link printed"
expect 200 8081 127.0.0.1 /healthz

# Nothing outside /data and /tmp was written (the filesystem is read-only, so a write would
# have failed); the data layout and the generated secret exist.
docker exec "$NAME" sh -c 'test -s /data/db/imprimatur.sqlite && test -s /data/secrets/security_salt' \
    || fail "database or secret missing in /data"
perms=$(docker exec "$NAME" stat -c '%a' /data/secrets/security_salt)
[ "$perms" = "600" ] || fail "secret file mode is $perms, expected 600"
salt1=$(docker exec "$NAME" cat /data/secrets/security_salt)

echo "== restart"
docker restart "$NAME" >/dev/null
wait_healthy
salt2=$(docker exec "$NAME" cat /data/secrets/security_salt)
[ "$salt1" = "$salt2" ] || fail "the secret changed across a restart"
backups=$(docker exec "$NAME" sh -c 'ls /data/backups/*.sqlite 2>/dev/null | wc -l')
[ "$backups" -ge 1 ] || fail "no pre-migration backup after restart"
echo "ok   state kept across restart, $backups backup(s)"

echo "== processes run as 568"
docker exec "$NAME" sh -c 'ps -eo uid= 2>/dev/null || for p in /proc/[0-9]*; do stat -c %u "$p"; done' \
    | sort -u | grep -qv '^ *568$' && fail "a process runs as another uid" || true
echo "ok   all processes uid 568"

echo "SMOKE TEST PASSED: $IMAGE"
