#!/usr/bin/env bash
#
# The pre-push hook, seen to accept AND to refuse.
#
#   bash scripts/tests/test-pre-push-verdict.sh
#
# The tag path lets a release out without running anything on this machine. A mistake in it that
# accepts too much is invisible: the push succeeds, as it does when everything is right. So each reason
# to refuse has its own case here, and each kind of verdict that must pass has one too, or every refusal
# could be a hook that refuses everything.
#
# Every case runs in a throwaway repository, driven as git drives the hook: remote name and URL as
# arguments, one line per ref on stdin. Remotes are bare repositories beside it: nothing goes over the
# network. Run it on the test server.

set -u

# Started from inside a hook, git's own variables point at the real repository.
# shellcheck disable=SC2046
unset $(git rev-parse --local-env-vars)
unset RIG_VERDICT RIG_GATE_RUNS RIG_REMOTE_SECONDS

HOOK="$(cd "$(dirname "$0")/../.." && pwd)/.githooks/pre-push"
[ -r "$HOOK" ] || { echo "no hook at $HOOK" >&2; exit 2; }
WORK="$(mktemp -d "${TMPDIR:-/tmp}/pre-push-verdict.XXXXXX")" || exit 2
trap 'rm -rf "$WORK"' EXIT

ZERO=0000000000000000000000000000000000000000
INSTRUCTION="gate both pairs, then RIG_VERDICT=<file> git push origin <tag>"
OS="VERDICT GREEN (installs 249 248)"
EE="VERDICT GREEN (installs 249c 248c)"
pass=0
fail=0
n=0

# check <label> <want-exit> <want-text> <got-exit> <output>
check() {
    if [ "$4" = "$2" ] && { [ -z "$3" ] || printf '%s' "$5" | grep -qF -- "$3"; }; then
        printf '  ok    %s\n' "$1"
        pass=$((pass + 1))
    else
        printf '  FAIL  %s\n        wanted exit %s containing [%s]\n        got exit %s: %s\n' \
            "$1" "$2" "$3" "$4" "$(printf '%s' "$5" | tr '\n' ' ' | cut -c1-300)"
        fail=$((fail + 1))
    fi
}

# An address nobody answers at. A case that must not ask the remote has it.
NO_REMOTE=git@example.invalid:x/y.git

# new_repo: makes $REPO, an empty repository with no hooks of its own, and goes no further unless git
# agrees that it is the one it would write to. $REMOTE is where its pushes go.
new_repo() {
    n=$((n + 1))
    REPO="$WORK/repo-$n"
    REMOTE="$NO_REMOTE"
    mkdir -p "$REPO" "$WORK/no-hooks"
    git -C "$REPO" init -q
    REPO="$(cd "$REPO" && pwd -P)"
    [ "$(git -C "$REPO" rev-parse --show-toplevel)" = "$REPO" ] || { echo "git does not resolve to $REPO" >&2; exit 2; }
    git -C "$REPO" config user.email gate@example.invalid
    git -C "$REPO" config user.name gate
    git -C "$REPO" config commit.gpgsign false
    git -C "$REPO" config tag.gpgsign false
    git -C "$REPO" config core.hooksPath "$WORK/no-hooks"
}

# put <file>...: adds a line to each and commits them together.
put() {
    local f
    for f in "$@"; do
        mkdir -p "$(dirname "$REPO/$f")"
        echo "line $n" >> "$REPO/$f"
    done
    git -C "$REPO" add -A
    git -C "$REPO" commit -q -m "change $*"
}

sha_of() { git -C "$REPO" rev-parse "$1"; }

# hook <stdin> [NAME=value...]: runs the hook in $REPO; sets OUT and RC.
hook() {
    local input="$1"
    shift
    OUT=$(cd "$REPO" && printf '%s\n' "$input" | env "$@" bash "$HOOK" origin "$REMOTE" 2>&1)
    RC=$?
}

# --- TAGS ---------------------------------------------------------------------------------------------

# release_repo: a released version, a later commit that was gated, and a branch beside it.
release_repo() {
    new_repo
    printf 'Test/ export-ignore\n.gitattributes export-ignore\n' > "$REPO/.gitattributes"
    put src/a.php README.md CHANGELOG.md docs/a.md Test/t.php view/logo.png
    git -C "$REPO" tag v1.0.0
    put src/a.php
    git -C "$REPO" tag certified
    git -C "$REPO" branch side
}

