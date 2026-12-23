#!/usr/bin/env bash
# Sets up the Chyrp in this folder as a fresh site for the HTTP tests, with
# PHP's built-in server. CI and `ddev chyrp-test` use it, in a folder of their own.
#
# Usage: tests/site.sh start|install|upgrade
#
#   start    Starts the server.
#   install  Installs Chyrp in an empty database, with the modules in tests/modules/
#            and the feathers in tests/feathers/.
#   upgrade  Runs upgrade.php twice.
#
# Environment variables:
#   CHYRP_TEST_URL       Where to serve the site, e.g. http://localhost:8000.
#   CHYRP_TEST_LOGIN     The administrator's username (install).
#   CHYRP_TEST_PASSWORD  The administrator's password (install).
#   SITE_ADAPTER         mysql, pgsql or sqlite (install).
#   SITE_HOST, SITE_USERNAME, SITE_PASSWORD, SITE_DATABASE
#                        The database; for sqlite only SITE_DATABASE, the path of its file (install).
#   SITE_TEMP            A folder for the server's log (server.log) and process ID (server.pid).

set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."

: "${CHYRP_TEST_URL:?}" "${SITE_TEMP:?}"

text() {
    sed -e 's/<[^>]*>//g' "$1" | grep -v '^\s*$' | tail -30
}

fail() {
    echo "${GITHUB_ACTIONS:+::error::}$1" >&2
    exit 1
}

case "${1:-}" in
    start)
        [ ! -e includes/config.yaml.php ] || fail "There's already a site in $PWD."

        PHP_CLI_SERVER_WORKERS=4 php -d display_errors=1 -d error_reporting=E_ALL -d memory_limit=128M \
            -S "${CHYRP_TEST_URL#http://}" -t . < /dev/null > "$SITE_TEMP/server.log" 2>&1 &
        echo $! > "$SITE_TEMP/server.pid"

        for _ in $(seq 1 30); do
            curl -sf -o /dev/null "$CHYRP_TEST_URL/install.php" && exit 0
            sleep 1
        done

        cat "$SITE_TEMP/server.log"
        fail "The server didn't start."
        ;;

    install)
        cp -R tests/modules/. modules/
        cp -R tests/feathers/. feathers/

        fields=()
        for field in "adapter=$SITE_ADAPTER" "host=${SITE_HOST:-}" "username=${SITE_USERNAME:-}" "password=${SITE_PASSWORD:-}" \
                     "database=$SITE_DATABASE" prefix= "name=Chyrp tests" description=Tests timezone=UTC \
                     "login=$CHYRP_TEST_LOGIN" "password_1=$CHYRP_TEST_PASSWORD" "password_2=$CHYRP_TEST_PASSWORD" \
                     email=admin@example.test; do
            fields+=(--data-urlencode "$field")
        done

        curl -sf -o "$SITE_TEMP/install.html" "$CHYRP_TEST_URL/install.php" "${fields[@]}"
        if ! grep -q "successfully installed" "$SITE_TEMP/install.html"; then
            text "$SITE_TEMP/install.html"
            fail "The installer didn't finish."
        fi
        ;;

    upgrade)
        key="$(sed -n 's/^secure_hashkey: *//p' includes/config.yaml.php)"
        htaccess="$(cat .htaccess 2>/dev/null || true)"
        for run in 1 2; do
            curl -sf -o "$SITE_TEMP/upgrade.html" "$CHYRP_TEST_URL/upgrade.php" \
                --data-urlencode "key=$key" --data-urlencode upgrade=yes
            if grep -q 'class="boo"' "$SITE_TEMP/upgrade.html" || ! grep -q 'Look through the results' "$SITE_TEMP/upgrade.html"; then
                text "$SITE_TEMP/upgrade.html"
                fail "upgrade.php didn't finish cleanly (run $run)."
            fi
        done
        if [ "$(cat .htaccess 2>/dev/null || true)" != "$htaccess" ]; then
            fail "upgrade.php changed .htaccess."
        fi
        ;;

    *)
        fail "Usage: tests/site.sh start|install|upgrade"
        ;;
esac
