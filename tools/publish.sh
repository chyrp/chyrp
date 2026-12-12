#!/usr/bin/env bash
#
# Releases Chyrp: bumps the version, commits, builds, tags, pushes and
# publishes the GitHub release, in one command.
#
#   tools/publish.sh [VERSION | major | minor | patch] [options]
#   composer publish -- minor --branch develop
#
# Without a version, the current CHYRP_VERSION is released as it is.
#
# Steps:
#   1. Check gh is logged in, the working tree is clean, the remote branch can
#      be fast-forwarded to this commit, and the tag and release don't exist yet.
#   2. In a temporary git worktree (your checkout isn't touched until step 6):
#      set CHYRP_VERSION in includes/common.php, rename a "## Unreleased"
#      section of CHANGELOG.md to "## X.Y.Z — date", regenerate the translation
#      templates, and commit as "Chyrp X.Y.Z".
#   3. Build and verify the archives with tools/release.sh.
#   4. Write the release notes: the CHANGELOG.md section for this version, then
#      the list of commits since the previous release, then the checksums.
#   5. Show a summary and ask you to type the version (--yes skips this).
#   6. Fast-forward your branch to the release commit, push it, create and push
#      the tag vX.Y.Z, and create the GitHub release with the archives attached.
#
# Options:
#   --branch NAME  Remote branch to push the release commit to
#                  (default: the current branch's upstream).
#   --remote NAME  Git remote (default: origin).
#   --draft        Create the GitHub release as a draft.
#   --prerelease   Mark it as a pre-release.
#   --notes FILE   Use FILE (Markdown) as the release notes instead.
#   --dry-run      Do steps 1-4 and show the summary, then discard everything.
#   --yes          Don't ask for confirmation (for CI).
#
# If a run fails after the tag was pushed, run it again (without a version)
# to finish: it builds from the tagged commit and creates the release.

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
REMOTE="origin"
BRANCH=""
REQUESTED=""
NOTES=""
DRAFT=0
PRERELEASE=0
DRY_RUN=0
YES=0

usage() { sed -n '2,38p' "$0" | sed 's/^# \{0,1\}//'; exit "${1:-0}"; }

while [ $# -gt 0 ]; do
    case "$1" in
        --branch) BRANCH="${2:?--branch needs a name}"; shift 2 ;;
        --remote) REMOTE="${2:?--remote needs a name}"; shift 2 ;;
        --notes) NOTES="${2:?--notes needs a file}"; shift 2 ;;
        --draft) DRAFT=1; shift ;;
        --prerelease) PRERELEASE=1; shift ;;
        --dry-run) DRY_RUN=1; shift ;;
        --yes|-y) YES=1; shift ;;
        -h|--help) usage 0 ;;
        -*) echo "Unknown option: $1" >&2; usage 1 ;;
        *) [ -z "$REQUESTED" ] || { echo "Only one version can be given." >&2; exit 1; }
           REQUESTED="$1"; shift ;;
    esac
done

step() { printf '\n\033[1m==> %s\033[0m\n' "$*"; }
ok()   { printf '    ok: %s\n' "$*"; }
die()  { printf '\n\033[31merror:\033[0m %s\n' "$*" >&2; exit 1; }

version_of() {   # CHYRP_VERSION in the given checkout
    sed -n 's/.*define(.CHYRP_VERSION., *"\([^"]*\)").*/\1/p' "$1/includes/common.php"
}
newer() {        # is $1 a higher version than $2?
    php -r 'exit(version_compare($argv[1], $argv[2], ">") ? 0 : 1);' "$1" "$2"
}

if [ -n "$NOTES" ]; then   # resolve relative to where the command was run
    [ -f "$NOTES" ] || die "Notes file not found: $NOTES"
    NOTES="$(cd "$(dirname "$NOTES")" && pwd)/$(basename "$NOTES")"
fi

cd "$ROOT"

# --- 1. Preconditions --------------------------------------------------------
step "Checking prerequisites"
for tool in git gh php; do
    command -v "$tool" >/dev/null 2>&1 || die "'$tool' is required but not installed."
done
gh auth status >/dev/null 2>&1 || die "gh isn't logged in. Run: gh auth login"

