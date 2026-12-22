#!/usr/bin/env bash

# A version based todo has to be reported as soon as a new git tag satisfies it,
# even when the unchanged file is already contained in the PHPStan result cache.

set -euo pipefail
cd "$(dirname "$0")"

PHPSTAN="${PHPSTAN:-vendor/bin/phpstan}"

fail() {
    echo "FAILED: $1"
    echo "$OUTPUT"
    exit 1
}

# usage: tag <repo> <version> <date>
tag() {
    GIT_COMMITTER_DATE="$3T00:00:00Z" git -C "src/$1" -c user.name=test -c user.email=test@example.com \
        -c tag.gpgSign=false tag -a "$2" -m "$2"
}

# usage: analyse <config>
analyse() {
    # PHPStan exits non-zero when it reports errors
    OUTPUT=$(php "$PHPSTAN" analyse -c "$1" --error-format=raw --no-progress -vvv 2>&1 || true)
}

assert_contains() {
    [[ "$OUTPUT" == *"$1"* ]] || fail "expected output to contain: $1"
}

assert_not_contains() {
    [[ "$OUTPUT" != *"$1"* ]] || fail "expected output to not contain: $1"
}

rm -rf src tmp
for repo in one two; do
    mkdir -p "src/$repo"
    git -C "src/$repo" init -q
    git -C "src/$repo" -c user.name=test -c user.email=test@example.com -c commit.gpgSign=false \
        commit -q --allow-empty -m "initial"
    printf '<?php\n\n// TODO: 2.0.0 fix %s\n' "$repo" > "src/$repo/todo.php"
done
printf '<?php\n\n// a file without a version\n' > src/one/regular.php

echo "1) no tag yet"
analyse phpstan-multi-repo.neon
assert_contains "Could not determine latest git tag"

echo "2) first tags: the error vanishes, the todos are not yet satisfied"
tag one 0.1.0 2020-01-01
tag two 0.1.0 2020-01-01
analyse phpstan-multi-repo.neon
assert_contains "Result cache restored. 2 files will be reanalysed."
assert_not_contains "Could not determine latest git tag"
assert_not_contains "satisfied"

echo "3) unchanged tags: nothing is re-analysed"
analyse phpstan-multi-repo.neon
assert_contains "Result cache restored. 0 files will be reanalysed."

echo "4) new tag in a single repo: only its todo is reported"
tag one 1.0.0 2020-01-02
analyse phpstan-multi-repo.neon
assert_contains "Result cache restored. 1 file will be reanalysed."
assert_contains "satisfied: fix one"
assert_not_contains "satisfied: fix two"

echo "5) new tag without effect on the reference version: nothing is re-analysed"
tag one 1.1.0 2020-01-03
analyse phpstan-multi-repo.neon
assert_contains "Result cache restored. 0 files will be reanalysed."
assert_contains "satisfied: fix one"

# with `singleGitRepo: true` the tags are read from the working directory, which is part of the phpstan-todo-by repo
export GIT_DIR="$PWD/src/two/.git"

echo "6) single repo: todos are not yet satisfied"
analyse phpstan.neon
assert_not_contains "satisfied"

echo "7) single repo, new tag: all todos are reported"
unset GIT_DIR
tag two 1.0.0 2020-01-02
export GIT_DIR="$PWD/src/two/.git"
analyse phpstan.neon
assert_contains "Result cache restored. 2 files will be reanalysed."
assert_contains "satisfied: fix one"
assert_contains "satisfied: fix two"

echo "OK"
