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

date_in_kiritimati() {
    php -d date.timezone="$AFTER_EXPIRY" -r 'echo date("Y-m-d", strtotime($argv[1]));' -- "$1"
}

# Pago Pago is up to 2 calendar days behind, so dates expired in both timezones need to be at least 3 days ago
WEEK_AGO=$(date_in_kiritimati "-7 days")
DAYS_AGO=$(date_in_kiritimati "-3 days")
TODAY=$(date_in_kiritimati "now")
TOMORROW=$(date_in_kiritimati "+1 day")

# usage: assert_errors <timezone> <expected-errors-file>
assert_errors() {
    # PHPStan exits non-zero when it reports errors, the diff decides about success
    diff -w \
        <(sed -e "s|%WEEK_AGO%|$WEEK_AGO|" -e "s|%DAYS_AGO%|$DAYS_AGO|" -e "s|%TODAY%|$TODAY|" "$2") \
        <({ php -d date.timezone="$1" "$PHPSTAN" analyse --error-format=prettyJson --no-progress || true; } | sed "s|$(pwd)/||")
}

rm -rf src tmp
mkdir src
cat > src/todo.php <<PHP
<?php

// TODO: $WEEK_AGO expired a week ago
// TODO: $DAYS_AGO expired a few days ago
// TODO: $TODAY expires today
// TODO: $TOMORROW expires tomorrow
PHP

echo "1) before today's todo expires: only the past todos are reported, fills the result cache"
if ! assert_errors "$BEFORE_EXPIRY" expected-errors-before-expiry.json; then
    echo "FAILED: unexpected errors before the date is reached"
    exit 1
fi

echo "2) date is reached, file is unchanged and in the result cache: today's todo is reported additionally, tomorrow's is not"
if ! assert_errors "$AFTER_EXPIRY" expected-errors-after-expiry.json; then
    # tell a stale result cache apart from a broken test setup
    rm -rf tmp
    if assert_errors "$AFTER_EXPIRY" expected-errors-after-expiry.json; then
        echo "FAILED: the expired todo is only reported after clearing the result cache"
    else
        echo "FAILED: unexpected errors, even without a result cache"
    fi
    exit 1
fi

echo "OK"
