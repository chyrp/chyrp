#!/usr/bin/env bash
# Smoke-tests the image with one of the examples: starts it, waits for the site
# to install itself with chyrp-install, loads the home page and the admin, and
# writes a post. The images must be built first, with docker/build.sh.
#
# Usage: docker/test.sh EXAMPLE [--upgrade-from IMAGE]
#
#   EXAMPLE         A folder in docker/examples: mariadb, mysql, postgres, sqlite or fpm-nginx.
#   --upgrade-from  Installs the site through install.php in the browser with
#                   IMAGE first, an image of an older Chyrp of the example's
#                   variant, then switches back and checks that chyrp-upgrade
#                   upgrades the site and keeps its post.

set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")"

example="${1:-}"
old_image=''
if [ "${2:-}" = '--upgrade-from' ]; then
	old_image="${3:?--upgrade-from needs an image}"
fi
[ -n "$example" ] && [ -f "examples/$example/compose.yaml" ] || { sed -n '2,13p' "$0" | sed 's/^# \{0,1\}//'; exit 1; }

url=http://localhost:8080
project="chyrp-test-$example"
work="$(mktemp -d)"
jar="$work/cookies"
cp -R "examples/$example/." "$work/"

export CHYRP_ADMIN_PASSWORD
CHYRP_ADMIN_PASSWORD="$(openssl rand -hex 16)"
if [ "$example" = 'postgres' ]; then
	printf '%s' "$(openssl rand -hex 16)" > "$work/db_password.txt"
	printf '%s' "$CHYRP_ADMIN_PASSWORD" > "$work/admin_password.txt"
	chmod 644 "$work/db_password.txt" "$work/admin_password.txt"
fi

compose() {
	docker compose --project-name "$project" --project-directory "$work" -f "$work/compose.yaml" "$@"
}

# The image the example's chyrp service runs: chyrp/chyrp or chyrp/chyrp:fpm.
image="$(grep -m1 '^chyrp' <<< "$(compose config --images)")"

# usage: in_chyrp COMMAND
in_chyrp() {
	compose exec -T chyrp sh -c "$1"
}

# usage: container_env NAME
container_env() {
	compose exec -T chyrp printenv "$1" || true
}

site_version() {
	in_chyrp "sed -n \"s/.*define('CHYRP_VERSION', '\\(.*\\)').*/\\1/p\" includes/common.php"
}

new_image=''
cleanup() {
	status=$?
	if [ $status -ne 0 ]; then
		compose logs --no-color || true
	fi
	compose down --volumes --remove-orphans > /dev/null 2>&1 || true
	if [ -n "$new_image" ]; then
		docker tag "$new_image" "$image"
	fi
	rm -rf "$work"
	exit $status
}
trap cleanup EXIT

fail() {
	echo "${GITHUB_ACTIONS:+::error::}$example: $1" >&2
	exit 1
}

# usage: wait_for_site [PATH]
wait_for_site() {
	for _ in $(seq 1 120); do
		if [ "$(curl -s -o /dev/null -w '%{http_code}' "$url${1:-/}")" = '200' ]; then
			return 0
		fi
		sleep 1
	done
	fail "${1:-/} didn't answer with 200 in 120 seconds."
}

# Installs the site through install.php's form, with the values the container
# would have installed it with, and a table prefix.
install_in_browser() {
	local adapter password page field fields=()
	adapter="$(sed -n 's/^ *CHYRP_DB_ADAPTER: *//p' <<< "$(compose config)" | tr -d '"')"
	# shellcheck disable=SC2016
	password="$(in_chyrp 'if [ -n "${CHYRP_DB_PASSWORD_FILE:-}" ]; then cat "$CHYRP_DB_PASSWORD_FILE"; else printf %s "${CHYRP_DB_PASSWORD:-}"; fi')"
	wait_for_site /install.php
	for field in "adapter=${adapter/mariadb/mysql}" "host=$(container_env CHYRP_DB_HOST)" \
	             "username=$(container_env CHYRP_DB_USER)" "password=$password" \
	             "database=$(container_env CHYRP_DB_NAME)" prefix=chyrp_ \
	             "name=$(container_env CHYRP_SITE_NAME)" description= timezone=UTC login=admin \
	             "password_1=$CHYRP_ADMIN_PASSWORD" "password_2=$CHYRP_ADMIN_PASSWORD" email=admin@example.com; do
		fields+=(--data-urlencode "$field")
	done
	page="$(curl -sf "$url/install.php" "${fields[@]}")" || fail "install.php didn't answer the form."
	grep -q 'successfully installed' <<< "$page" || fail "install.php in the browser didn't finish."
}