REMOTE_URL="$(git remote get-url "$REMOTE" 2>/dev/null)" || die "No git remote named '$REMOTE'."
REPO="$(printf '%s' "$REMOTE_URL" | sed -E 's#^(git@|ssh://git@|https://)github\.com[:/]##; s#\.git$##')"
[[ "$REPO" =~ ^[A-Za-z0-9._-]+/[A-Za-z0-9._-]+$ ]] || die "Remote '$REMOTE' ($REMOTE_URL) is not a GitHub repository."

[ -z "$(git status --porcelain)" ] || die "The working tree has uncommitted or untracked changes:
$(git status --short)"
LOCAL_BRANCH="$(git symbolic-ref --quiet --short HEAD)" || die "Check out a branch first (HEAD is detached)."

if [ -z "$BRANCH" ]; then
    UPSTREAM="$(git rev-parse --abbrev-ref --symbolic-full-name '@{upstream}' 2>/dev/null || true)"
    [ -n "$UPSTREAM" ] || die "'$LOCAL_BRANCH' has no upstream branch; pass --branch NAME (the remote branch to release from)."
    BRANCH="${UPSTREAM#"$REMOTE"/}"
fi
ok "releasing from $LOCAL_BRANCH to github.com/$REPO, branch $BRANCH"

git fetch --quiet "$REMOTE"
REMOTE_HEAD="$(git rev-parse -q --verify "refs/remotes/$REMOTE/$BRANCH" || true)"
[ -n "$REMOTE_HEAD" ] || die "Branch '$BRANCH' doesn't exist on '$REMOTE'."
git merge-base --is-ancestor "$REMOTE_HEAD" HEAD \
    || die "$REMOTE/$BRANCH has commits that aren't in $LOCAL_BRANCH. Pull or rebase first."
ok "$REMOTE/$BRANCH can be fast-forwarded"

CURRENT="$(version_of "$ROOT")"
[ -n "$CURRENT" ] || die "Couldn't read CHYRP_VERSION from includes/common.php."

# Resuming: the tag for the current version is on the remote but has no release yet.
RESUME_COMMIT=""
REMOTE_TAG="$(git ls-remote --tags "$REMOTE" "refs/tags/v$CURRENT" "refs/tags/v$CURRENT^{}" | awk '{print $1}' | tail -1)"
if [ -n "$REMOTE_TAG" ] && [ -z "$REQUESTED" ] && ! gh release view "v$CURRENT" --repo "$REPO" >/dev/null 2>&1; then
    git cat-file -e "$REMOTE_TAG^{commit}" 2>/dev/null || git fetch --quiet "$REMOTE" "refs/tags/v$CURRENT:refs/tags/v$CURRENT"
    RESUME_COMMIT="$REMOTE_TAG"
fi

case "$REQUESTED" in
    "") VERSION="$CURRENT" ;;
    major|minor|patch)
        IFS=. read -r MAJOR MINOR PATCH <<< "${CURRENT%%-*}"
        case "$REQUESTED" in
            major) VERSION="$((MAJOR + 1)).0.0" ;;
            minor) VERSION="$MAJOR.$((MINOR + 1)).0" ;;
            patch) VERSION="$MAJOR.$MINOR.$((PATCH + 1))" ;;
        esac ;;
    *) VERSION="${REQUESTED#v}" ;;
esac
[[ "$VERSION" =~ ^[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.]+)?$ ]] || die "'$VERSION' isn't a version like 2.7.0 (or major, minor, patch)."
if [ "$VERSION" != "$CURRENT" ]; then
    newer "$VERSION" "$CURRENT" || die "$VERSION isn't newer than the current version $CURRENT."
fi
TAG="v$VERSION"

if [ -n "$RESUME_COMMIT" ]; then
    ok "resuming $TAG: the tag is on $REMOTE at $(git rev-parse --short "$RESUME_COMMIT") but has no release yet"
else
    if git rev-parse -q --verify "refs/tags/$TAG" >/dev/null; then
        die "Tag $TAG already exists locally. Choose a newer version."
    fi
    [ -z "$(git ls-remote --tags "$REMOTE" "refs/tags/$TAG")" ] || die "Tag $TAG already exists on '$REMOTE'."
    ok "version $CURRENT -> $VERSION; tag $TAG is new"
