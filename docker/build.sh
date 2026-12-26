#!/usr/bin/env bash
# Builds both variants of the image under the names they have on Docker Hub:
# the apache variant as chyrp/chyrp and the fpm variant as chyrp/chyrp:fpm.
#
# Usage: docker/build.sh [--checkout | --release X.Y.Z] [--tag-suffix SUFFIX]
#
#   (nothing)     Chyrp from the release the Dockerfiles name.
#   --checkout    Chyrp from this checkout's HEAD, with the files a release
#                 archive would have, to test code that isn't released yet.
#   --release     Chyrp from another release.
#   --tag-suffix  Tags chyrp/chyrp:SUFFIX and chyrp/chyrp:fpm-SUFFIX instead.

set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")"

usage() { sed -n '2,13p' "$0" | sed 's/^# \{0,1\}//' >&2; exit 1; }

args=()
suffix=''
while [ $# -gt 0 ]; do
	case "$1" in
		--checkout)
			checkout="$(mktemp -d)"
			trap 'rm -rf "$checkout"' EXIT
			git -C .. archive HEAD | tar -x -C "$checkout"
			args+=(--build-arg CHYRP_SOURCE=checkout --build-context "chyrp-checkout=$checkout")
			shift
			;;
		--release)
			version="${2:-}"
			[[ "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || usage
			sha256="$(curl -fsSL "https://github.com/chyrp/chyrp/releases/download/v$version/chyrp-$version.tar.gz.sha256" | cut -d' ' -f1)"
			[[ "$sha256" =~ ^[0-9a-f]{64}$ ]] || { echo "No checksum for Chyrp $version." >&2; exit 1; }
			args+=(--build-arg "CHYRP_VERSION=$version" --build-arg "CHYRP_SHA256=$sha256")
			shift 2
			;;
		--tag-suffix)
			suffix="${2:?--tag-suffix needs a suffix}"
			shift 2
			;;
		*)
			usage
			;;
	esac
done

docker build --pull ${args[@]+"${args[@]}"} -t "chyrp/chyrp${suffix:+:$suffix}" apache
docker build --pull ${args[@]+"${args[@]}"} -t "chyrp/chyrp:fpm${suffix:+-$suffix}" fpm