# tag_head: the annotated tag the release tool makes, on HEAD; sets TAG and TREE.
tag_head() {
    git -C "$REPO" tag -a v9.9.9 -m release
    TAG="$(sha_of v9.9.9)"
    TREE="$(sha_of 'HEAD^{tree}')"
    ONE_TAG="refs/tags/v9.9.9 $TAG refs/tags/v9.9.9 $ZERO"
}

# verdict <file> <tree> <line>...: a verdict file as the release tool writes it.
verdict() {
    local file="$1" tree="$2" line
    shift 2
    {
        echo "rig-verdict 1"
        echo "tree $tree"
        echo "repo module-one-step-checkout"
        echo "version 9.9.9"
        for line in "$@"; do echo "$line"; done
    } > "$file"
}

# refused <label> <reason> <stdin> [NAME=value...]: the hook must refuse for that reason and say what to do.
refused() {
    local label="$1" reason="$2"
    shift 2
    hook "$@"
    printf '%s' "$OUT" | grep -qF -- "$INSTRUCTION" || OUT="(no instruction) ${OUT//$reason/}"
    check "$label" 1 "$reason" "$RC" "$OUT"
}

accepted() {
    local label="$1"
    shift
    hook "$@"
    check "$label" 0 "recorded verdict accepted for tree $TREE" "$RC" "$OUT"
}

release_repo
tag_head
V="$WORK/verdict"
GOOD="$WORK/good"
verdict "$GOOD" "$TREE" "verdict $OS" "run 20261226-000000-1" "verdict $EE" "run 20261226-000000-2"

echo "tags"
accepted "A1 this tree, both pairs GREEN" "$ONE_TAG" RIG_VERDICT="$GOOD"
refused "A2 no verdict" "RIG_VERDICT is not set" "$ONE_TAG"
refused "A3 a verdict file that is not there" "cannot be read" "$ONE_TAG" RIG_VERDICT="$WORK/nope"

verdict "$V" "$(sha_of 'v1.0.0^{tree}')" "verdict $OS" "verdict $EE"
refused "A4 a verdict for another tree" "does not vouch for what is being pushed" "$ONE_TAG" RIG_VERDICT="$V"

verdict "$V" "$TREE" "verdict $OS"
refused "A5 the Open Source pair only" "no GREEN pair (installs 249c 248c)" "$ONE_TAG" RIG_VERDICT="$V"
verdict "$V" "$TREE" "verdict $EE"
refused "A6 the Commerce pair only" "no GREEN pair (installs 249 248)" "$ONE_TAG" RIG_VERDICT="$V"
verdict "$V" "$TREE"
refused "A7 the right tree and no pair" "no GREEN pair" "$ONE_TAG" RIG_VERDICT="$V"

verdict "$V" "$TREE" "verdict $OS" "verdict $EE" "verdict VERDICT RED (installs 249c 248c)"
refused "A8 a RED line beside two GREEN ones" "1 line(s) that are not GREEN" "$ONE_TAG" RIG_VERDICT="$V"

refused "A9 two tags in one push" "2 tags are being pushed" "$ONE_TAG
refs/tags/v9.9.8 $TAG refs/tags/v9.9.8 $ZERO" RIG_VERDICT="$GOOD"
refused "A10 a tag that is not a version" "is not a version" \
    "refs/tags/latest $TAG refs/tags/latest $ZERO" RIG_VERDICT="$GOOD"
refused "A11 a local Magento and GATE_LOCAL replace no verdict" "RIG_VERDICT is not set" "$ONE_TAG" \
    GATE_LOCAL=1 MAGENTO_ROOT=/var/www/m249
refused "A12 HEAD:refs/tags/v9.9.9 is a tag, not a branch" "RIG_VERDICT is not set" \
    "HEAD $(sha_of HEAD) refs/tags/v9.9.9 $ZERO"