fi
if gh release view "$TAG" --repo "$REPO" >/dev/null 2>&1; then
    die "A GitHub release for $TAG already exists: $(gh release view "$TAG" --repo "$REPO" --json url --jq .url)"
fi
ok "no GitHub release for $TAG yet"

# --- 2. Prepare the release commit in a temporary worktree --------------------
step "Preparing the release commit"
WORK="$(mktemp -d)"
TREE="$WORK/chyrp"
cleanup() {
    git -C "$ROOT" worktree remove --force "$TREE" >/dev/null 2>&1 || true
    rm -rf "$WORK"
}
trap cleanup EXIT

BASE="${RESUME_COMMIT:-$(git rev-parse HEAD)}"
git worktree add --quiet --detach "$TREE" "$BASE"

CHANGELOG_SECTION=0
if [ -z "$RESUME_COMMIT" ] && [ "$VERSION" != "$CURRENT" ]; then
    sed -i.bak -e "s/^\(     \*     v\)[0-9][^ ]*$/\1$VERSION/" \
               -e "s/^\(    define('CHYRP_VERSION', \"\)[^\"]*\(\");\)$/\1$VERSION\2/" "$TREE/includes/common.php"
    rm -f "$TREE/includes/common.php.bak"
    [ "$(version_of "$TREE")" = "$VERSION" ] || die "Couldn't update CHYRP_VERSION in includes/common.php."
    ok "CHYRP_VERSION = $VERSION"

    if grep -qE '^## Unreleased' "$TREE/CHANGELOG.md" 2>/dev/null; then
        sed -i.bak -E "s/^## Unreleased.*$/## $VERSION — $(date +%Y-%m-%d)/" "$TREE/CHANGELOG.md"
        rm -f "$TREE/CHANGELOG.md.bak"
        ok "CHANGELOG.md: \"## Unreleased\" is now \"## $VERSION — $(date +%Y-%m-%d)\""
    fi

    php "$TREE/tools/gettext.php" --all >/dev/null
    ok "translation templates regenerated"

    git -C "$TREE" add -A
    git -C "$TREE" commit --quiet -m "Chyrp $VERSION"
    ok "committed \"Chyrp $VERSION\""
else
    ok "releasing $(git rev-parse --short "$BASE") as it is"
fi
RELEASE_COMMIT="$(git -C "$TREE" rev-parse HEAD)"
SHORT="$(git rev-parse --short "$RELEASE_COMMIT")"
grep -qE "^## $VERSION( |$)" "$TREE/CHANGELOG.md" 2>/dev/null && CHANGELOG_SECTION=1

# --- 3. Build ----------------------------------------------------------------
step "Building the release archives"
mkdir -p "$ROOT/dist"
"$TREE/tools/release.sh" --version "$VERSION" --out "$ROOT/dist"
ASSETS=("$ROOT/dist/chyrp-$VERSION.zip" "$ROOT/dist/chyrp-$VERSION.zip.sha256"
        "$ROOT/dist/chyrp-$VERSION.tar.gz" "$ROOT/dist/chyrp-$VERSION.tar.gz.sha256")
for asset in "${ASSETS[@]}"; do
    [ -f "$asset" ] || die "Missing $asset after the build."
done

