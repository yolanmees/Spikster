#!/bin/bash
# Tests the daemon install steps in install.sh.
set -euo pipefail
cd "$(dirname "$0")/../.."

failures=0
check() {
    local label="$1"
    shift
    if "$@"; then
        echo "ok - $label"
    else
        echo "not ok - $label"
        failures=$((failures + 1))
    fi
}

go_version=$(awk '/^go /{print $2}' daemon/go.mod)

check "install.sh parses" bash -n install.sh
check "daemon builds from source" grep -q 'go build -o spikster-daemon ./cmd' install.sh
check "go toolchain matches daemon go.mod" grep -q "go${go_version}.linux" install.sh
check "daemon build failure stops install" grep -q 'Could not build the Spikster daemon' install.sh
check "no separate agent binary copy" bash -c "! grep -q 'spikster-agent/spikster-agent' install.sh"
check "no separate agent unit" bash -c "! grep -q 'spikster-agent.service' install.sh"

if [[ $failures -eq 0 ]]; then
    echo "All daemon install checks passed."
else
    echo "$failures daemon install check(s) failed."
    exit 1
fi