verdict "$V" "$TREE" "tree $(sha_of 'v1.0.0^{tree}')" "verdict $OS" "verdict $EE"
refused "A13 a verdict that names a second tree" "names 2 trees" "$ONE_TAG" RIG_VERDICT="$V"
verdict "$V" "$TREE" "verdict VERDICT GREEN (installs 249 248; removed hyva-themes/*)" "verdict $EE"
refused "A14 a pair gated with packages removed" "no GREEN pair (installs 249 248)" "$ONE_TAG" RIG_VERDICT="$V"

verdict "$V" "$TREE" "verdict VERDICT GREEN (installs 249 248; 1 cases with 0 assertions)" "verdict $EE"
accepted "A15 a GREEN pair that counts cases with 0 assertions" "$ONE_TAG" RIG_VERDICT="$V"

mkdir -p "$WORK/record"
SKIPPED="VERDICT GREEN (installs 249c 248c; 2 skipped allow-listed)"
verdict "$V" "$TREE" "verdict $OS" "verdict $SKIPPED" "release-record $WORK/record"
echo "info release repo x" > "$WORK/record/summary"
refused "A16 skipped tests with no approval on record" "holds no approval" "$ONE_TAG" RIG_VERDICT="$V"
echo "info release skips-approved Jennifer 2026-12-26: 9.9.9 may skip the two" >> "$WORK/record/summary"
accepted "A17 skipped tests with her approval on record" "$ONE_TAG" RIG_VERDICT="$V"

# --- DOCUMENTATION-ONLY RELEASES ----------------------------------------------------------------------

RUNS="$WORK/runs"
RUN_OS=20261226-000000-1
RUN_EE=20261226-000000-2

# record <run> <gated-commit> <lint> <last-line>: a gate run's record, as the gate writes it.
record() {
    mkdir -p "$RUNS/$1"
    printf 'info tree module-x HEAD %s dirty=0 manifest x\ninfo lint mode: %s\n%s\n' "$2" "$3" "$4" > "$RUNS/$1/summary"
}

# since_tag [<base>]: tags HEAD, with the claim that only documentation changed since the last release.
since_tag() {
    tag_head
    verdict "$V" "$TREE" "docs-only 1" "docs-only-base ${1:-v1.0.0}" "verdict VERDICT GREEN (docs-only)"
}

# since_gated [<base>]: tags HEAD, with the claim that what ships is as it was in the gated commit.
since_gated() {
    local base
    base="$(sha_of "${1:-certified}")"
    tag_head
    verdict "$V" "$TREE" "docs-only 1" "docs-only-base $base" "docs-only-scope shipped" \
        "docs-only-runs $RUN_OS $RUN_EE" "verdict VERDICT GREEN (docs-only)"
    record $RUN_OS "$base" block "$OS"
    record $RUN_EE "$base" block "$EE"
}

# publish <refspec>...: pushes to $REMOTE, a bare repository that is made the first time.
publish() {
    if [ "$REMOTE" = "$NO_REMOTE" ]; then
        REMOTE="$WORK/remote-$n.git"
        git init -q --bare "$REMOTE"
    fi
    git -C "$REPO" push -q --force "$REMOTE" "$@" || { echo "could not publish $* to $REMOTE" >&2; exit 2; }
}

# docs_repo: as release_repo, but with nothing after the release, so v1.0.0 is a base for documentation. The
# remote has the release.
docs_repo() {
    release_repo
    git -C "$REPO" reset -q --hard v1.0.0
    publish v1.0.0
}

NOT_DOCS="files other than documentation changed"

