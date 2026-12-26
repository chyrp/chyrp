#!/usr/bin/env bash
set -Eeuo pipefail

source=/usr/src/chyrp

# usage: file_env VAR
#    ie: file_env 'CHYRP_DB_PASSWORD'
# Reads VAR from the file named in VAR_FILE, for Docker secrets.
file_env() {
	local var="$1"
	local file_var="${var}_FILE"
	if [ -n "${!var:-}" ] && [ -n "${!file_var:-}" ]; then
		printf >&2 'error: both %s and %s are set, but only one of them may be\n' "$var" "$file_var"
		exit 1
	fi
	if [ -n "${!file_var:-}" ]; then
		export "$var"="$(< "${!file_var}")"
	fi
	unset "$file_var"
}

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

	# Runs a command as the user that owns the site's files.
	as_owner() {
		if [ "$uid" = '0' ]; then
			setpriv --reuid="$user" --regid="$group" --clear-groups -- "$@"
		else
			"$@"
		fi
	}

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

	file_env 'CHYRP_DB_PASSWORD'
	file_env 'CHYRP_ADMIN_PASSWORD'

	if [ "${CHYRP_DB_TYPE:-}" = 'sqlite' ] && [ "$uid" = '0' ]; then
		sqlite_dir="$(dirname "${CHYRP_DB_NAME:-/var/www/db/chyrp.db}")"
		mkdir -p "$sqlite_dir"
		chown "$user:$group" "$sqlite_dir"
	fi

	if [ ! -e includes/config.yaml.php ]; then
		rm -f .chyrp-upgrade
		if [ -n "${CHYRP_DB_TYPE:-}" ]; then
			as_owner chyrp-install
		else
			echo >&2 "Chyrp isn't installed yet: open /install.php in your browser, or set CHYRP_DB_TYPE and the other CHYRP_ variables to install it on start."
		fi
	elif [ -e .chyrp-upgrade ]; then
		case "${CHYRP_AUTO_UPGRADE:-true}" in
			false|no|0)
				echo >&2 "The files are new, but the upgrader hasn't run. Run it with: docker exec -u $user <container> chyrp-upgrade"
				;;
			*)
				as_owner chyrp-upgrade
				;;
		esac
	fi

	if [ -e includes/config.yaml.php ]; then
		rm -f install.php
	fi
fi

exec "$@"
