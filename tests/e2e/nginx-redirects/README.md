# Nginx redirects e2e

This test checks the daemon URL redirect flow against a real nginx binary. It
sets exact, wildcard and external redirects through the daemon unix socket,
runs `nginx -t`, sends real HTTP requests and checks that a failed config test
rolls the vhost back.

Run it on a machine with a container engine and Go:

```bash
tests/e2e/nginx-redirects/run.sh
```

Use `CONTAINER_ENGINE=docker` for Docker or `NGINX_IMAGE` to pick another nginx
image. The default engine is podman and the default image is nginx alpine.

The host needs no nginx install. The script builds a static daemon binary and a
small socket client, creates a random token, and runs both inside one container
together with nginx. Nothing from the test is installed on the host.
