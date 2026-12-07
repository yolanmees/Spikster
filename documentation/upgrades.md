# Upgrades

## Update the panel

Panel updates run from the `v2-update` branch. Pull the new code and run the same checks the installer uses:

```bash
cd /var/www/spikster
git fetch origin
git checkout v2-update
git pull --ff-only
composer install --no-dev
php artisan migrate --force
php artisan optimize:clear
sudo systemctl restart php8.4-fpm
```

Take a backup of the panel database before a major update. Read the release notes for steps that are specific to that release.

## Site PHP versions

Sites can move between PHP 8.1, 8.2, 8.3 and 8.4. Change the version on a staging site first. Run your tests after the change, then switch production.

## Before a major upgrade

- Confirm a recent full backup.
- Check the queue workers are healthy.
- Read the release notes and the roadmap entry for the change.
- Upgrade a staging server when the change affects the daemon or nginx config.

## Rollback

Keep the previous release checkout available until the new one is stable. If a migration fails, restore the database backup and check out the previous commit. Do not force push shared branches.

v2-update is not merged into master until the roadmap is complete and the launch docs and site are ready. Yolan makes that call.
