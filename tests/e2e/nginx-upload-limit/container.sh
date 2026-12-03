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

post_body() {
    size=$1
    out=$2
    dd if=/dev/zero bs=1024 count="$size" 2>/dev/null | \
        curl -s -o /dev/null -w '%{http_code}' -X POST --data-binary @- http://127.0.0.1:80/ > "$out" || true
}

status_is() {
    grep -qF "$2" "$1"
}

wait_for_status() {
    size=$1
    code=$2
    out=$3
    i=0
    while [ "$i" -lt 30 ]; do
        post_body "$size" "$out"
        if status_is "$out" "$code"; then
            return 0
        fi
        sleep 0.1
        i=$((i + 1))
    done
    return 1
}

vhost_lacks() {
    ! grep -Fq "$1" "$2"
}

send_limit() {
    /e2e/socketclient -socket "$SOCKET" -token "$TOKEN" \
        -action site.nginx-upload-limit \
        -params "{\"username\":\"webuser\",\"limit\":\"$1\"}"
}

expect_socket_failure() {
    label=$1
    limit=$2
    want=$3
    if send_limit "$limit" >/tmp/socket.out 2>/tmp/socket.err; then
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

printf '%s\n' '--- set the limit through the socket ---'
check 'socket sets a 64K limit' send_limit 64K
check 'vhost has the marked block' grep -Fq '# spikster-upload-limit-start' "$VHOST"
check 'nginx accepts the generated config' nginx -t
check 'small upload is accepted' wait_for_status 32 405 /tmp/http-small
check 'large upload is rejected' wait_for_status 128 413 /tmp/http-large

printf '%s\n' '--- failed nginx test rolls back ---'
cp "$VHOST" /tmp/config.good
printf '\nbogus_directive_here;\n' >> "$VHOST"
cp "$VHOST" /tmp/config.broken
expect_socket_failure 'failed nginx test is reported' 1M 'nginx config test failed'
check 'vhost is restored after failure' cmp -s /tmp/config.broken "$VHOST"
cp /tmp/config.good "$VHOST"
nginx -s reload

printf '%s\n' '--- input validation ---'
expect_socket_failure 'unsafe limit is rejected' '64K; deny all;' 'invalid upload limit'
check 'rejected input leaves the vhost alone' cmp -s /tmp/config.good "$VHOST"

printf '%s\n' '--- replace and clear ---'
check 'socket replaces the limit' send_limit 1M
check 'nginx accepts the replaced config' nginx -t
check 'new limit allows a larger upload' wait_for_status 128 405 /tmp/http-replaced

check 'socket clears the limit' send_limit ''
check 'marked block is removed' vhost_lacks '# spikster-upload-limit-start' "$VHOST"
check 'nginx accepts the clean config' nginx -t
check 'upload is allowed again' wait_for_status 128 405 /tmp/http-cleared

if [ "$failures" -ne 0 ]; then
    printf '%s nginx upload limit e2e check(s) failed.\n' "$failures"
    cat /tmp/daemon.log
    exit 1
fi
printf '%s\n' 'All nginx upload limit e2e checks passed.'
