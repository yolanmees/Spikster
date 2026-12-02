#!/bin/sh
# Runs inside the nginx container. All nginx -t calls use the real nginx binary.
set -eu

TOKEN=$(cat /e2e/token)
VHOST=/etc/nginx/sites-available/webuser.conf
SOCKET=/run/spikster/spikster.sock
failures=0

check() {
    label=$1
    shift
    if "$@"; then
        printf 'ok - %s\n' "$label"
    else
        printf 'not ok - %s\n' "$label"
        failures=$((failures + 1))
    fi
}

http_get() {
    printf 'GET %s HTTP/1.0\r\nHost: example.com\r\n\r\n' "$1" | nc -w 5 127.0.0.1 80 > "$2"
}

status_is() {
    grep -q "^HTTP/1.1 $2 " "$1"
}

body_has() {
    grep -Fq "$2" "$1"
}

body_lacks() {
    ! grep -Fq "$2" "$1"
}

# nginx -s reload is asynchronous, so wait for the new workers to answer.
wait_for_body() {
    path=$1
    text=$2
    out=$3
    i=0
    while [ "$i" -lt 30 ]; do
        http_get "$path" "$out"
        if grep -Fq "$text" "$out"; then
            return 0
        fi
        sleep 0.1
        i=$((i + 1))
    done
    return 1
}

wait_for_no_body() {
    path=$1
    text=$2
    out=$3
    i=0
    while [ "$i" -lt 30 ]; do
        http_get "$path" "$out"
        if ! grep -Fq "$text" "$out"; then
            return 0
        fi
        sleep 0.1
        i=$((i + 1))
    done
    return 1
}

send_pages() {
    /e2e/socketclient -socket "$SOCKET" -token "$TOKEN" \
        -action site.error-pages -username webuser -pages "$1"
}

expect_socket_failure() {
    label=$1
    pages=$2
    want=$3
    if send_pages "$pages" >/tmp/socket.out 2>/tmp/socket.err; then
        printf 'not ok - %s (request succeeded)\n' "$label"
        failures=$((failures + 1))
        return
    fi
    check "$label" grep -Fq "$want" /tmp/socket.err
}

# Install the test root. The daemon uses these real absolute paths.
mkdir -p /etc/nginx/sites-available /etc/nginx/sites-enabled /etc/spikster \
    /home/webuser/web/public /usr/local/bin /var/log/nginx /run/spikster
cp /e2e/nginx.conf /etc/nginx/nginx.conf
cp /e2e/site.conf "$VHOST"
ln -sf ../sites-available/webuser.conf /etc/nginx/sites-enabled/webuser.conf
cp /e2e/token /etc/spikster/daemon.token
chmod 600 /etc/spikster/daemon.token
cp /e2e/fake-systemctl /usr/local/bin/systemctl
chmod +x /usr/local/bin/systemctl
printf 'spikster e2e site\n' > /home/webuser/web/public/index.html

printf '%s\n' '--- baseline ---'
check 'nginx accepts the initial config' nginx -t
nginx
http_get / /tmp/http-index
check 'site serves its index' status_is /tmp/http-index 200
check 'site serves the expected body' body_has /tmp/http-index 'spikster e2e site'

printf '%s\n' '--- daemon socket ---'
SPIKSTER_SOCKET_PATH=$SOCKET /e2e/spikster daemon >/tmp/daemon.log 2>&1 &
i=0
while [ ! -S "$SOCKET" ] && [ "$i" -lt 50 ]; do
    sleep 0.1
    i=$((i + 1))
done
check 'daemon opens the unix socket' test -S "$SOCKET"
if [ ! -S "$SOCKET" ]; then
    cat /tmp/daemon.log
    exit 1
fi

printf '%s\n' '--- set error pages through the socket ---'
check 'socket sets a 404 page' send_pages '{"404":"<h1>E2E missing</h1>"}'
check 'vhost has the marked block' grep -Fq '# spikster-error-pages-start' "$VHOST"
check 'fastcgi intercept is enabled' grep -Fq 'fastcgi_intercept_errors on;' "$VHOST"
check 'page is written outside the web root' grep -Fq 'E2E missing' /home/webuser/.spikster/errors/404.html
check 'nginx accepts the generated config' nginx -t

check 'missing path serves the custom page' wait_for_body /nope 'E2E missing' /tmp/http-404
check 'missing path returns 404' status_is /tmp/http-404 404
http_get /__spikster_error/404.html /tmp/http-internal
# A direct request to the internal URI is an error, never a 200 page.
# nginx answers it with 404 and reuses the custom 404 page for that response.
check 'internal error URI is not public' status_is /tmp/http-internal 404

printf '%s\n' '--- update error pages ---'
check 'socket updates pages' send_pages '{"404":"<h1>E2E second</h1>","403":"<h1>E2E denied</h1>","502":"<h1>E2E bad gateway</h1>","503":"<h1>E2E down</h1>","504":"<h1>E2E timeout</h1>"}'
check 'nginx accepts the updated config' nginx -t
check 'updated page is served' wait_for_body /nope 'E2E second' /tmp/http-second
check '503 page is written' grep -Fq 'E2E down' /home/webuser/.spikster/errors/503.html
check '403 page is written' grep -Fq 'E2E denied' /home/webuser/.spikster/errors/403.html
check '502 page is written' grep -Fq 'E2E bad gateway' /home/webuser/.spikster/errors/502.html
check '504 page is written' grep -Fq 'E2E timeout' /home/webuser/.spikster/errors/504.html

printf '%s\n' '--- failed nginx test rolls back ---'
cp "$VHOST" /tmp/config.good
printf '\nbogus_directive_here;\n' >> "$VHOST"
cp "$VHOST" /tmp/config.broken
expect_socket_failure 'failed nginx test is reported' '{"404":"<h1>E2E rollback</h1>"}' 'nginx config test failed'
check 'vhost is restored after failure' cmp -s /tmp/config.broken "$VHOST"
cp /tmp/config.good "$VHOST"
nginx -s reload

printf '%s\n' '--- input validation ---'
expect_socket_failure 'unknown status is rejected' '{"418":"not allowed"}' 'invalid error page status'
check 'rejected input leaves the vhost alone' cmp -s /tmp/config.good "$VHOST"

printf '%s\n' '--- remove error pages ---'
check 'socket removes pages' send_pages '{}'
check 'marked block is removed' body_lacks "$VHOST" '# spikster-error-pages-start'
check 'old page file is removed' test ! -e /home/webuser/.spikster/errors/404.html
check 'custom page is gone' wait_for_no_body /nope 'E2E second' /tmp/http-default
check 'default 404 returns' status_is /tmp/http-default 404

if [ "$failures" -ne 0 ]; then
    printf '%s nginx error page e2e check(s) failed.\n' "$failures"
    cat /tmp/daemon.log
    exit 1
fi
printf '%s\n' 'All nginx error page e2e checks passed.'