echo "documentation-only, since the last release"
docs_repo; put CHANGELOG.md README.md LICENSE.txt docs/guide.pdf docs/images/page.png; since_tag
accepted "D1 only documentation changed" "$ONE_TAG" RIG_VERDICT="$V"
docs_repo; put README.md src/a.php; since_tag
refused "D2 a class changed too" "$NOT_DOCS since v1.0.0: src/a.php" "$ONE_TAG" RIG_VERDICT="$V"
docs_repo; put Model/Docs/X.php docs/X.php; since_tag
refused "D3 a class in a folder called docs" "$NOT_DOCS since v1.0.0: Model/Docs/X.php docs/X.php" "$ONE_TAG" RIG_VERDICT="$V"
docs_repo; put view/logo.png; since_tag
refused "D4 a picture that is part of a page" "$NOT_DOCS since v1.0.0: view/logo.png" "$ONE_TAG" RIG_VERDICT="$V"
docs_repo; git -C "$REPO" mv src/a.php docs/a.txt; git -C "$REPO" commit -q -m move; since_tag
refused "D5 a class moved into docs/" "$NOT_DOCS since v1.0.0: src/a.php" "$ONE_TAG" RIG_VERDICT="$V"
docs_repo; since_tag
refused "D6 nothing changed since the release" "nothing changed since v1.0.0" "$ONE_TAG" RIG_VERDICT="$V"
release_repo; publish v1.0.0 certified; put README.md; since_tag certified
refused "D7 a base that is no release" "certified is not a release tag" "$ONE_TAG" RIG_VERDICT="$V"
docs_repo; put README.md; since_tag v0.0.1
refused "D8 a base that is not there" "its base v0.0.1 cannot be read" "$ONE_TAG" RIG_VERDICT="$V"
docs_repo; put README.md; since_tag; verdict "$V" "$TREE" "docs-only 1" "verdict VERDICT GREEN (docs-only)"
refused "D9 no base" "it names no base" "$ONE_TAG" RIG_VERDICT="$V"
docs_repo; put README.md; since_tag; echo "docs-only-scope everything" >> "$V"
refused "D10 an unknown scope" "unknown scope, everything" "$ONE_TAG" RIG_VERDICT="$V"

NO_LIST="its base v1.0.0 cannot be checked: origin gave no list of its tags within"
docs_repo; put README.md; since_tag; git -C "$REMOTE" update-ref -d refs/tags/v1.0.0
refused "D23 a release tag that is only here" "its base v1.0.0 is not a release tag on origin" "$ONE_TAG" RIG_VERDICT="$V"
docs_repo; put README.md; since_tag; publish 'certified^{commit}:refs/tags/v1.0.0'
refused "D24 the remote has that tag at another commit" "its base v1.0.0 is not a release tag on origin" "$ONE_TAG" \
    RIG_VERDICT="$V"
docs_repo; git -C "$REPO" tag -f -a v1.0.0 -m release 'v1.0.0^{commit}' >/dev/null; publish v1.0.0; put README.md; since_tag
accepted "D25 the release tag on the remote is an annotated one" "$ONE_TAG" RIG_VERDICT="$V"
# In the place of ssh: says nothing, and ends when git does.
printf '#!/bin/sh\nexec cat >/dev/null\n' > "$WORK/silent-ssh"
docs_repo; put README.md; since_tag; REMOTE="$NO_REMOTE"
refused "D26 a remote that does not answer" "$NO_LIST 1 seconds" "$ONE_TAG" RIG_VERDICT="$V" RIG_REMOTE_SECONDS=1 \
    GIT_SSH_VARIANT=ssh GIT_SSH_COMMAND="sh $WORK/silent-ssh"
docs_repo; put README.md; since_tag; REMOTE="$WORK/nowhere.git"
refused "D27 a remote that is not there" "$NO_LIST 20 seconds" "$ONE_TAG" RIG_VERDICT="$V" RIG_REMOTE_SECONDS=0

echo "documentation-only, since a gated commit"
release_repo; put README.md Test/t.php; since_gated
accepted "D11 documentation and a test changed" "$ONE_TAG" RIG_VERDICT="$V" RIG_GATE_RUNS="$RUNS"
release_repo; since_gated
accepted "D12 the tag is on the gated commit" "$ONE_TAG" RIG_VERDICT="$V" RIG_GATE_RUNS="$RUNS"
release_repo; put src/a.php; since_gated
refused "D13 a class that ships changed" "$NOT_DOCS" "$ONE_TAG" RIG_VERDICT="$V" RIG_GATE_RUNS="$RUNS"
release_repo; echo "docs/ export-ignore" >> "$REPO/.gitattributes"; git -C "$REPO" commit -qam attributes; since_gated
refused "D14 what ships is decided anew" ": .gitattributes" "$ONE_TAG" RIG_VERDICT="$V" RIG_GATE_RUNS="$RUNS"
release_repo; git -C "$REPO" checkout -q side; put docs/side.md; git -C "$REPO" checkout -q -; put README.md; since_gated side
refused "D15 a gated commit that is not in the tag's history" "is not an ancestor of the tag" "$ONE_TAG" \
    RIG_VERDICT="$V" RIG_GATE_RUNS="$RUNS"
