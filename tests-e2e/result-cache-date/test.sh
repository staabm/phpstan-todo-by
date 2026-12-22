#!/usr/bin/env bash

# A date based todo has to be reported as soon as its date is reached,
# even when the unchanged file is already contained in the PHPStan result cache.
#
# Instead of waiting for the date, or faking the system clock, we move between timezones:
# the current day in Kiritimati (UTC+14) starts 25 hours later in Pago Pago (UTC-11).
# A todo for that day is therefore always in the future in Pago Pago, and always expired in Kiritimati.

set -euo pipefail
cd "$(dirname "$0")"

PHPSTAN="${PHPSTAN:-vendor/bin/phpstan}"
BEFORE_EXPIRY=Pacific/Pago_Pago
AFTER_EXPIRY=Pacific/Kiritimati

DATE=$(php -d date.timezone="$AFTER_EXPIRY" -r 'echo date("Y-m-d");')

analyse() {
    php -d date.timezone="$1" "$PHPSTAN" analyse --error-format=prettyJson --no-progress
}

assert_expired() {
    # PHPStan exits non-zero when it reports errors, the diff decides about success
    diff -w <(sed "s|%DATE%|$DATE|" expected-errors.json) <({ analyse "$AFTER_EXPIRY" || true; } | sed "s|$(pwd)/||")
}

rm -rf src tmp
mkdir src
printf '<?php\n\n// TODO: %s fix it\n' "$DATE" > src/todo.php

echo "1) todo is not yet expired: no errors, fills the result cache"
analyse "$BEFORE_EXPIRY"

echo "2) date is reached, file is unchanged and in the result cache: error expected"
if ! assert_expired; then
    # tell a stale result cache apart from a broken test setup
    rm -rf tmp
    if assert_expired; then
        echo "FAILED: the expired todo is only reported after clearing the result cache"
    else
        echo "FAILED: the expired todo is not reported, even without a result cache"
    fi
    exit 1
fi

echo "OK"
