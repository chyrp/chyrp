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
#   7. Bring the release into main: reuse an open pull request from your branch
#      into main or open one, wait for the required CI checks, and merge it with
#      a merge commit.
#   8. Fast-forward your branch to main (locally and on the remote), so both
#      point at the same commit and the next pull request starts clean.
#   9. Send a "chyrp-release" repository dispatch, with the tag as
#      client_payload.tag, to each repository in the git config setting
#      chyrp.notify (git config --add chyrp.notify OWNER/REPO), so a site or
#      fork built on Chyrp can bring the release in. A failure here only warns.
#
# Options:
#   --branch NAME  Remote branch to push the release commit to
#                  (default: the current branch's upstream).
#   --remote NAME  Git remote (default: origin).
#   --draft        Create the GitHub release as a draft.
#   --prerelease   Mark it as a pre-release.
#   --notes FILE   Use FILE (Markdown) as the release notes instead.
#   --main NAME    Branch the release is merged into (default: main).
#   --no-merge     Stop after step 6 (also the default with --draft).
#   --merge-only   Only do steps 7-9, for a release that already exists (e.g.
#                  after its CI checks failed and were fixed).
#   --dry-run      Do steps 1-4 and show the summary, then discard everything.
#   --yes          Don't ask for confirmation (for CI).
#
# If a run fails after the tag was pushed, run it again (without a version)
# to finish: it builds from the tagged commit and creates the release.
# If it fails in step 7 or 8, fix the cause and run it with --merge-only.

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
MAIN="main"
MERGE=1
MERGE_ONLY=0

usage() { sed -n '2,50p' "$0" | sed 's/^# \{0,1\}//'; exit "${1:-0}"; }

while [ $# -gt 0 ]; do
    case "$1" in
        --branch) BRANCH="${2:?--branch needs a name}"; shift 2 ;;
        --remote) REMOTE="${2:?--remote needs a name}"; shift 2 ;;
        --notes) NOTES="${2:?--notes needs a file}"; shift 2 ;;
        --draft) DRAFT=1; shift ;;
        --prerelease) PRERELEASE=1; shift ;;
        --dry-run) DRY_RUN=1; shift ;;
        --yes|-y) YES=1; shift ;;
        --main) MAIN="${2:?--main needs a branch name}"; shift 2 ;;
        --no-merge) MERGE=0; shift ;;
        --merge-only) MERGE_ONLY=1; shift ;;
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
    sed -n "s/.*define(.CHYRP_VERSION., *[\"']\([^\"']*\)[\"']).*/\1/p" "$1/includes/common.php"
}
newer() {        # is $1 a higher version than $2?
    php -r 'exit(version_compare($argv[1], $argv[2], ">") ? 0 : 1);' "$1" "$2"
}

if [ -n "$NOTES" ]; then   # resolve relative to where the command was run
    [ -f "$NOTES" ] || die "Notes file not found: $NOTES"
    NOTES="$(cd "$(dirname "$NOTES")" && pwd)/$(basename "$NOTES")"
fi

# Steps 7-8: merge the released branch into $MAIN through a pull request, then
# fast-forward the branch to $MAIN. Uses REPO, REMOTE, BRANCH, MAIN, TAG, VERSION.
merge_into_main() {
    step "Merging into $MAIN"
    git fetch --quiet "$REMOTE"
    local release_commit pr pr_url body checks remote_branch
    release_commit="$(git rev-parse "$TAG^{commit}")"

    if git merge-base --is-ancestor "$release_commit" "$REMOTE/$MAIN"; then
        ok "$MAIN already contains $TAG"
    else
        pr="$(gh pr list --repo "$REPO" --base "$MAIN" --head "$BRANCH" --state open --json number --jq '.[0].number // empty')"
        if [ -n "$pr" ]; then
            ok "using the open pull request #$pr"
        else
            body="$(mktemp)"
            printf 'Brings **Chyrp %s** into `%s`: %s\n\nOpened by `tools/publish.sh`, which merges it with a merge commit once the required checks pass.\n' \
                   "$VERSION" "$MAIN" "$(gh release view "$TAG" --repo "$REPO" --json url --jq .url 2>/dev/null || echo "$TAG")" > "$body"
            pr_url="$(gh pr create --repo "$REPO" --base "$MAIN" --head "$BRANCH" --title "Chyrp $VERSION" --body-file "$body")" \
                || die "Couldn't open a pull request from $BRANCH into $MAIN."
            rm -f "$body"
            pr="${pr_url##*/}"
            ok "opened pull request #$pr: $pr_url"
        fi

        # Wait for the checks to register for the branch's current commit, then for them to finish.
        for _ in $(seq 1 40); do
            checks="$(gh pr view "$pr" --repo "$REPO" --json statusCheckRollup --jq '.statusCheckRollup | length' 2>/dev/null || echo 0)"
            [ "${checks:-0}" -gt 0 ] && break
            sleep 3
        done
        ok "waiting for the required checks on #$pr"
        gh pr checks "$pr" --repo "$REPO" --required --watch --fail-fast --interval 10 >/dev/null 2>&1 \
            || die "The required checks didn't pass on pull request #$pr. The release itself is published; fix the problem on $BRANCH, then run: tools/publish.sh --merge-only"
        ok "required checks passed"

        gh pr merge "$pr" --repo "$REPO" --merge >/dev/null 2>&1 \
            || die "Merging pull request #$pr failed (see it on GitHub). Then run: tools/publish.sh --merge-only"
        ok "merged #$pr into $MAIN with a merge commit"
        git fetch --quiet "$REMOTE"
    fi

    remote_branch=0
    git ls-remote --exit-code --heads "$REMOTE" "$BRANCH" >/dev/null || remote_branch=$?
    if [ "$remote_branch" -eq 2 ]; then
        ok "$REMOTE/$BRANCH was deleted with its pull request; nothing to fast-forward"
    elif [ "$remote_branch" -ne 0 ]; then
        die "Couldn't ask $REMOTE whether $BRANCH still exists. Then run: tools/publish.sh --merge-only"
    else
        if git merge-base --is-ancestor "$REMOTE/$MAIN" "$REMOTE/$BRANCH"; then
            ok "$REMOTE/$BRANCH already contains $MAIN"
        else
            git merge-base --is-ancestor "$REMOTE/$BRANCH" "$REMOTE/$MAIN" \
                || die "$BRANCH and $MAIN have diverged; merge $MAIN into $BRANCH by hand."
            git push --quiet "$REMOTE" "$(git rev-parse "$REMOTE/$MAIN"):refs/heads/$BRANCH"
            git fetch --quiet "$REMOTE"
            ok "fast-forwarded $REMOTE/$BRANCH to $MAIN ($(git rev-parse --short "$REMOTE/$MAIN"))"
        fi
        # Only when the local branch is behind; if it's ahead (unpushed work), leave it.
        if [ "$(git rev-parse HEAD)" != "$(git rev-parse "$REMOTE/$BRANCH")" ] && git merge-base --is-ancestor HEAD "$REMOTE/$BRANCH"; then
            git merge --quiet --ff-only "$REMOTE/$BRANCH" || die "Couldn't fast-forward $LOCAL_BRANCH to $REMOTE/$BRANCH."
            ok "$LOCAL_BRANCH fast-forwarded to $(git rev-parse --short HEAD)"
        fi
    fi

    notify_downstream
}

