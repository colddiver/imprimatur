#!/bin/sh
# Container start: check the data volume, back up the database, migrate, then run the command
# (supervisord). Any failure stops the container rather than starting on a bad database.
set -eu

cd /app

if ! mountpoint -q "$DATA_DIR" 2>/dev/null; then
    echo "WARNING: $DATA_DIR is not a mounted volume. Everything written there is lost when the container is removed." >&2
fi

if [ ! -w "$DATA_DIR" ]; then
    echo "ERROR: $DATA_DIR is not writable by uid $(id -u) gid $(id -g). Give that user write access to the dataset." >&2
    exit 1
fi

mkdir -p "$TMP_DIR" "$LOGS_DIR" /tmp/nginx

# The first bin/cake call creates the data layout and any missing generated secret.
# A copy of the database before every migration run; nothing is written on a first start.
bin/cake backup --reason pre-migrate

# --no-lock: the schema lock file belongs to the repo, and /app is read-only.
bin/cake migrations migrate --no-lock
bin/cake migrations migrate --no-lock -p CakeDC/Users
# Table descriptions cached before the migrations (a TMP_DIR kept from the previous version).
bin/cake cache clear _cake_model_

# Pages rendered by the previous image (theme, templates) are replaced.
bin/cake site_rebuild

# While no account exists, a one-time link to create the first admin.
bin/cake setup_link

echo "Imprimatur ${APP_VERSION:-dev} ready: public on 8080, admin on 8081."
exec "$@"
