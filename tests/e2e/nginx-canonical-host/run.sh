#!/usr/bin/env bash
# End to end test of the preferred domain flow against a real nginx binary.
# The daemon, nginx and the socket client run in one container so every
# nginx -t in this test uses the real binary.
set -euo pipefail

here=$(cd "$(dirname "$0")" && pwd)
repo=$(cd "$here/../../.." && pwd)
shared="$here/../nginx-redirects"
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
cp "$here/container.sh" "$shared/nginx.conf" "$shared/site.conf" "$shared/fake-systemctl" "$work/root/"

# A fresh token per run. It is never stored in the repository.
od -An -tx1 -N16 /dev/urandom | tr -d ' \n' > "$work/root/token"

# Static binaries so the daemon also runs on Alpine (musl).
(cd "$repo/daemon" && CGO_ENABLED=0 go build -o "$work/root/spikster" ./cmd)
(cd "$shared/socketclient" && CGO_ENABLED=0 go build -o "$work/root/socketclient" .)

chmod +x "$work/root/container.sh" "$work/root/fake-systemctl"

echo "Running nginx canonical host e2e in $image with $engine"
"$engine" run --rm --name spikster-nginx-canonical-host \
    -v "$work/root:/e2e" "$image" sh /e2e/container.sh
