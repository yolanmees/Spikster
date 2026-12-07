#!/bin/bash
# Tests the PHP version choice used by install.sh.
set -euo pipefail
cd "$(dirname "$0")/../.."

source <(sed -n '/^# BEGIN PHP VERSION DETECTION/,/^# END PHP VERSION DETECTION/p' install.sh)

failures=0

check() {
    local label="$1" expected="$2" codename="$3" native="$4" actual
    actual=$(choose_php_version "$codename" $native) || actual="none"
    if [[ "$actual" == "$expected" ]]; then
        echo "ok - $label"
    else
        echo "not ok - $label: expected [$expected], got [$actual]"
        failures=$((failures + 1))
    fi
}

check "Ubuntu 24.04 native 8.3 picks sury 8.4" "sury 8.4" noble "8.3"
check "Ubuntu 22.04 native 8.3 picks sury 8.4" "sury 8.4" jammy "8.3"
check "native 8.4 stays native" "native 8.4" noble "8.4 8.3"
check "25.10 native 8.4 stays native" "native 8.4" resolute "8.4"
check "other distro native 8.3 keeps fallback" "native 8.3" bookworm "8.3"
check "other distro without 8.4 or 8.3 fails" "none" bookworm "8.2"

if [[ $failures -eq 0 ]]; then
    echo "All PHP version checks passed."
else
    echo "$failures PHP version check(s) failed."
fi
exit $failures
