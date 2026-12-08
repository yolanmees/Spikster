# Spikster docs

Spikster is a self hosted server control panel built with Laravel. One command installs the stack on a fresh Ubuntu VPS. The panel manages sites, databases, SSL, DNS, queue workers, deployments and monitoring from one web UI.

The v2 docs are written for the `v2-update` branch. The panel baseline is PHP 8.4. Sites can run PHP 8.1, 8.2, 8.3 or 8.4 side by side.

## Start here

1. [Install](install.md): one command on a fresh VPS.
2. [First site](first-site.md): create a site and deploy code.
3. [Databases](databases.md): MySQL databases and users.
4. [SSL and DNS](ssl-dns.md): certificates and records.
5. [Backups](backups.md): scheduled and on demand backups.
6. [Security](security.md): users, roles, access and hardening.
7. [Monitoring and tasks](monitoring.md): live stats, queue workers and long tasks.
8. [REST API](api.md): tokens, endpoints and Swagger.
9. [Upgrades](upgrades.md): updating the panel safely.
10. [Troubleshooting](troubleshooting.md): common problems.
11. [Release notes](release-notes.md): what shipped in v2.0.0.

## Before you start

You need a fresh Ubuntu 22.04, 24.04 or 25.10 VPS with at least 1 vCPU, 1 GB RAM and 10 GB disk. Open ports 22, 80 and 443 in your provider firewall. Point the domains you plan to host at the server IP.

Spikster is MIT licensed. There is no subscription and no built in billing. You own the server and the data.

## Help

Questions and bug reports belong in [GitHub issues](https://github.com/yolanmees/Spikster/issues). Read the [main README](../README.md) for the short feature list and project background.
