#!/usr/bin/env bash
set -euo pipefail

# Reproducible build of the spikster daemon binary for Linux amd64.
# Usage: ./daemon/scripts/build-release.sh [version]
VERSION="${1:-2.0.0}"
cd "$(dirname "$0")/.."

CGO_ENABLED=0 GOOS=linux GOARCH=amd64 \
  go build -trimpath -ldflags="-s -w -X main.version=${VERSION}" \
  -o spikster-linux-amd64 ./cmd

sha256sum spikster-linux-amd64 > spikster-linux-amd64.sha256
echo "Built spikster-linux-amd64 (${VERSION})"
cat spikster-linux-amd64.sha256