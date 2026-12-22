#!/usr/bin/env bash

# When HTTP requests fail temporarily, PHPStan has to re-use the results of the previous run.

set -euo pipefail
cd "$(dirname "$0")"

PHPSTAN="${PHPSTAN:-vendor/bin/phpstan}"

fail() {
    echo "FAILED: $1"
    echo "$OUTPUT"
    exit 1
}

# waits until the interval configured in phpstan.neon has passed
analyse() {
    sleep 2
    # PHPStan exits non-zero when it reports errors
    OUTPUT=$(php "$PHPSTAN" analyse --error-format=raw --no-progress 2>&1 || true)
}

assert_contains() {
    [[ "$OUTPUT" == *"$1"* ]] || fail "expected output to contain: $1"
}

assert_not_contains() {
    [[ "$OUTPUT" != *"$1"* ]] || fail "expected output to not contain: $1"
}

block_github() {
    # nothing listens on this port, so requests to GitHub fail
    export https_proxy=http://127.0.0.1:1
}

rm -rf tmp
mkdir tmp

php -S 127.0.0.1:8932 fake-jira.php > /dev/null 2>&1 &
trap "kill $!" EXIT

echo "Done" > tmp/status

echo "1) requests succeed"
echo 200 > tmp/response-code
analyse
assert_contains "issues/47"
assert_contains "Should have been resolved in FOO-1"
assert_not_contains "Internal error"

echo "2) requests fail: previous results are re-used"
echo 503 > tmp/response-code
block_github
analyse
assert_contains "issues/47"
assert_contains "Should have been resolved in FOO-1"
assert_not_contains "Internal error"

echo "3) requests still fail"
analyse
assert_contains "issues/47"
assert_contains "Should have been resolved in FOO-1"
assert_not_contains "Internal error"

echo "4) requests succeed again: new state is used"
echo 200 > tmp/response-code
echo "Open" > tmp/status
unset https_proxy
analyse
assert_contains "issues/47"
assert_not_contains "FOO-1"
assert_not_contains "Internal error"

echo "5) ticket got deleted"
echo 404 > tmp/response-code
analyse
assert_contains "Ticket FOO-1 doesn't exist"
assert_not_contains "Internal error"

echo "6) invalid credentials are not hidden"
echo 401 > tmp/response-code
analyse
assert_contains "Jira responded with status 401"

echo "7) requests fail without a previous result"
rm -rf tmp/cache tmp/resultCache.php
echo 503 > tmp/response-code
block_github
analyse
assert_contains "GitHub responded with status 0"
# PHPStan doesn't run the ticket rule, when analysing a file failed
unset https_proxy
analyse
assert_contains "Jira responded with status 503"

echo "OK"
