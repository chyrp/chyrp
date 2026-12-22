#!/usr/bin/env bash
#
# Builds a Chyrp release from the current commit.
#
#   tools/release.sh [--version X.Y.Z] [--out DIR] [--skip-install]
#
# Steps:
#   1. Check tools, a clean working tree, and the version (CHYRP_VERSION in
#      includes/common.php; --version must match it if given).
#   2. Install build dependencies (npm ci, composer install in tools/) unless --skip-install.
#   3. Rebuild the bundled libraries (npm run build, composer run build) and
#      fail if that changes anything: the committed output must be current.
#   4. Lint every PHP file.
#   5. Pack HEAD with `git archive` into chyrp-<version>.zip and .tar.gz
#      (developer files are excluded via .gitattributes export-ignore).
#   6. Unpack the archive and check it: required files present, developer
#      files and site config absent, zip and tarball identical, bundled PHP
#      packages load, DEBUG off.
#   7. Write SHA-256 checksums.
#
# It never tags, commits or pushes; tools/publish.sh does that.

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OUT="$ROOT/dist"
VERSION=""
SKIP_INSTALL=0
PHP_BIN="${PHP:-php}"

usage() { sed -n '2,24p' "$0" | sed 's/^# \{0,1\}//'; exit "${1:-0}"; }

while [ $# -gt 0 ]; do
    case "$1" in
        --version) VERSION="${2:?--version needs a value}"; shift 2 ;;
        --out) OUT="${2:?--out needs a directory}"; shift 2 ;;
        --skip-install) SKIP_INSTALL=1; shift ;;
        -h|--help) usage 0 ;;
        *) echo "Unknown option: $1" >&2; usage 1 ;;
    esac
done

step() { printf '\n\033[1m==> %s\033[0m\n' "$*"; }
ok()   { printf '    ok: %s\n' "$*"; }
die()  { printf '\n\033[31merror:\033[0m %s\n' "$*" >&2; exit 1; }

sha256() {
    if command -v shasum >/dev/null 2>&1; then shasum -a 256 "$@"; else sha256sum "$@"; fi
}

cd "$ROOT"

# --- 1. Preconditions --------------------------------------------------------
step "Checking prerequisites"
for tool in git node npm composer "$PHP_BIN" unzip tar; do
    command -v "$tool" >/dev/null 2>&1 || die "'$tool' is required but not installed."
done
command -v shasum >/dev/null 2>&1 || command -v sha256sum >/dev/null 2>&1 || die "shasum or sha256sum is required."
ok "git, node, npm, composer, php, unzip, tar"

[ -z "$(git status --porcelain)" ] || die "The working tree has uncommitted or untracked changes. Commit or stash them first:
$(git status --short)"
ok "working tree is clean"

