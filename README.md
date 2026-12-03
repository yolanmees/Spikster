<p align="center">
  <img src="assets/readme/spikster-logo.svg" alt="Spikster logo" width="120">

<p align="center"><img src="utility/design/banner.png" alt="Spikster banner" width="960"></p>
</p>

<p align="center">
  <a href="https://github.com/yolanmees/Spikster/stargazers"><img src="https://img.shields.io/github/stars/yolanmees/Spikster?style=social" alt="GitHub Stars"></a>
  <a href="https://github.com/yolanmees/Spikster/issues"><img src="https://img.shields.io/github/issues/yolanmees/Spikster" alt="GitHub Issues"></a>
  <a href="./LICENSE"><img src="https://img.shields.io/github/license/yolanmees/Spikster" alt="License"></a>
  <a href="https://github.com/yolanmees/Spikster/releases"><img src="https://img.shields.io/github/v/tag/yolanmees/Spikster?label=version" alt="Version"></a>
</p>

<h3 align="center">Open source VPS control panel for PHP developers.<br>Deploy and manage servers without being a sysadmin.</h3>

---

## What is Spikster?

Spikster is a **self hosted server control panel** built with Laravel. It gives you a clean web UI to manage VPS servers on DigitalOcean, AWS, Vultr, Linode, Hetzner, Google Cloud, Azure and more, without touching the command line after setup.

It handles everything a PHP developer needs: sites, databases, SSL, queues, DNS, deployments, and real time server monitoring, all in one place.

> **Free. Open source. No monthly fees.**  
> A powerful alternative to Forge, RunCloud, Ploi, CyberPanel, Plesk, and cPanel.

---

## Features

- **One command install** — full LEMP stack up and running in minutes
- **Multi PHP support** — run sites on PHP 8.1, 8.2, 8.3 or 8.4 side by side (panel baseline: PHP 8.4)
- **Site management** — create, configure and deploy PHP, Laravel and WordPress sites
- **Free SSL** — automatic Let's Encrypt certificates for all your domains
- **Database management** — MySQL databases and users via UI
- **DNS management** — manage domains and DNS records
- **Real time monitoring** — live CPU, RAM, disk and load stats
- **Queue worker management** — Supervisor backed queue workers
- **Git deployment** — deploy from GitHub or GitLab with a single click
- **Security built in** — fail2ban, isolated system users, no open ports
- **REST API plus Swagger** — integrate Spikster with your own tools
- **Roles and permissions** — multi user access control
- **Backups** — scheduled backups to remote storage
- **WebSocket support** — Laravel Reverb ready out of the box
- **Module system** — add WordPress and custom modules

---

## One command install

> [!IMPORTANT]
> Requires a fresh **Ubuntu 22.04, 24.04 or 25.10** VPS with at least 1 vCPU, 1GB RAM and 10GB disk.
> Make sure ports **22, 80 and 443** are open.
> The panel itself runs on **PHP 8.4** (baseline). Sites can use PHP 8.1 to 8.4 side by side.

SSH into your server as root and run:

```bash
curl -fsSL https://raw.githubusercontent.com/yolanmees/Spikster/v2-update/install.sh | bash
```

That is it. The installer handles nginx, PHP, MySQL, Redis, SSL and services. When done, you get:

```text
Panel URL:   http://<your-server-ip>
Setup URL:   http://<your-server-ip>/setup/<token>
```

Open the **Setup URL** to create your admin account. Your server is already connected.

---

## Stack

| Component | Version |
|-----------|---------|
| nginx | 1.18 or newer |
| Panel PHP | 8.4 (baseline) |
| PHP FPM for sites | 8.1, 8.2, 8.3, 8.4 |
| MySQL | 8.x or 9.x |
| Redis | 7 or newer |
| Composer | 2 |
| Node and npm | 18 and 9 |

---

## Screenshots

![Server Overview](assets/readme/server-overview.svg)

![Site Management](assets/readme/site-overview.svg)

![WordPress Support](assets/readme/wordpress.svg)

---

## Why Spikster?

Most control panels are either expensive (Forge, RunCloud and Ploi charge monthly), bloated (cPanel, Plesk), or outdated. Spikster is **free, modern, and built by developers for developers**, with a clean UI and a codebase you can actually read and extend.

- No subscription fees
- Self hosted, your servers, your data
- Built on Laravel, easy to customize
- Actively developed

---

## Roadmap

- [x] Roles and permissions
- [x] Automated one command installer
- [x] Real time server monitoring
- [x] WebSocket support (Reverb)
- [x] Module system (WordPress, Greeter)
- [ ] App marketplace (WordPress, n8n and more)
- [ ] Backup to S3 or Cloudflare R2
- [ ] Mobile friendly UI

---

## Development

The panel needs **PHP 8.4 or newer**. Spikster is an app, so `composer.lock` is committed and installs use the exact versions in that file. The lock contains packages that require PHP 8.4.1, so older runtimes cannot install the dependencies. CI runs the suite on PHP 8.4. Sites themselves may use older PHP versions.

```bash
composer install
php artisan test
```

The daemon error page flow has an end to end test with a real nginx binary. It runs in a container, so no local nginx is needed:

```bash
tests/e2e/nginx-error-pages/run.sh
```

---

## Contributing

PRs and issues are welcome. If you find Spikster useful, **drop a star on GitHub**, it helps more people find the project.

- [Open an issue](https://github.com/yolanmees/Spikster/issues)
- [Join the Discord](https://discord.gg/ne99uNEetG)

---

## Documentation

Full docs at [spikster.com](https://spikster.com/)

---

## License

Spikster is open source software licensed under the [MIT License](./LICENSE).
