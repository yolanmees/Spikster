# Nginx canonical host e2e

Checks the preferred domain flow with a real nginx binary. The daemon edits a
vhost through its unix socket, and nginx serves requests with both the www and
bare form of the site domain.

Run:

```sh
CONTAINER_ENGINE=podman tests/e2e/nginx-canonical-host/run.sh
```

The test verifies the redirect, that aliases are not redirected, a failed
nginx test rollback, input validation, switching preference and reset.