release_repo; echo "* export-ignore" > "$REPO/.gitattributes"; git -C "$REPO" commit -qam empty; since_gated HEAD
refused "D16 a tag that ships no files" "the tag ships no files" "$ONE_TAG" RIG_VERDICT="$V" RIG_GATE_RUNS="$RUNS"

release_repo; put README.md; since_gated
GATED="$(sha_of certified)"
refused "D17 the run records are not handed over" "RIG_GATE_RUNS is not set" "$ONE_TAG" RIG_VERDICT="$V"
rm -rf "${RUNS:?}/$RUN_EE"
refused "D18 a run without a record" "no record for run $RUN_EE" "$ONE_TAG" RIG_VERDICT="$V" RIG_GATE_RUNS="$RUNS"
record $RUN_EE "$GATED" block "VERDICT RED (installs 249c 248c)"
refused "D19 the Commerce run was RED" "is not GREEN on 249c 248c" "$ONE_TAG" RIG_VERDICT="$V" RIG_GATE_RUNS="$RUNS"
record $RUN_EE "$GATED" advisory "$EE"
refused "D20 a run whose lint only advised" "did not block on lint" "$ONE_TAG" RIG_VERDICT="$V" RIG_GATE_RUNS="$RUNS"
record $RUN_EE "$(sha_of v1.0.0)" block "$EE"
refused "D21 a run that gated another commit" "did not gate $GATED clean" "$ONE_TAG" RIG_VERDICT="$V" RIG_GATE_RUNS="$RUNS"
record $RUN_EE "$GATED" block "$SKIPPED"
refused "D22 a run that skipped tests, not approved" "no approval is on record" "$ONE_TAG" RIG_VERDICT="$V" RIG_GATE_RUNS="$RUNS"

# --- BRANCHES -----------------------------------------------------------------------------------------

CHANGELOG="CHANGELOG.md has not been updated"

echo "branches"
new_repo; put src/a.php; put CHANGELOG.md; put src/b.php
hook "refs/heads/main $(sha_of HEAD) refs/heads/main $ZERO"
check "B1 a new branch, the changelog in the middle one of three commits" 0 "" "$RC" "$OUT"
new_repo; put src/a.php; put docs/CHANGELOG.md; put src/b.php
hook "refs/heads/main $(sha_of HEAD) refs/heads/main $ZERO"
check "B2 a new branch, only another file of that name" 1 "$CHANGELOG" "$RC" "$OUT"

new_repo; put CHANGELOG.md; OLD="$(sha_of HEAD)"; put src/a.php
hook "refs/heads/main $(sha_of HEAD) refs/heads/main $OLD"
check "B3 more commits on a branch, no changelog in them" 1 "$CHANGELOG" "$RC" "$OUT"
put CHANGELOG.md
hook "refs/heads/main $(sha_of HEAD) refs/heads/main $OLD"
check "B4 the same with the changelog" 0 "" "$RC" "$OUT"

git -C "$REPO" update-ref refs/remotes/origin/main HEAD
hook "refs/heads/next $(sha_of HEAD) refs/heads/next $ZERO"
check "B5 a new branch of commits the remote has" 0 "" "$RC" "$OUT"
put src/b.php
hook "refs/heads/next $(sha_of HEAD) refs/heads/next $ZERO"
check "B6 the same with one new commit" 1 "$CHANGELOG" "$RC" "$OUT"
hook "refs/heads/next $(sha_of HEAD) refs/heads/next 1111111111111111111111111111111111111111"
check "B7 the remote is at a commit this clone does not have" 1 "$CHANGELOG" "$RC" "$OUT"
hook "(delete) $ZERO refs/tags/v1.0.0 $OLD"
check "B8 a tag that is deleted is no release" 0 "" "$RC" "$OUT"

echo
echo "  $pass passed, $fail failed, $((pass + fail)) cases"
[ "$fail" = 0 ]
