# Daemon socket flow test

`socket-flow-test.sh` runs the daemon unix socket flow end to end. The daemon,
its auth token, the shell commands it calls and the audit log all live inside a
throwaway container, so nothing under `/etc` or `/home` on the host changes.

Run it from the repo root:

```bash
bash daemon/scripts/socket-flow-test.sh
```

It needs `podman` or `docker` and the Go toolchain. The first available runtime
is used. Override it with `SOCKET_TEST_RUNTIME=docker`, and override the image
with `SOCKET_TEST_IMAGE=php:8.4-cli`.

The script sets `SPIKSTER_SOCKET_PATH` for both the daemon and the client, then
checks:

- a wrong token is rejected as `unauthorized`
- `metrics` returns success
- `site.create` returns success
- `site.delete` returns success
- all three actions appear with `OK` in the audit log, with no `ERR` entries

The token is generated fresh on every run and is never printed or stored in the
repo.
