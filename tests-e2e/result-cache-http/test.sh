#!/usr/bin/env bash

# Results based on HTTP requests have to be re-used from the PHPStan result cache,
# until the interval configured via `todo_by.http.revalidateAfter` has passed.

set -euo pipefail
cd "$(dirname "$0")"

PHPSTAN="${PHPSTAN:-vendor/bin/phpstan}"
REVALIDATE_AFTER=20 # keep in sync with phpstan.neon

fail() {
    echo "FAILED: $1"
    echo "$OUTPUT"
    exit 1
}

# don't use -vvv here, as PHPStan doesn't re-use the errors of the ticket rule in debug verbosity
analyse() {
    # PHPStan exits non-zero when it reports errors
    OUTPUT=$(php "$PHPSTAN" analyse --error-format=raw --no-progress 2>&1 || true)
    [[ "$OUTPUT" == *"issues/47"* ]] || fail "the closed GitHub issue has to be reported in every run"
}

assert_requests() {
    local actual
    actual=$(wc -l < tmp/requests)
    [[ "$actual" -eq "$1" ]] || fail "expected $1 ticket requests in total, got $actual"
}

# usage: assert_reanalysed <number and noun>
# runs on a copy of the result cache, so it doesn't influence later runs
assert_reanalysed() {
    cp tmp/resultCache.php tmp/resultCache.backup
    OUTPUT=$(php "$PHPSTAN" analyse --error-format=raw --no-progress -vvv 2>&1 || true)
    mv tmp/resultCache.backup tmp/resultCache.php
    [[ "$OUTPUT" == *"Result cache restored. $1 will be reanalysed."* ]] || fail "expected $1 to be re-analysed"
}

rm -rf tmp
mkdir tmp
touch tmp/requests

php -S 127.0.0.1:8931 fake-jira.php > /dev/null 2>&1 &
trap "kill $!" EXIT
sleep 1

echo "1) cold result cache: data is requested"
echo "Open" > tmp/status
analyse
STARTED=$SECONDS
assert_requests 1
[[ "$OUTPUT" != *"FOO-1"* ]] || fail "unresolved ticket must not be reported"

echo "2) ticket gets resolved, but the interval has not passed: no request, results are re-used"
echo "Done" > tmp/status
analyse
assert_requests 1
[[ "$OUTPUT" != *"FOO-1"* ]] || fail "ticket must not be requested before the interval has passed"
assert_reanalysed "0 files"
[[ $((SECONDS - STARTED)) -lt $REVALIDATE_AFTER ]] || fail "machine too slow, increase the interval"

echo "3) the interval has passed: data is requested again"
sleep $((REVALIDATE_AFTER - (SECONDS - STARTED) + 1))
assert_reanalysed "1 file"
: > tmp/requests
analyse
assert_requests 1
[[ "$OUTPUT" == *"Should have been resolved in FOO-1"* ]] || fail "resolved ticket has to be reported"

echo "4) the interval starts over: no request"
analyse
assert_requests 1
[[ "$OUTPUT" == *"Should have been resolved in FOO-1"* ]] || fail "resolved ticket has to be reported"

echo "OK"
