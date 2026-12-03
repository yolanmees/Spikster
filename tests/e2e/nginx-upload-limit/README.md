# Nginx upload limit e2e

Checks the `site.nginx-upload-limit` daemon action against a real nginx binary.
The daemon, nginx and the socket client run in one container so every `nginx -t`
call in the test uses the real binary.

Run locally with `CONTAINER_ENGINE=podman tests/e2e/nginx-upload-limit/run.sh`.
