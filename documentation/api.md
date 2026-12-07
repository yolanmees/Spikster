# REST API

Spikster exposes a REST API with Swagger documentation. Use it for scripts, CI pipelines and your own tools.

## Authentication

Create an API token for a user, then send it as a bearer token:

```bash
curl -H "Authorization: Bearer <token>" https://<panel>/api/sites
```

Tokens inherit the rights of the user. Create a separate user with a narrow role for automation.

## What is available

The API covers sites, databases, SSL, DNS, files, deployments, servers, disks and mounts, backups, migrations, queue workers, security scans, mail, hosting plans, customers, users and roles. New endpoints ship with Swagger annotations and tests.

Sensitive write endpoints use idempotency keys. Send the same key when you retry a request so a retry cannot run the action twice.

## Swagger

Open `/api/documentation` on your panel for the generated reference. Each endpoint lists its path, parameters and response shape.

## Example

List sites:

```bash
curl -s -H "Authorization: Bearer <token>" \
  https://<panel>/api/sites | jq '.data[].domain'
```

Refer to Swagger for exact request bodies. The docs in this folder describe concepts, while Swagger describes the current contract.
