# Release notes

## Spikster 2.0.0

Spikster 2.0 is the first release of the v2 line. One command still installs the full stack on a fresh Ubuntu VPS, and the panel now runs on Laravel 12 with PHP 8.4 as the baseline. Sites can run PHP 8.1, 8.2, 8.3 and 8.4 side by side. The project stays free, self hosted and MIT licensed, with no built in billing.

### Platform and install

- Laravel 12, Livewire 3 and a PHP 8.4 panel baseline. jQuery is gone from the site pages.
- One command installer for Ubuntu 22.04, 24.04 and 25.10, with PHP 8.4 from sury where the distro does not ship it.
- First run setup wizard with a one time token link.
- The Go daemon replaces the old SSH shell scripts. Local work goes over a unix socket, remote servers over a TCP or SSH tunnel. The daemon supports self update.
- New documentation set with install, first site, databases, SSL and DNS, backups, security, monitoring, API, upgrades and troubleshooting.

### Sites and web server

- Site presets for Laravel, WordPress and static sites, private saved templates, site clone and preview URLs before the DNS switch.
- Preferred host, HTTP to HTTPS redirect, path redirects, maintenance mode with IP bypass, custom error pages, document root editor, suspend and reactivate.
- Per site nginx directives, headers, CORS, MIME types, upload and timeout limits, index order, directory listing and safe rewrite rules.
- HTTP/2 and HTTP/3 per site, with an nginx QUIC check before HTTP/3 is enabled and both flags available through the REST API.
- Safe `.htaccess` and `web.config` editing with backup and restore of saved versions.
- Bulk actions from the site list: PHP version, memory limit, execution time, upload and post limits, FPM restart, OPcache state, maintenance, request filters, page cache TTL, HTTPS redirect, SSL renewal, queue workers, backups and SSL renewal tracking.
- Long task list with progress and cancel, including bulk cancel for backups and SSL renewals.

### Domains, DNS and certificates

- Multi provider registrar layer with TransIP as the first driver. Domain availability, registration, transfer, nameserver changes and glue records work from the panel and the REST API.
- Punycode for IDN domains, purpose per domain, expiry warnings and wildcard aliases.
- Full DNS record set, zone templates, BIND import and export, DNSSEC, TSIG, secondary sync, conflict checks, change rollback and propagation checks against public resolvers.
- Cloudflare DNS sync, nameserver detection and one click record creation, with wildcard records included.
- Let's Encrypt certificates including wildcard and SAN with Cloudflare DNS validation, own PEM imports, hostname and chain checks, HSTS max age, minimum TLS version, revoke, replace and bulk renewal.
- Site certificates can also be applied to webmail, DAV and mail services.

### Databases, apps and deployments

- MySQL databases and users with read, write and admin rights through the panel and REST API, plus cloning, renaming and read only users.
- Point in time database restore replay to an exact second, selective backup restore and restore across servers.
- External database servers with connection tests and use in site databases.
- Replication health, drift detection, failover alerts through webhooks and incident runbooks.
- Git deployments with deploy keys, build commands, publish directories, pull request previews, zero downtime releases, publish on push and rollback.
- App catalog installs, extension discovery and install from the panel, composer per site, and WordPress modules, staging with domain replace, plugin and theme updates.

### Email

- Mailboxes, email domains, distribution lists, shared mailboxes with real Dovecot ACLs and delegation, plus webmail and CalDAV and CardDAV setup.
- DKIM keys, SPF and DMARC generation, spam quarantine, outbound limits, blocklists, message trace, IP reputation and mail queue search with hold and release.
- Mail protocol control per server and a mail certificate card with REST API support.

### Backups, files and remote access

- Scheduled and on demand backups with encryption, remote storage, selective restore, newest backup restore and migration import or export with dry run and preview.
- Migration import over SFTP, conflict checks, resync of databases and mailboxes, and restore of migration backups to another server.
- File manager with copy and move between sites, WebP and AVIF conversion, saved file scan results, integrity baseline and audit export.
- Site terminal with a real pseudo terminal, allowed commands, parent folder navigation, session timeouts and interactive read and write.

### Access, API and security

- Roles and fine grained permissions, 2FA with recovery codes and trusted devices, passkeys, OpenID Connect and SAML login.
- User invites, customer links for resellers, dashboard per role, site sharing and site transfer through the REST API.
- Hosting plans with quotas and safe upgrade or downgrade that refuses a downgrade below current use.
- REST API with Swagger across sites, DNS, certificates, databases, backups, mail, servers, mounts, users and bulk actions, with scoped tokens and signed webhooks with retry.
- Unified auth middleware, idempotency, IP allowlist, audit log, fail2ban and per site request filters.

### Monitoring and operations

- Live CPU, RAM, disk and load stats, public status page, per user alert switches and custom alert templates.
- Server disks, mounts and partitions with safe apply and remove, package and security update overview, diagnostics export and container management.
- Failover health, replica alerts and webhooks, queue workers and scheduled task automation.

### Docs and launch

- Ten page documentation set for v2 and v2 launch documentation in PR #319, included in the master merge.
- Roadmap at 100 percent, GitHub Pages site live, no open pull requests, and `v2-update` merged into `master`.

### Upgrade notes

- This is a major upgrade. Take a full backup and upgrade a staging server first when the daemon or nginx config is affected.
- Pull `v2-update`, run `composer install --no-dev`, `php artisan migrate --force`, `php artisan optimize:clear` and restart PHP FPM. The panel uses PHP 8.4.
- V1 SSH based integrations must move to the Go daemon or the REST API. Check custom shell scripts and API tokens before upgrading.

### Verification

- Install smoke test on clean Ubuntu 22.04 and 24.04 via workflow 194983787, both success at `1645139d`:
  - Ubuntu 22.04: run 47909551591, PHP 8.4.28 from sury, `php8.4-fpm`, all required systemd units active, daemon socket present, HTTP 200 on the first attempt.
  - Ubuntu 24.04: run 47909557336, same checks, HTTP 200 on the first attempt.
- Final checks before merge: clean tracked tree, 0 open PRs, Laravel and Nginx e2e green on `1645139d`, install smoke tests green on Ubuntu 22.04 and 24.04.
- Master merge pushed on 2026-12-07 21:32 CET as merge commit `1df6d4b1`. Remote `master` verified at that commit.
- Master CI (Laravel, run 47912786770, head `1df6d4b1`) completed success in 16m43s.
- Roadmap regenerated at 21:33 CET: 154 features, 100 percent, 0 open PRs.
- Tag `v2.0.0` created and GitHub Release published at https://github.com/yolanmees/Spikster/releases/tag/v2.0.0.

### Fixes after the release

- The WordPress module Vite bump from PR #320 was backported to `master` in PR #321 after the release. It closes the high advisories in the module build.
- The stars badge on the README was fixed in PR #322. It now points to the repository home and no longer returns 404.
- The published `v2.0.0` notes were updated on 8 December 2026 with these two fixes.
