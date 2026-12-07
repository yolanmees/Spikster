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

header_has() {
    grep -Fq "$2" "$1"
}

vhost_lacks() {
    ! grep -Fq "$1" "$2"
}

wait_for_status() {
    path=$1
    code=$2
    out=$3
    i=0
    while [ "$i" -lt 30 ]; do
        http_get "$path" "$out"
        if status_is "$out" "$code"; then
            return 0
        fi
        sleep 0.1
        i=$((i + 1))
    done
    return 1
}

send_redirects() {
    /e2e/socketclient -socket "$SOCKET" -token "$TOKEN" \
        -action site.redirects -username webuser -redirects "$1"
}

expect_socket_failure() {
    label=$1
    rules=$2
    want=$3
    if send_redirects "$rules" >/tmp/socket.out 2>/tmp/socket.err; then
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

printf '%s\n' '--- set redirects through the socket ---'
rules='[{"source":"/old","target":"/new","type":301},{"source":"/blog*","target":"/articles","type":302},{"source":"/docs","target":"https://example.org/docs","type":301}]'
check 'socket sets redirects' send_redirects "$rules"
check 'vhost has the marked block' grep -Fq '# spikster-redirects-start' "$VHOST"
check 'nginx accepts the generated config' nginx -t

check 'exact redirect returns 301' wait_for_status '/old?a=1' 301 /tmp/http-old
check 'exact redirect keeps the query' header_has /tmp/http-old '/new?a=1'
check 'wildcard redirect returns 302' wait_for_status '/blog/post?x=2' 302 /tmp/http-blog
check 'wildcard redirect keeps the path and query' header_has /tmp/http-blog '/articles/post?x=2'
check 'external redirect returns 301' wait_for_status '/docs?a=1' 301 /tmp/http-docs
check 'external redirect keeps the query' header_has /tmp/http-docs 'https://example.org/docs?a=1'
http_get / /tmp/http-plain
check 'unmatched path is still served' status_is /tmp/http-plain 200

printf '%s\n' '--- failed nginx test rolls back ---'
cp "$VHOST" /tmp/config.good
printf '\nbogus_directive_here;\n' >> "$VHOST"
cp "$VHOST" /tmp/config.broken
expect_socket_failure 'failed nginx test is reported' "$rules" 'nginx config test failed'
check 'vhost is restored after failure' cmp -s /tmp/config.broken "$VHOST"
cp /tmp/config.good "$VHOST"
nginx -s reload

printf '%s\n' '--- input validation ---'
expect_socket_failure 'unsafe source is rejected' '[{"source":"/old; return 200","target":"/new","type":301}]' 'invalid redirect source'
expect_socket_failure 'bad type is rejected' '[{"source":"/old","target":"/new","type":307}]' 'invalid redirect type'
check 'rejected input leaves the vhost alone' cmp -s /tmp/config.good "$VHOST"

printf '%s\n' '--- replace and remove redirects ---'
check 'socket replaces redirects' send_redirects '[{"source":"/docs","target":"/new","type":301}]'
check 'nginx accepts the replaced config' nginx -t
check 'old redirect is gone' wait_for_status '/old?a=1' 404 /tmp/http-old-gone
check 'remaining redirect works' wait_for_status '/docs?a=1' 301 /tmp/http-docs-kept

check 'socket removes all redirects' send_redirects '[]'
check 'marked block is removed' vhost_lacks '# spikster-redirects-start' "$VHOST"
check 'nginx accepts the clean config' nginx -t
check 'last redirect is gone' wait_for_status '/docs?a=1' 404 /tmp/http-docs-gone

if [ "$failures" -ne 0 ]; then
    printf '%s nginx redirects e2e check(s) failed.\n' "$failures"
    cat /tmp/daemon.log
    exit 1
fi
printf '%s\n' 'All nginx redirects e2e checks passed.'
