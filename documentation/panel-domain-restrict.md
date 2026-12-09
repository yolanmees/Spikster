# Plan: Restrict panel to allowed domains

Status: design updated 2026-12-10 with Yolan decisions. Ready for review.

## Goal

Make the panel reachable only through one allowed domain. No access by IP or default catch all. Default stays open as today.

## Decisions (Yolan 2026-12-09)

1. One domain at a time. No multi domain list.
2. Setting is global. Not per server.
3. Roll out through both nginx template and daemon command. Use each where it fits best.

## Settings

Add a global panel setting named allowed_panel_domain. It stores one domain string. Empty means allow all, current behavior. Turning it on locks the panel to that domain.

## Nginx default vhost

When enabled, the default server block answers 444 on every request except /.well-known/acme-challenge. This keeps certbot renewal working. A separate server block listens for the allowed domain and serves the panel.

## Daemon support

The daemon applies the nginx template change and reloads nginx. It also reverts to open mode on rollback. PHP side only stores the setting and calls the daemon.

## UI flow

Show a warning before enable. Plain text: direct IP access will stop working. Verify the chosen domain loads before the switch. If it does not load, roll back to open mode.

## Verification step

Before switching, the panel checks that the chosen domain resolves and returns the panel. If the check fails, keep open mode and show the error.

## Rollback

If the domain does not load after switch, revert to open mode and restore the default vhost.

## Security docs

Document the new setting, the 444 behavior, the acme exception, and the verification and rollback steps.
