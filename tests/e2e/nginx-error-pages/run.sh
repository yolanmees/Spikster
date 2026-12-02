#!/usr/bin/env bash
# End to end test of the daemon error page flow against a real nginx binary.
# The host has no nginx, so the daemon, nginx and the socket client run in one
# container. Every nginx -t in this test is executed by the real nginx binary.
set -euo pipefail

here=$(cd "$(dirname "$0")" && pwd)
repo=$(cd "$here/../../.." && pwd)
engine=${CONTAINER_ENGINE:-podman}
image=${NGINX_IMAGE:-docker.io/library/nginx:alpine}

for tool in "$engine" go; do
    if ! command -v "$tool" >/dev/null 2>&1; then
        echo "missing required tool: $tool" >&2
        exit 1
    fi
done

work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT

mkdir -p "$work/root"
cp "$here/container.sh" "$here/nginx.conf" "$here/site.conf" "$here/fake-systemctl" "$work/root/"

# A fresh token per run. It is never stored in the repository.
od -An -tx1 -N16 /dev/urandom | tr -d ' \n' > "$work/root/token"

# Static binaries so the daemon also runs on Alpine (musl).
(cd "$repo/daemon" && CGO_ENABLED=0 go build -o "$work/root/spikster" ./cmd)
(cd "$here/socketclient" && CGO_ENABLED=0 go build -o "$work/root/socketclient" .)

chmod +x "$work/root/container.sh" "$work/root/fake-systemctl"

echo "Running nginx error page e2e in $image with $engine"
"$engine" run --rm --name spikster-nginx-error-pages \
    -v "$work/root:/e2e" "$image" sh /e2e/container.sh
