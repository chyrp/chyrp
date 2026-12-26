#!/usr/bin/env bash
# Smoke-tests the image with one of the examples: starts it, waits for the site
# to install itself, loads the home page and the admin, and writes a post.
# The images must be built and tagged first: chyrp (apache) and chyrp:fpm.
#
# Usage: docker/test.sh EXAMPLE [--upgrade-from IMAGE]
#
#   EXAMPLE         A folder in docker/examples: mariadb, mysql, postgres, sqlite or fpm-nginx.
#   --upgrade-from  Installs the site with IMAGE first, an image of an older
#                   Chyrp, then switches to chyrp and checks that it upgrades
#                   the site and keeps its post.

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

new_image=''
cleanup() {
	status=$?
	if [ $status -ne 0 ]; then
		compose logs --no-color || true
	fi
	compose down --volumes --remove-orphans > /dev/null 2>&1 || true
	if [ -n "$new_image" ]; then
		docker tag "$new_image" chyrp
	fi
	rm -rf "$work"
	exit $status
}
trap cleanup EXIT

fail() {
	echo "${GITHUB_ACTIONS:+::error::}$example: $1" >&2
	exit 1
}

wait_for_site() {
	for _ in $(seq 1 120); do
		if [ "$(curl -s -o /dev/null -w '%{http_code}' "$url/")" = '200' ]; then
			return 0
		fi
		sleep 1
	done
	fail "the site didn't answer with 200 in 120 seconds."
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
	if compose exec -T chyrp test -e install.php; then
		fail "install.php is still there after installing."
	fi
}

if [ -n "$old_image" ]; then
	new_image="$(docker image inspect --format '{{.Id}}' chyrp)"
	docker tag "$old_image" chyrp
	compose up -d --quiet-pull
	check_site 'Before the upgrade'
	old_version="$(compose exec -T chyrp printenv CHYRP_VERSION)"
	docker tag "$new_image" chyrp
	new_image=''
	compose up -d
	check_site 'After the upgrade'
	check_page / 'Before the upgrade'
	grep -qF "Updating the files of Chyrp $old_version" <<< "$(compose logs chyrp)" || fail "the files weren't updated."
	compose exec -T chyrp test ! -e .chyrp-upgrade || fail "the upgrader didn't finish."
	echo "$example: upgraded from Chyrp $old_version to $(compose exec -T chyrp printenv CHYRP_VERSION)"
else
	compose up -d --quiet-pull
	check_site 'Hello from Docker'
	compose restart chyrp > /dev/null
	wait_for_site
	check_page / 'Hello from Docker'
fi

echo "$example: OK"
