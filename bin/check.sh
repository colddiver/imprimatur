#!/bin/sh
# Every check that runs without Docker, the same as CI's minus the image build and smoke test:
#   1. composer check: code style (phpcs), PHPStan level 8, PHPUnit on SQLite
#   2. PHPUnit on MariaDB, when a test database is given (otherwise skipped, with a notice):
#      MARIADB_TEST_URL=mysql://user:pass@host/imprimatur_test, or once per clone
#      git config imprimatur.mariadbTestUrl mysql://user:pass@host/imprimatur_test
#   3. the editor's round trips (npm test in editor/; needs Node 24 on PATH)
#
# The pre-push hook (.githooks/pre-push) runs it; run it by hand too: bin/check.sh
set -eu
cd "$(dirname "$0")/.."

echo "==== composer check (SQLite)"
composer check

MARIADB_TEST_URL=${MARIADB_TEST_URL:-$(git config --get imprimatur.mariadbTestUrl || true)}
if [ -n "$MARIADB_TEST_URL" ]; then
    echo "==== tests on MariaDB"
    DATABASE_TEST_URL="$MARIADB_TEST_URL" composer test
else
    echo "==== tests on MariaDB: skipped (no MARIADB_TEST_URL or imprimatur.mariadbTestUrl; CI still runs them)"
fi

echo "==== editor round trips"
if ! command -v npm >/dev/null 2>&1; then
    echo "npm not found: put Node 24 on PATH. The editor's tests guard every page's Markdown." >&2
    exit 1
fi
cd editor
[ -d node_modules ] || npm ci --no-audit --no-fund
npm test
