# Plan: Restrict panel to allowed domains

Status: design for review. No code yet.

## Goal

Make the panel reachable only through an allowed domain or subdomain. No access by IP or default catch all. Default stays open as today.

## Settings

Add a panel setting named allowed_panel_domains. It stores a list of domains. Empty means allow all, current behavior. Turning it on locks the panel to those domains.

## Nginx default vhost

When enabled, the default server block answers 444 on every request except /.well-known/acme-challenge. This keeps certbot renewal working. A separate server block listens for the allowed domains and serves the panel.

## UI flow

Show a warning before enable. Plain text: direct IP access will stop working. Verify the chosen domain loads before the switch. If it does not load, roll back to open mode.

## Verification step

Before switching, the panel checks that the chosen domain resolves and returns the panel. If the check fails, keep open mode and show the error.

## Rollback

If the domain does not load after switch, revert to open mode and restore the default vhost.

## Security docs

Document the new setting, the 444 behavior, the acme exception, and the verification and rollback steps.

## Open questions

1. Should multiple domains be allowed at once or one at a time?
2. Should the setting be global or per server?
3. Where should the nginx template live: install.sh only or also a daemon command?
