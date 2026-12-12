#!/usr/bin/env bash
#
# Publishes a Chyrp release on GitHub from the current commit.
#
#   tools/publish.sh [--draft] [--prerelease] [--notes FILE] [--remote NAME] [--dry-run] [--yes]
#
# Steps:
#   1. Check gh is logged in, the working tree is clean, the commit is already
#      on the remote, and neither the tag nor a GitHub release for this version
#      exists yet (a tag on this same commit is fine, so a failed run can be resumed).
#   2. Build and verify the archives with tools/release.sh.
#   3. Write release notes to dist/RELEASE-NOTES-v<version>.md (commits since the
#      previous tag, plus checksums), unless --notes gives a file.
#   4. Show a summary and ask you to type the version to confirm (--yes skips this).
#   5. Create the annotated tag v<version>, push it, and create the GitHub release
#      with the archives and checksums attached.
#
# Options:
#   --draft        Create the release as a draft (publish it later on GitHub).
#   --prerelease   Mark the release as a pre-release.
#   --notes FILE   Use FILE (Markdown) as the release notes.
#   --remote NAME  Git remote to publish to (default: origin).
#   --dry-run      Do steps 1-3 and show the summary, but publish nothing.
#   --yes          Don't ask for confirmation (for CI).

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
REMOTE="origin"
NOTES=""
DRAFT=0
PRERELEASE=0
DRY_RUN=0
YES=0

usage() { sed -n '2,25p' "$0" | sed 's/^# \{0,1\}//'; exit "${1:-0}"; }

while [ $# -gt 0 ]; do
    case "$1" in
        --draft) DRAFT=1; shift ;;
        --prerelease) PRERELEASE=1; shift ;;
        --notes) NOTES="${2:?--notes needs a file}"; shift 2 ;;
        --remote) REMOTE="${2:?--remote needs a name}"; shift 2 ;;
        --dry-run) DRY_RUN=1; shift ;;
        --yes|-y) YES=1; shift ;;
        -h|--help) usage 0 ;;
        *) echo "Unknown option: $1" >&2; usage 1 ;;
    esac
done

step() { printf '\n\033[1m==> %s\033[0m\n' "$*"; }
ok()   { printf '    ok: %s\n' "$*"; }
die()  { printf '\n\033[31merror:\033[0m %s\n' "$*" >&2; exit 1; }

cd "$ROOT"

# --- 1. Preconditions --------------------------------------------------------
step "Checking prerequisites"
for tool in git gh; do
    command -v "$tool" >/dev/null 2>&1 || die "'$tool' is required but not installed."
done
gh auth status >/dev/null 2>&1 || die "gh isn't logged in. Run: gh auth login"
[ -z "$NOTES" ] || [ -f "$NOTES" ] || die "Notes file not found: $NOTES"

REMOTE_URL="$(git remote get-url "$REMOTE" 2>/dev/null)" || die "No git remote named '$REMOTE'."
REPO="$(printf '%s' "$REMOTE_URL" | sed -E 's#^(git@|ssh://git@|https://)github\.com[:/]##; s#\.git$##')"
[[ "$REPO" =~ ^[A-Za-z0-9._-]+/[A-Za-z0-9._-]+$ ]] || die "Remote '$REMOTE' ($REMOTE_URL) is not a GitHub repository."
ok "publishing to github.com/$REPO (remote '$REMOTE')"

[ -z "$(git status --porcelain)" ] || die "The working tree has uncommitted or untracked changes:
$(git status --short)"

