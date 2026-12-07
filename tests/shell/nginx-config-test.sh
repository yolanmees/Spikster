#!/bin/bash
# Tests the nginx panel config that install.sh generates.
set -euo pipefail
cd "$(dirname "$0")/../.."

tmp=$(mktemp)
trap 'rm -f "$tmp"' EXIT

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

# The heredoc must stay unquoted so ${PHP_SOCK_VER} expands.
check "nginx heredoc is unquoted" grep -q "sites-enabled/spikster-panel << NGINX$" install.sh

block=$(sed -n '/sites-enabled\/spikster-panel << /,/^NGINX$/p' install.sh)
if [[ -z "$block" ]]; then
    echo "not ok - nginx block not found"
    exit 1
fi

rendered=$(printf '%s\n' "$block" | sed "s#/etc/nginx/sites-enabled/spikster-panel#${tmp}#")
PHP_SOCK_VER=8.4 eval "$rendered"

check "fastcgi passes the real PHP socket" grep -q "fastcgi_pass unix:/var/run/php/php8.4-fpm.sock;" "$tmp"
check "no literal version variable left" bash -c "! grep -q 'PHP_SOCK_VER' '$tmp'"
check "try_files keeps nginx variables" grep -q 'try_files $uri /index.php?$query_string;' "$tmp"
check "script filename keeps nginx variables" grep -q 'SCRIPT_FILENAME $realpath_root$fastcgi_script_name;' "$tmp"

if command -v nginx >/dev/null 2>&1; then
    check "nginx accepts the config" nginx -t -c "$tmp"
fi

if [[ $failures -eq 0 ]]; then
    echo "All nginx config checks passed."
else
    echo "$failures nginx config check(s) failed."
    exit 1
fi