# Step 9: tell the repositories in chyrp.notify that $TAG is on $MAIN.
notify_downstream() {
    local target
    [ -n "$NOTIFY" ] || return 0
    step "Notifying"
    while IFS= read -r target; do
        [ -n "$target" ] || continue
        if gh api --method POST "repos/$target/dispatches" -f event_type=chyrp-release \
               -f "client_payload[tag]=$TAG" --silent 2>/dev/null; then
            ok "sent chyrp-release to $target"
        else
            printf '    warning: couldn'"'"'t notify %s; send it by hand: gh api --method POST repos/%s/dispatches -f event_type=chyrp-release -f "client_payload[tag]=%s"\n' \
                   "$target" "$target" "$TAG" >&2
        fi
    done <<< "$NOTIFY"
}

cd "$ROOT"
NOTIFY="$(git config --get-all chyrp.notify || true)"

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

[ "$DRAFT" -eq 1 ] && MERGE=0   # a draft is reviewed on GitHub before it goes anywhere
if [ "$MERGE" -eq 1 ] || [ "$MERGE_ONLY" -eq 1 ]; then
    [ "$BRANCH" != "$MAIN" ] || die "Releasing from $MAIN itself; pass --no-merge."
    git rev-parse -q --verify "refs/remotes/$REMOTE/$MAIN" >/dev/null || die "Branch '$MAIN' doesn't exist on '$REMOTE'."
    git merge-base --is-ancestor "$REMOTE/$MAIN" HEAD \
        || die "$MAIN has commits that $LOCAL_BRANCH doesn't (so the release couldn't be merged cleanly). Merge $REMOTE/$MAIN into $LOCAL_BRANCH first."
    ok "$LOCAL_BRANCH contains everything on $MAIN"
fi

if [ "$MERGE_ONLY" -eq 1 ]; then
    [ -z "$REQUESTED" ] || die "--merge-only takes no version; it finishes the release of $CURRENT."
    VERSION="$CURRENT"
    TAG="v$VERSION"
    gh release view "$TAG" --repo "$REPO" >/dev/null 2>&1 || die "There's no GitHub release for $TAG yet; run without --merge-only."
    git rev-parse -q --verify "refs/tags/$TAG" >/dev/null || git fetch --quiet "$REMOTE" "refs/tags/$TAG:refs/tags/$TAG"
    merge_into_main
    step "Chyrp $VERSION is on $MAIN"
    exit 0
fi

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
    sed -i.bak -e "s/^\(    define('CHYRP_VERSION', [\"']\)[^\"']*\([\"']);\)$/\1$VERSION\2/" "$TREE/includes/common.php"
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
    Then:        $([ "$MERGE" -eq 1 ] && echo "open or reuse a $BRANCH -> $MAIN pull request, wait for CI, merge it, fast-forward $BRANCH" || echo "no merge into $MAIN ($([ "$DRAFT" -eq 1 ] && echo "draft release" || echo "--no-merge"))")
    Notify:      $([ "$MERGE" -eq 1 ] && [ -n "$NOTIFY" ] && echo $NOTIFY || echo "nobody")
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
    printf '\nThis pushes %s to %s/%s, pushes the tag %s and creates a public %s on GitHub%s.\n' \
           "$SHORT" "$REMOTE" "$BRANCH" "$TAG" "$KIND" "$([ "$MERGE" -eq 1 ] && echo ", then merges it into $MAIN")"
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

if [ "$MERGE" -eq 1 ]; then
    merge_into_main
    step "Chyrp $VERSION is released and on $MAIN"
fi
