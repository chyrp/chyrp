#!/usr/bin/env bash
# Brings the image's variants up to date: copies the files in shared/ into each
# variant's folder (each folder is a build context of its own), and with a
# version, points the Dockerfiles at that release and its checksum.
#
# Usage: docker/update.sh [X.Y.Z]

set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")"

variants=(apache fpm)

if [ $# -gt 0 ]; then
	version="$1"
	[[ "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || { echo "usage: docker/update.sh [X.Y.Z]" >&2; exit 1; }
	# chyrp-install and chyrp-upgrade need the command line installer and upgrader of 2.23.
	[ "$(printf '%s\n' 2.23.0 "$version" | sort -V | head -1)" = 2.23.0 ] || { echo "The image needs Chyrp 2.23.0 or newer." >&2; exit 1; }
	sha256="$(curl -fsSL "https://github.com/chyrp/chyrp/releases/download/v$version/chyrp-$version.tar.gz.sha256" | cut -d' ' -f1)"
	[[ "$sha256" =~ ^[0-9a-f]{64}$ ]] || { echo "No checksum for Chyrp $version." >&2; exit 1; }
	for variant in "${variants[@]}"; do
		sed -i.bak -e "s/^ARG CHYRP_VERSION=.*/ARG CHYRP_VERSION=$version/" \
		           -e "s/^ARG CHYRP_SHA256=.*/ARG CHYRP_SHA256=$sha256/" "$variant/Dockerfile"
		rm "$variant/Dockerfile.bak"
	done
	echo "Chyrp $version, sha256 $sha256"
fi

for variant in "${variants[@]}"; do
	cp -p shared/* "$variant/"
done
