#!/bin/sh
# Runs the server checks in Docker (works in WSL: wsl -d Debian -u root -- sh /mnt/e/GIT/blackbox/server/dev/test.sh).
#   test.sh          lint every PHP file + unit tests
#   test.sh api      also start the dev stack (MariaDB, Mailpit, PHP/Apache) and run the API tests against it
#   test.sh down     stop the dev stack and delete its database
set -eu
DEV=$(cd "$(dirname "$0")" && pwd)
SERVER=$(dirname "$DEV")
COMPOSE="docker compose -f $DEV/docker-compose.yml"

if [ "${1:-}" = "down" ]; then
    $COMPOSE down -v
    exit 0
fi

docker run --rm -v "$SERVER:/srv" php:8.5-cli sh -c '
    status=0
    for f in $(find /srv/private /srv/public /srv/dev -name "*.php"); do
        out=$(php -l "$f" 2>&1) || { echo "$out"; status=1; }
    done
    [ $status -eq 0 ] && echo "Lint: all PHP files OK"
    exit $status'

# The web game's JavaScript: every module must parse, and the core must match the C# fixtures.
docker run --rm -v "$SERVER:/srv:ro" node:22-alpine sh -c '
    status=0
    for f in $(find /srv/public/assets/js -name "*.js"); do
        cp "$f" /tmp/check.mjs && node --check /tmp/check.mjs 2>/tmp/err || { echo "Syntax error in $f"; cat /tmp/err; status=1; }
    done
    [ $status -eq 0 ] && echo "Syntax: all JavaScript modules OK"
    node /srv/dev/test-js.mjs || status=1
    exit $status'

if [ "${1:-}" = "api" ]; then
    $COMPOSE up -d --build --wait
    # The tests run inside the web container so they reach the database and Mailpit by name.
    $COMPOSE exec -T -e BLACKBOX_CONFIG=/var/www/site/httpd.private/blackbox/config.php -e MAILPIT_URL=http://mail:8025 web \
        php /var/www/site/httpd.private/blackbox/tests/run.php http://localhost
else
    docker run --rm -v "$SERVER:/srv" php:8.5-cli php /srv/private/tests/run.php
fi