# usage: check_page PATH TEXT
check_page() {
	local body
	body="$(curl -sf -b "$jar" -c "$jar" "$url$1")" || fail "$1 didn't load."
	grep -qF -- "$2" <<< "$body" || fail "$1 doesn't show \"$2\"."
	if grep -qE '<b>(Fatal error|Warning|Notice)</b>|Uncaught ' <<< "$body"; then
		fail "$1 shows a PHP error."
	fi
}

log_in() {
	rm -f "$jar"
	curl -sf -b "$jar" -c "$jar" -o /dev/null "$url/?action=login" || fail "the login page didn't load."
	local status
	status="$(curl -s -b "$jar" -c "$jar" -o /dev/null -w '%{http_code}' "$url/?action=login" \
		--data-urlencode login=admin --data-urlencode "password=$CHYRP_ADMIN_PASSWORD" --data submit=1)"
	[ "$status" = '302' ] || fail "logging in as admin answered $status instead of 302."
}

# usage: write_post TITLE
write_post() {
	local hash status
	hash="$(curl -sf -b "$jar" -c "$jar" "$url/admin/?action=write_post" \
		| sed -n 's/.*name="hash" value="\([0-9a-f]*\)".*/\1/p' | head -1)"
	[ -n "$hash" ] || fail "the write page has no security hash."
	status="$(curl -s -b "$jar" -c "$jar" -o /dev/null -w '%{http_code}' "$url/admin/?action=add_post" \
		--data feather=text --data-urlencode "title=$1" --data-urlencode "body=Written by docker/test.sh." \
		--data "hash=$hash" --data status=public --data slug= --data trackbacks=)"
	[ "$status" = '302' ] || fail "writing a post answered $status instead of 302."
}

# usage: check_site TITLE
check_site() {
	wait_for_site
	check_page / 'My Chyrp site'
	log_in
	check_page /admin/ 'write_post'
	write_post "$1"
	check_page / "$1"
}

if [ -n "$old_image" ]; then
	# The older Chyrp may not install from the command line: install it in the browser.
	new_image="$(docker image inspect --format '{{.Id}}' "$image")"
	docker tag "$old_image" "$image"
	printf 'services:\n  chyrp:\n    environment:\n      CHYRP_DB_ADAPTER: ""\n' > "$work/browser.yaml"
	compose -f "$work/browser.yaml" up -d --quiet-pull
	install_in_browser
	check_site 'Before the upgrade'
	old_version="$(site_version)"
	docker tag "$new_image" "$image"
	new_image=''
	compose up -d
	check_site 'After the upgrade'
	check_page / 'Before the upgrade'
	logs="$(compose logs chyrp)"
	grep -qF "Updating the files of Chyrp $old_version" <<< "$logs" || fail "the files weren't updated."
	grep -q '| Done!$' <<< "$logs" || fail "chyrp-upgrade didn't finish."
	in_chyrp 'test ! -e .chyrp-upgrade' || fail "the upgrader didn't finish."
	[ "$(site_version)" != "$old_version" ] || fail "the site still runs Chyrp $old_version."
	echo "$example: upgraded from Chyrp $old_version to $(site_version)"
else
	compose up -d --quiet-pull
	check_site 'Hello from Docker'
	grep -qF "Chyrp is installed at $url." <<< "$(compose logs chyrp)" || fail "chyrp-install didn't say it installed Chyrp."
	compose restart chyrp > /dev/null
	wait_for_site
	check_page / 'Hello from Docker'
	status=0
	in_chyrp chyrp-install > /dev/null 2>&1 || status=$?
	[ "$status" = '3' ] || fail "chyrp-install on an installed site exited with $status instead of 3."
fi

in_chyrp 'test ! -e install.php' || fail "install.php is still there after installing."

echo "$example: OK"