# --- 4. Release notes --------------------------------------------------------
step "Release notes"
if [ -z "$NOTES" ]; then
    NOTES="$ROOT/dist/RELEASE-NOTES-$TAG.md"
    PREVIOUS="$(git describe --tags --abbrev=0 --exclude "$TAG" "$RELEASE_COMMIT^" 2>/dev/null || true)"
    {
        if [ "$CHANGELOG_SECTION" -eq 1 ]; then
            awk -v v="$VERSION" '$0 ~ "^## "v"( |$)" {f=1; next} /^## /{f=0} f' "$TREE/CHANGELOG.md" \
                | sed -e '/./,$!d' -e :a -e '/^\n*$/{$d;N;ba' -e '}'   # trim blank lines at both ends
            echo
            echo "<details><summary>All changes${PREVIOUS:+ since ${PREVIOUS#v}}</summary>"
            echo
            git log --no-merges --format='- %s (%h)' "${PREVIOUS:+$PREVIOUS..}$RELEASE_COMMIT"
            echo
            echo "</details>"
        else
            echo "### Changes${PREVIOUS:+ since ${PREVIOUS#v}}"
            echo
            git log --no-merges --format='- %s (%h)' "${PREVIOUS:+$PREVIOUS..}$RELEASE_COMMIT"
        fi
        echo
        echo "### Checksums (SHA-256)"
        echo
        echo '```'
        cat "$ROOT/dist/chyrp-$VERSION.zip.sha256" "$ROOT/dist/chyrp-$VERSION.tar.gz.sha256"
        echo '```'
    } > "$NOTES"
    if [ "$CHANGELOG_SECTION" -eq 1 ]; then
        ok "wrote ${NOTES#"$ROOT"/} from CHANGELOG.md ($VERSION section) and the commit list"
    else
        ok "wrote ${NOTES#"$ROOT"/} from the commit list (CHANGELOG.md has no $VERSION or Unreleased section)"
    fi
else
    ok "using $NOTES"
fi

# --- 5. Confirm --------------------------------------------------------------
KIND="release"
[ "$PRERELEASE" -eq 1 ] && KIND="pre-release"
[ "$DRAFT" -eq 1 ] && KIND="draft $KIND"

step "Summary"
cat <<EOF
    Repository:  github.com/$REPO
    Release:     Chyrp $VERSION ($KIND)
    Commit:      $SHORT  $(git log -1 --format=%s "$RELEASE_COMMIT")
    Branch:      $LOCAL_BRANCH and $REMOTE/$BRANCH will move to $SHORT
    Tag:         $TAG
    Notes:       ${NOTES#"$ROOT"/}
    Assets:
EOF
for asset in "${ASSETS[@]}"; do
    printf '      %-36s %s\n' "$(basename "$asset")" "$(du -h "$asset" | cut -f1)"
done

if [ "$DRY_RUN" -eq 1 ]; then
    printf '\nDry run: nothing was committed to your branch, tagged, pushed or published.\n'
    exit 0
fi

if [ "$YES" -eq 0 ]; then
    [ -t 0 ] || die "No terminal to confirm on; pass --yes to publish non-interactively."
    printf '\nThis pushes %s to %s/%s, pushes the tag %s and creates a public %s on GitHub.\n' \
           "$SHORT" "$REMOTE" "$BRANCH" "$TAG" "$KIND"
    read -r -p "Type the version ($VERSION) to publish: " answer
    [ "$answer" = "$VERSION" ] || die "Not confirmed; nothing was published."
fi

# --- 6. Publish --------------------------------------------------------------
step "Publishing"
if [ -z "$RESUME_COMMIT" ]; then
    if [ "$RELEASE_COMMIT" != "$(git rev-parse HEAD)" ]; then
        git merge --quiet --ff-only "$RELEASE_COMMIT"
        ok "$LOCAL_BRANCH fast-forwarded to $SHORT"
    fi
    git push --quiet "$REMOTE" "$RELEASE_COMMIT:refs/heads/$BRANCH"
    ok "pushed $SHORT to $REMOTE/$BRANCH"

    git tag -a "$TAG" "$RELEASE_COMMIT" -m "Chyrp $VERSION"
    git push --quiet "$REMOTE" "refs/tags/$TAG"
    ok "created and pushed tag $TAG"
fi

FLAGS=(--repo "$REPO" --title "Chyrp $VERSION" --notes-file "$NOTES" --verify-tag)
[ "$DRAFT" -eq 1 ] && FLAGS+=(--draft)
[ "$PRERELEASE" -eq 1 ] && FLAGS+=(--prerelease)
if ! URL="$(gh release create "$TAG" "${ASSETS[@]}" "${FLAGS[@]}")"; then
    die "Creating the GitHub release failed. The tag is pushed; fix the problem and run this again without a version to finish."
fi

step "Published Chyrp $VERSION"
echo "    $URL"
