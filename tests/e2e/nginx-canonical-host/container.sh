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
    printf 'GET %s HTTP/1.0\r\nHost: %s\r\n\r\n' "$1" "$2" | nc -w 5 127.0.0.1 80 > "$3"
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
    host=$2
    code=$3
    out=$4
    i=0
    while [ "$i" -lt 30 ]; do
        http_get "$path" "$host" "$out"
        if status_is "$out" "$code"; then
            return 0
        fi
        sleep 0.1
        i=$((i + 1))
    done
    return 1
}

send_host() {
    /e2e/socketclient -socket "$SOCKET" -token "$TOKEN" \
        -action site.canonical-host -username webuser \
        -params "{\"username\":\"webuser\",\"host\":\"$1\"}"
}

expect_socket_failure() {
    label=$1
    host=$2
    want=$3
    if send_host "$host" >/tmp/socket.out 2>/tmp/socket.err; then
        printf 'not ok - %s (request succeeded)\n' "$label"
        failures=$((failures + 1))
        return
    fi
    check "$label" grep -Fq "$want" /tmp/socket.err
}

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
http_get / example.com /tmp/http-index
check 'site serves its index' status_is /tmp/http-index 200
http_get / www.example.com /tmp/http-www-baseline
check 'www form serves the site before setup' status_is /tmp/http-www-baseline 200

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

printf '%s\n' '--- prefer www through the socket ---'
check 'socket sets preferred domain' send_host 'www.example.com'
check 'vhost has the marked block' grep -Fq '# spikster-canonical-host-start' "$VHOST"
check 'nginx accepts the generated config' nginx -t
check 'bare form redirects' wait_for_status '/?a=1' example.com 301 /tmp/http-bare
check 'redirect keeps the scheme host path and query' header_has /tmp/http-bare 'Location: http://www.example.com/?a=1'
http_get / www.example.com /tmp/http-www
check 'preferred form is served' status_is /tmp/http-www 200
http_get / other.example.net /tmp/http-alias
check 'alias is not redirected' status_is /tmp/http-alias 200

printf '%s\n' '--- failed nginx test rolls back ---'
cp "$VHOST" /tmp/config.good
printf '\nbogus_directive_here;\n' >> "$VHOST"
cp "$VHOST" /tmp/config.broken
expect_socket_failure 'failed nginx test is reported' 'www.example.com' 'nginx config test failed'
check 'vhost is restored after failure' cmp -s /tmp/config.broken "$VHOST"
cp /tmp/config.good "$VHOST"
nginx -s reload

printf '%s\n' '--- input validation ---'
expect_socket_failure 'unsafe host is rejected' 'bad;domain' 'invalid domain'
check 'rejected input leaves the vhost alone' cmp -s /tmp/config.good "$VHOST"

printf '%s\n' '--- switch and reset ---'
check 'socket switches preference' send_host 'example.com'
check 'nginx accepts the switched config' nginx -t
check 'www form now redirects' wait_for_status '/?a=1' www.example.com 301 /tmp/http-www-switch
check 'switch keeps the query' header_has /tmp/http-www-switch 'Location: http://example.com/?a=1'

check 'socket clears the preference' send_host ''
check 'marked block is removed' vhost_lacks '# spikster-canonical-host-start' "$VHOST"
check 'nginx accepts the clean config' nginx -t
check 'www form is served again' wait_for_status / www.example.com 200 /tmp/http-www-clear

if [ "$failures" -ne 0 ]; then
    printf '%s nginx canonical host e2e check(s) failed.\n' "$failures"
    cat /tmp/daemon.log
    exit 1
fi
printf '%s\n' 'All nginx canonical host e2e checks passed.'
