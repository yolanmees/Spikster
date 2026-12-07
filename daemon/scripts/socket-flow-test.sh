#!/usr/bin/env bash
# Repeatable end to end test for the Spikster daemon unix socket.
#
# The daemon, its auth token, the shell commands it calls and the audit log all
# live inside a throwaway container. Nothing under /etc or /home on the host is
# touched. Only the daemon binary is built on the host.
#
# Usage:
#   bash daemon/scripts/socket-flow-test.sh
#   SOCKET_TEST_RUNTIME=docker bash daemon/scripts/socket-flow-test.sh
#   SOCKET_TEST_IMAGE=php:8.4-cli bash daemon/scripts/socket-flow-test.sh
#
# Checks: bad token is rejected, metrics works, site.create works,
# site.delete works, and all three actions appear as OK in the audit log.
set -euo pipefail

ROOT="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd)"
DAEMON_DIR="$ROOT/daemon"

RUNTIME="${SOCKET_TEST_RUNTIME:-}"
if [[ -z "$RUNTIME" ]]; then
    for candidate in podman docker; do
        if command -v "$candidate" >/dev/null 2>&1; then
            RUNTIME="$candidate"
            break
        fi
    done
fi
if [[ -z "$RUNTIME" ]]; then
    echo "Need podman or docker to run the socket flow test." >&2
    exit 1
fi

# PHP 8.4 is the baseline. The PHP here only runs the tiny socket client.
IMAGE="${SOCKET_TEST_IMAGE:-docker.io/library/php:8.4-cli}"
SOCK="/tmp/spikster-flow/spikster.sock"

WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

mkdir -p "$WORK"/{bin,etc-spikster,run,stubs,home} \
         "$WORK"/nginx/{sites-available,sites-enabled,spikster} \
         "$WORK"/php-pool

# Fresh token for every run. Never stored in the repo and never printed.
if command -v openssl >/dev/null 2>&1; then
    openssl rand -hex 32 > "$WORK/etc-spikster/daemon.token"
else
    printf '%s' "socket-flow-$$-$(date +%s%N)" | sha256sum | cut -d' ' -f1 > "$WORK/etc-spikster/daemon.token"
fi
chmod 600 "$WORK/etc-spikster/daemon.token"

# Stub every external command site.create and site.delete call.
# id must report "user not found", chpasswd must drain stdin.
STUB='#!/bin/sh
case "$0" in
  */id) exit 1 ;;
  */chpasswd) cat >/dev/null ;;
esac
exit 0
'
for cmd in id useradd userdel chpasswd chown chmod find mysql nginx systemctl; do
    printf '%s' "$STUB" > "$WORK/stubs/$cmd"
    chmod 700 "$WORK/stubs/$cmd"
done

cat > "$WORK/client.php" <<'PHP'
<?php
// Minimal daemon socket client. Never prints the token.
$socket = getenv('SPIKSTER_SOCKET_PATH') ?: '/tmp/spikster-flow/spikster.sock';
$token = trim(file_get_contents('/etc/spikster/daemon.token'));
$action = $argv[1] ?? 'metrics';
$params = json_decode($argv[2] ?? '{}');
$bad = ($argv[3] ?? '') === 'bad-token';

$s = stream_socket_client('unix://' . $socket, $errno, $errstr, 5);
if (!$s) {
    fwrite(STDERR, "connect failed: {$errstr}\n");
    exit(1);
}
fwrite($s, 'TOKEN ' . ($bad ? 'wrong-token' : $token) . "\n");
fwrite($s, json_encode(['action' => $action, 'params' => $params]) . "\n");
$out = '';
while (!feof($s)) {
    $out .= fread($s, 8192);
}
echo trim($out), "\n";
PHP

cat > "$WORK/flow.sh" <<'SH'
#!/bin/sh
set -eu
SOCK="${SPIKSTER_SOCKET_PATH:-/tmp/spikster-flow/spikster.sock}"
LOG=/var/log/spikster-daemon.log
fail() { echo "FAIL: $1" >&2; exit 1; }

/opt/spikster-bin/spikster daemon >/tmp/spikster-daemon.out 2>&1 &
DPID=$!
trap 'kill "$DPID" 2>/dev/null || true' EXIT

i=0
while [ ! -S "$SOCK" ] && [ "$i" -lt 100 ]; do
    sleep 0.1
    i=$((i + 1))
done
[ -S "$SOCK" ] || { cat /tmp/spikster-daemon.out; fail "no socket at $SOCK"; }

BAD=$(php /opt/client.php metrics '{}' bad-token)
echo "$BAD" | grep -q '"success":false' || fail "bad token was accepted"
echo "$BAD" | grep -qi 'unauthorized' || fail "bad token response has no unauthorized error"

METRICS=$(php /opt/client.php metrics '{}')
echo "$METRICS" | grep -q '"success":true' || fail "metrics failed: $METRICS"

CREATE=$(php /opt/client.php site.create '{"username":"sockettest","domain":"socket.test","password":"socket-pass","db_name":"socketdb","db_pass":"socket-pass","db_root":"socket-pass","php":"8.4"}')
echo "$CREATE" | grep -q '"success":true' || fail "site.create failed: $CREATE"

DELETE=$(php /opt/client.php site.delete '{"username":"sockettest","db_name":"socketdb","db_root":"socket-pass","php":"8.4"}')
echo "$DELETE" | grep -q '"success":true' || fail "site.delete failed: $DELETE"

[ -f "$LOG" ] || fail "audit log missing"
grep -q 'action=metrics' "$LOG" || fail "metrics missing from audit log"
grep -q 'action=site.create' "$LOG" || fail "site.create missing from audit log"
grep -q 'action=site.delete' "$LOG" || fail "site.delete missing from audit log"
if grep -q 'ERR:' "$LOG"; then
    fail "audit log contains an ERR entry"
fi

echo "bad token: OK"
echo "metrics: OK"
echo "site.create: OK"
echo "site.delete: OK"
echo "audit log: OK"
echo "SOCKET FLOW OK"
SH

echo "Building daemon..."
( cd "$DAEMON_DIR" && go build -o "$WORK/bin/spikster" ./cmd )

echo "Running socket flow in $RUNTIME ($IMAGE)..."
"$RUNTIME" run --rm \
    -v "$WORK/bin:/opt/spikster-bin:ro" \
    -v "$WORK/etc-spikster:/etc/spikster" \
    -v "$WORK/run:/tmp/spikster-flow" \
    -v "$WORK/stubs:/opt/spikster-stubs:ro" \
    -v "$WORK/nginx/sites-available:/etc/nginx/sites-available" \
    -v "$WORK/nginx/sites-enabled:/etc/nginx/sites-enabled" \
    -v "$WORK/nginx/spikster:/etc/nginx/spikster" \
    -v "$WORK/php-pool:/etc/php/8.4/fpm/pool.d" \
    -v "$WORK/home:/home" \
    -v "$WORK/client.php:/opt/client.php:ro" \
    -v "$WORK/flow.sh:/opt/flow.sh:ro" \
    -e "SPIKSTER_SOCKET_PATH=$SOCK" \
    -e PATH=/opt/spikster-stubs:/usr/local/bin:/usr/bin:/bin \
    "$IMAGE" sh /opt/flow.sh
