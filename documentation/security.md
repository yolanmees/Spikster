# Security

Spikster ships with access control and server hardening. Keep the panel behind a strong admin account and update it regularly.

## Users and roles

Roles and permissions control what each user can do. Create a separate user for each person and give only the rights they need. Multi user access supports super admins, normal admins and limited roles.

Two factor authentication and WebAuthn passkeys are available. Use one of them for any account that can manage servers.

Invites use a one time link. Send the link directly to the new user and do not reuse it.

## Isolated sites

Each site runs under its own system user. The site terminal uses a jail with allowed commands only. File manager paths are checked so a site cannot escape its root.

## Server hardening

fail2ban is installed by the one command installer. The daemon listens on a local unix socket, not on a public port. The panel checks request filters, IP allowlists and idempotency keys for sensitive actions.

## Customer access

Reseller customers can be delegated sites. Sites can be shared with a user and moved to another customer. Customer management has no billing layer: Spikster is free and open source, and resellers handle their own billing.

## Safe habits

- Use a unique password for every panel user.
- Turn on two factor authentication.
- Keep SSH keys off shared machines.
- Review the role summary on the dashboard after adding users.

## Panel domain restriction

The panel can be locked to a set of allowed domains. When locked, the default vhost answers 444 on all requests except /.well-known/acme-challenge, so certbot renewal keeps working. Direct IP access stops working. Verify the chosen domain loads before you switch. If it does not load, roll back to open mode.
