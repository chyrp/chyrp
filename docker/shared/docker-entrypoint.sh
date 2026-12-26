#!/usr/bin/env bash
set -Eeuo pipefail

source=/usr/src/chyrp

# usage: chyrp_version DIR
chyrp_version() {
	sed -n "s/.*define(.CHYRP_VERSION., *[\"']\([^\"']*\)[\"']).*/\1/p" "$1/includes/common.php"
}

# usage: version_compare A B
# Prints -1, 0 or 1, as PHP's version_compare() does.
version_compare() {
	# shellcheck disable=SC2016
	php -r 'echo version_compare($argv[1], $argv[2]);' "$1" "$2"
}

if [[ "$1" == apache2* ]] || [[ "$1" == php-fpm* ]]; then
	uid="$(id -u)"
	gid="$(id -g)"
	if [ "$uid" = '0' ]; then
		case "$1" in
			apache2*)
				user="${APACHE_RUN_USER:-www-data}"
				group="${APACHE_RUN_GROUP:-www-data}"
				# '#1000' is a valid user or group for Apache.
				user="${user#'#'}"
				group="${group#'#'}"
				;;
			*)
				user='www-data'
				group='www-data'
				;;
		esac
	else
		user="$uid"
		group="$gid"
	fi

	copy_source() {
		local source_args=(--create --file - --directory "$source" --one-file-system)
		local target_args=(--extract --file -)
		if [ "$uid" = '0' ]; then
			source_args+=(--owner "$user" --group "$group")
		else
			target_args+=(--no-overwrite-dir)
		fi
		tar "${source_args[@]}" . | tar "${target_args[@]}"
	}

	# Deletes the files that the site's version of Chyrp had and the image's doesn't.
	remove_old_files() {
		[ -s .chyrp-files ] || return 0
		local file
		LC_ALL=C comm -23 <(LC_ALL=C sort .chyrp-files) "$source/.chyrp-files" | while IFS= read -r file; do
			if [ -f "$file" ] && [ ! -L "$file" ]; then
				rm -f -- "$file"
				rmdir -p --ignore-fail-on-non-empty -- "$(dirname "$file")" 2> /dev/null || true
			fi
		done
	}

	image_version="$(chyrp_version "$source")"

	if [ ! -e includes/common.php ]; then
		if [ -n "$(ls -A)" ]; then
			echo >&2 "warning: $PWD is not empty but holds no Chyrp; copying Chyrp $image_version into it anyway"
		fi
		copy_source
		echo >&2 "Chyrp $image_version has been copied to $PWD"
	else
		site_version="$(chyrp_version .)"
		case "$(version_compare "$site_version" "$image_version")" in
			-1)
				echo >&2 "Updating the files of Chyrp $site_version to $image_version"
				touch .chyrp-upgrade
				remove_old_files
				copy_source
				;;
			1)
				echo >&2 "error: the site in $PWD runs Chyrp $site_version, which is newer than this image's $image_version."
				echo >&2 "       Use an image of Chyrp $site_version or newer."
				exit 1
				;;
		esac
	fi

	if [ "$(tr '[:upper:]' '[:lower:]' <<< "${CHYRP_DB_ADAPTER:-}")" = 'sqlite' ] && [ "$uid" = '0' ]; then
		sqlite_dir="$(dirname "${CHYRP_DB_NAME:-/var/www/db/chyrp.db}")"
		mkdir -p "$sqlite_dir"
		chown "$user:$group" "$sqlite_dir"
	fi

	if [ ! -e includes/config.yaml.php ]; then
		rm -f .chyrp-upgrade
		if [ -n "${CHYRP_DB_ADAPTER:-}" ]; then
			status=0
			chyrp-install || status=$?
			case "$status" in
				0) ;;
				3) echo >&2 'Chyrp is installed already.' ;;
				*) exit "$status" ;;
			esac
		else
			echo >&2 "Chyrp isn't installed yet: open /install.php in your browser, or set CHYRP_DB_ADAPTER and the other CHYRP_ variables to install it on start."
		fi
	elif [ -e .chyrp-upgrade ]; then
		case "${CHYRP_AUTO_UPGRADE:-true}" in
			false|no|0)
				echo >&2 "The files are new, but the upgrader hasn't run. Run it with: docker exec <container> chyrp-upgrade"
				;;
			*)
				chyrp-upgrade
				;;
		esac
	fi

	if [ -e includes/config.yaml.php ]; then
		rm -f install.php
	fi
fi

exec "$@"
