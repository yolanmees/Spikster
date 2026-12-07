# Install

Spikster installs on a clean Ubuntu VPS. The installer sets up nginx, PHP, MySQL, Redis and the panel services.

## Requirements

- Ubuntu 22.04, 24.04 or 25.10
- 1 vCPU, 1 GB RAM, 10 GB disk
- Ports 22, 80 and 443 open
- Root access over SSH

The installer adds a 2 GB swap file when the server has none. This keeps Composer usable on small VPS instances.

## One command install

SSH into the server as root and run:

```bash
curl -fsSL https://raw.githubusercontent.com/yolanmees/Spikster/v2-update/install.sh | bash
```

Or clone the repository and run the script locally:

```bash
bash install.sh
```

The script installs the system packages, picks the right PHP source for the OS, sets up the database, installs the Laravel app and starts the daemon and workers.

## After install

The installer prints two URLs:

```text
Panel URL:   http://<your-server-ip>
Setup URL:   http://<your-server-ip>/setup/<token>
```

Open the setup URL first. Create the admin account there. The setup token is shown only once, so save it until setup is done.

Then sign in at the panel URL and add your first server if it is not connected yet. Continue with [First site](first-site.md).

## What runs on the server

| Service | Purpose |
|---|---|
| nginx | Web server for the panel and managed sites |
| PHP FPM 8.1 to 8.4 | Site runtimes, panel uses 8.4 |
| MySQL | Panel data and site databases |
| Redis | Cache and queues |
| Go daemon | System work through a local unix socket |
| queue workers | Background jobs such as deploys and backups |

## Install notes

The panel uses PHP 8.4. On Ubuntu 22.04 and 24.04 the installer adds the sury repository for PHP 8.4. Older PHP versions remain available for sites.

Do not run the installer on a server that already hosts sites with another panel. Use a fresh machine.