CODE_VERSION="$(sed -n "s/.*define(.CHYRP_VERSION., *[\"']\([^\"']*\)[\"']).*/\1/p" includes/common.php)"
[ -n "$CODE_VERSION" ] || die "Couldn't read CHYRP_VERSION from includes/common.php."
if [ -n "$VERSION" ] && [ "$VERSION" != "$CODE_VERSION" ]; then
    die "--version $VERSION doesn't match CHYRP_VERSION ($CODE_VERSION) in includes/common.php. Update it and commit first."
fi
VERSION="$CODE_VERSION"
COMMIT="$(git rev-parse --short HEAD)"
NAME="chyrp-$VERSION"
ok "version $VERSION at commit $COMMIT ($(git rev-parse --abbrev-ref HEAD))"

if git rev-parse -q --verify "refs/tags/v$VERSION" >/dev/null; then
    if [ "$(git rev-parse "v$VERSION^{commit}")" != "$(git rev-parse HEAD)" ]; then
        die "Tag v$VERSION already exists on a different commit. Bump CHYRP_VERSION for a new release."
    fi
    ok "tag v$VERSION points at this commit"
fi

# --- 2. Dependencies ---------------------------------------------------------
if [ "$SKIP_INSTALL" -eq 0 ]; then
    step "Installing build dependencies"
    npm ci --ignore-scripts --no-audit --no-fund
    composer install --working-dir=tools --no-dev --no-scripts --no-plugins --no-interaction
else
    step "Skipping dependency install (--skip-install)"
    [ -d node_modules ] || die "node_modules/ is missing; run without --skip-install."
    [ -d tools/vendor ] || die "tools/vendor/ is missing; run without --skip-install."
fi

# --- 3. Build and check the committed output is current ----------------------
step "Rebuilding bundled libraries"
npm run build --silent
composer run build --no-interaction

if [ -n "$(git status --porcelain)" ]; then
    git status --short
    die "The rebuild changed committed files (listed above). Commit the rebuilt output, then run the release again."
fi
ok "committed build output matches a fresh build"

# --- 4. Lint -----------------------------------------------------------------
step "Linting PHP files with $("$PHP_BIN" -r 'echo PHP_VERSION;')"
LINT_LOG="$(mktemp)"
if ! git ls-files -z '*.php' | xargs -0 -n 1 -P 4 "$PHP_BIN" -d error_reporting=E_ALL\&~E_DEPRECATED -d display_errors=stderr -l >"$LINT_LOG" 2>&1; then
    grep -vE '^No syntax errors' "$LINT_LOG" >&2 || true
    rm -f "$LINT_LOG"
    die "PHP lint failed."
fi
ok "$(grep -c '^No syntax errors' "$LINT_LOG") files"
rm -f "$LINT_LOG"

# --- 5. Pack -----------------------------------------------------------------
step "Packing $NAME"
mkdir -p "$OUT"
ZIP="$OUT/$NAME.zip"
TGZ="$OUT/$NAME.tar.gz"
rm -f "$ZIP" "$TGZ" "$ZIP.sha256" "$TGZ.sha256"
git archive --format=zip --prefix=chyrp/ -o "$ZIP" HEAD
git archive --format=tar.gz --prefix=chyrp/ -o "$TGZ" HEAD
ok "$(basename "$ZIP"), $(basename "$TGZ")"

# --- 6. Check the package ----------------------------------------------------
step "Checking the package"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT
tar -xzf "$TGZ" -C "$WORK"
PKG="$WORK/chyrp"

for required in index.php install.php upgrade.php COPYING composer.json composer.lock includes/common.php \
                includes/lib/jquery.js includes/lib/plugins.js includes/lib/pico.css includes/lib/tiptap/editor.min.js modules/theme_editor/lib/codemirror/editor.min.js \
                includes/lib/LICENSES.txt modules/comments/lib/LICENSES.txt includes/lib/packages/autoload.php admin/index.php themes/stardust uploads/.gitignore uploads/.htaccess includes/caches/.htaccess; do
    [ -e "$PKG/$required" ] || die "Package is missing $required."
done
ok "required files present"

for excluded in .ddev .tx .vscode tools node_modules vendor package.json \
                .gitignore .gitattributes includes/config.yaml.php CLAUDE.md tester.rb; do
    [ ! -e "$PKG/$excluded" ] || die "Package contains $excluded, which shouldn't ship."
done
ok "developer files and site config left out"

diff <(unzip -Z1 "$ZIP" | grep -v '/$' | sort) <(tar -tzf "$TGZ" | grep -v '/$' | sort) >/dev/null \
    || die "The zip and the tarball contain different files."
ok "zip and tarball contain the same $(tar -tzf "$TGZ" | grep -vc '/$') files"

"$PHP_BIN" -r '
    require $argv[1]."/includes/lib/packages/autoload.php";
    foreach (["Michelf\\MarkdownExtra", "Michelf\\SmartyPantsTypographer", "Netcarver\\Textile\\Parser"] as $class)
        if (!class_exists($class)) { fwrite(STDERR, "missing $class\n"); exit(1); }
    if (\Michelf\MarkdownExtra::defaultTransform("*ok*") !== "<p><em>ok</em></p>\n") exit(1);
' "$PKG" || die "Bundled PHP packages don't load from the package."
ok "bundled PHP packages load"

DEBUG_VALUE="$(cd "$WORK" && env -u CHYRP_DEBUG "$PHP_BIN" -d error_reporting=0 -r '
    $_SERVER["SCRIPT_NAME"] = "/index.php";
    register_shutdown_function(function() { while (ob_get_level()) ob_end_clean(); echo "\nDEBUG=", json_encode(DEBUG); });
    require $argv[1]."/includes/common.php";
' "$PKG" 2>/dev/null | sed -n 's/^DEBUG=//p' || true)"
[ "$DEBUG_VALUE" = "false" ] || die "DEBUG is ${DEBUG_VALUE:-not defined} in the package's includes/common.php; releases ship with it off."
ok "DEBUG is off"

# --- 7. Checksums ------------------------------------------------------------
step "Writing checksums"
(cd "$OUT" && sha256 "$NAME.zip" > "$NAME.zip.sha256" && sha256 "$NAME.tar.gz" > "$NAME.tar.gz.sha256")
ok "$(basename "$ZIP").sha256, $(basename "$TGZ").sha256"

step "Done: Chyrp $VERSION ($COMMIT)"
for file in "$ZIP" "$TGZ"; do
    printf '    %-28s %8s  sha256 %s\n' "$(basename "$file")" "$(du -h "$file" | cut -f1)" "$(cut -d' ' -f1 "$file.sha256")"
done
cat <<EOF

To publish it on GitHub (tag, push the tag, create the release): tools/publish.sh
EOF
