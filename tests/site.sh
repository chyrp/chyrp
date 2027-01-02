#!/usr/bin/env bash
# Sets up the Chyrp in this folder as a fresh site for the HTTP tests, with
# PHP's built-in server. CI and `ddev chyrp-test` use it, in a folder of their own.
#
# Usage: tests/site.sh start|install|install-cli|upgrade|upgrade-cli
#
#   start        Starts the server.
#   install      Installs Chyrp in an empty database through install.php in the browser,
#                with the modules in tests/modules/ and the feathers in tests/feathers/.
#   install-cli  The same with `php install.php` on the command line.
#   upgrade      Runs upgrade.php in the browser twice.
#   upgrade-cli  Runs `php upgrade.php` twice, and checks that the second run changes nothing.
#
# Environment variables:
#   CHYRP_TEST_URL       Where to serve the site, e.g. http://localhost:8000.
#   CHYRP_TEST_LOGIN     The administrator's username (install).
#   CHYRP_TEST_PASSWORD  The administrator's password (install).
#   SITE_ADAPTER         mysql, pgsql or sqlite (install).
#   SITE_HOST, SITE_PORT, SITE_USERNAME, SITE_PASSWORD, SITE_DATABASE
#                        The database; for sqlite only SITE_DATABASE, the path of its file (install).
#                        The browser's installer has no port: SITE_PORT is for install-cli.
#   SITE_PREFIX          What the names of the tables start with, e.g. chyrp_; nothing if it's not set (install).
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
                     "database=$SITE_DATABASE" "prefix=${SITE_PREFIX:-}" "name=Chyrp tests" description=Tests timezone=UTC \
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

    install-cli)
        cp -R tests/modules/. modules/
        cp -R tests/feathers/. feathers/

        # Some answers as options, some as environment variables, the passwords from files.
        (umask 077
         printf '%s\n' "$CHYRP_TEST_PASSWORD" > "$SITE_TEMP/admin-password"
         printf '%s' "${SITE_PASSWORD:-}" > "$SITE_TEMP/db-password")
        set +e
        CHYRP_DB_ADAPTER="$SITE_ADAPTER" CHYRP_DB_HOST="${SITE_HOST:-}" CHYRP_DB_PASSWORD_FILE="$SITE_TEMP/db-password" \
        CHYRP_SITE_NAME="Chyrp tests" CHYRP_ADMIN_PASSWORD_FILE="$SITE_TEMP/admin-password" \
            php install.php --db-name="$SITE_DATABASE" ${SITE_USERNAME:+--db-user="$SITE_USERNAME"} ${SITE_PORT:+--db-port="$SITE_PORT"} \
                --db-prefix="${SITE_PREFIX:-}" --site-url="$CHYRP_TEST_URL" --site-description=Tests --timezone=UTC \
                --admin-login="$CHYRP_TEST_LOGIN" --admin-email=admin@example.test \
                > "$SITE_TEMP/install.out" 2> "$SITE_TEMP/install.err"
        status=$?
        set -e
        rm -f "$SITE_TEMP/admin-password" "$SITE_TEMP/db-password"
        cat "$SITE_TEMP/install.out" "$SITE_TEMP/install.err"
        [ "$status" -eq 0 ] || fail "php install.php exited with $status."
        grep -q "Chyrp is installed at $CHYRP_TEST_URL." "$SITE_TEMP/install.out" || fail "php install.php didn't say it installed Chyrp."
        [ ! -s "$SITE_TEMP/install.err" ] || fail "php install.php wrote to stderr."
        if grep -qF "$CHYRP_TEST_PASSWORD" "$SITE_TEMP/install.out" "$SITE_TEMP/install.err"; then
            fail "php install.php printed a password."
        fi

        set +e
        php install.php --db-adapter=sqlite --db-name=unused --site-url="$CHYRP_TEST_URL" --admin-email=admin@example.test \
            --admin-password=unused > /dev/null 2>&1
        status=$?
        set -e
        [ "$status" -eq 3 ] || fail "php install.php on an installed site exited with $status, not 3."
        ;;

    upgrade-cli)
        htaccess="$(cat .htaccess 2>/dev/null || true)"
        for run in 1 2; do
            [ "$run" -eq 1 ] || php tests/site-state.php . --exact > "$SITE_TEMP/before-upgrade.json"
            if ! php upgrade.php > "$SITE_TEMP/upgrade.out" 2>&1; then
                cat "$SITE_TEMP/upgrade.out"
                fail "php upgrade.php failed (run $run)."
            fi
            cat "$SITE_TEMP/upgrade.out"
            grep -q '^Done!$' "$SITE_TEMP/upgrade.out" || fail "php upgrade.php didn't finish (run $run)."
            ! grep -q '<' "$SITE_TEMP/upgrade.out" || fail "php upgrade.php printed HTML (run $run)."
        done
        php tests/site-state.php . --exact > "$SITE_TEMP/after-upgrade.json"
        diff -u "$SITE_TEMP/before-upgrade.json" "$SITE_TEMP/after-upgrade.json" || fail "The second run of php upgrade.php changed the site."
        if [ "$(cat .htaccess 2>/dev/null || true)" != "$htaccess" ]; then
            fail "php upgrade.php changed .htaccess."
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
        fail "Usage: tests/site.sh start|install|install-cli|upgrade|upgrade-cli"
        ;;
esac