VERSION="$(sed -n 's/.*define(.CHYRP_VERSION., *"\([^"]*\)").*/\1/p' includes/common.php)"
[ -n "$VERSION" ] || die "Couldn't read CHYRP_VERSION from includes/common.php."
TAG="v$VERSION"
COMMIT="$(git rev-parse HEAD)"
SHORT="$(git rev-parse --short HEAD)"
ok "version $VERSION, commit $SHORT"

git fetch --quiet "$REMOTE"
BRANCHES="$(git branch -r --contains HEAD --format='%(refname:short)' | grep "^$REMOTE/" || true)"
[ -n "$BRANCHES" ] || die "Commit $SHORT isn't on '$REMOTE' yet. Push it first, so the tag points at a published commit."
ok "commit is on $(echo "$BRANCHES" | tr '\n' ' ')"

if git rev-parse -q --verify "refs/tags/$TAG" >/dev/null; then
    [ "$(git rev-parse "$TAG^{commit}")" = "$COMMIT" ] \
        || die "Local tag $TAG points at another commit. Bump CHYRP_VERSION for a new release."
fi
REMOTE_TAG="$(git ls-remote --tags "$REMOTE" "refs/tags/$TAG^{}" "refs/tags/$TAG" | awk '{print $1}' | tail -1)"
if [ -n "$REMOTE_TAG" ]; then
    [ "$REMOTE_TAG" = "$COMMIT" ] || die "Tag $TAG already exists on '$REMOTE' at another commit."
    ok "tag $TAG is already on '$REMOTE' at this commit (resuming)"
else
    ok "tag $TAG is new"
fi

if gh release view "$TAG" --repo "$REPO" >/dev/null 2>&1; then
    die "A GitHub release for $TAG already exists: $(gh release view "$TAG" --repo "$REPO" --json url --jq .url)"
fi
ok "no GitHub release for $TAG yet"

# --- 2. Build ----------------------------------------------------------------
step "Building the release archives"
"$ROOT/tools/release.sh" --version "$VERSION" --out "$ROOT/dist"
ASSETS=("dist/chyrp-$VERSION.zip" "dist/chyrp-$VERSION.zip.sha256"
        "dist/chyrp-$VERSION.tar.gz" "dist/chyrp-$VERSION.tar.gz.sha256")
for asset in "${ASSETS[@]}"; do
    [ -f "$asset" ] || die "Missing $asset after the build."
done

# --- 3. Release notes --------------------------------------------------------
step "Release notes"
if [ -z "$NOTES" ]; then
    NOTES="dist/RELEASE-NOTES-$TAG.md"
    PREVIOUS="$(git describe --tags --abbrev=0 "$COMMIT^" 2>/dev/null || true)"
    {
        if [ -n "$PREVIOUS" ]; then
            echo "## Changes since $PREVIOUS"
            echo
            git log --no-merges --format='- %s (%h)' "$PREVIOUS..$COMMIT"
        else
            echo "## Changes"
            echo
            git log --no-merges --format='- %s (%h)' "$COMMIT"
        fi
        echo
        echo "## Checksums (SHA-256)"
        echo
        echo '```'
        cat "dist/chyrp-$VERSION.zip.sha256" "dist/chyrp-$VERSION.tar.gz.sha256"
        echo '```'
    } > "$NOTES"
    ok "wrote $NOTES ($(grep -c '^- ' "$NOTES") changes${PREVIOUS:+ since $PREVIOUS}); edit it and pass --notes to use your own"
else
    ok "using $NOTES"
fi

# --- 4. Confirm --------------------------------------------------------------
KIND="release"
[ "$PRERELEASE" -eq 1 ] && KIND="pre-release"
[ "$DRAFT" -eq 1 ] && KIND="draft $KIND"

step "Summary"
cat <<EOF
    Repository:  github.com/$REPO
    Release:     Chyrp $VERSION ($KIND)
    Tag:         $TAG -> $SHORT  $(git log -1 --format=%s "$COMMIT")
    Notes:       $NOTES
    Assets:
EOF
for asset in "${ASSETS[@]}"; do
    printf '      %-36s %s\n' "$(basename "$asset")" "$(du -h "$asset" | cut -f1)"
done

if [ "$DRY_RUN" -eq 1 ]; then
    printf '\nDry run: nothing was tagged, pushed or published.\n'
    exit 0
fi

if [ "$YES" -eq 0 ]; then
    [ -t 0 ] || die "No terminal to confirm on; pass --yes to publish non-interactively."
    printf '\nThis tags %s, pushes the tag to %s and creates a public %s on GitHub.\n' "$TAG" "$REMOTE" "$KIND"
    read -r -p "Type the version ($VERSION) to publish: " answer
    [ "$answer" = "$VERSION" ] || die "Not confirmed; nothing was published."
fi

# --- 5. Publish --------------------------------------------------------------
step "Publishing"
if ! git rev-parse -q --verify "refs/tags/$TAG" >/dev/null; then
    git tag -a "$TAG" "$COMMIT" -m "Chyrp $VERSION"
    ok "created tag $TAG"
fi
if [ -z "$REMOTE_TAG" ]; then
    git push "$REMOTE" "refs/tags/$TAG"
    ok "pushed tag $TAG to $REMOTE"
fi

FLAGS=(--repo "$REPO" --title "Chyrp $VERSION" --notes-file "$NOTES" --verify-tag)
[ "$DRAFT" -eq 1 ] && FLAGS+=(--draft)
[ "$PRERELEASE" -eq 1 ] && FLAGS+=(--prerelease)
if ! URL="$(gh release create "$TAG" "${ASSETS[@]}" "${FLAGS[@]}")"; then
    die "Creating the GitHub release failed. The tag is pushed; fix the problem and run this script again to finish."
fi

step "Published Chyrp $VERSION"
echo "    $URL"
