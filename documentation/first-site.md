# First site

Sites are the main unit in Spikster. Each site gets an isolated system user, a document root, PHP FPM settings and nginx config.

## Create a site

1. Sign in to the panel.
2. Open **Sites** in the sidebar.
3. Click **New Site**.
4. Enter the domain, choose the PHP version and pick the server.
5. Save and wait for the background job to finish.

The site list shows the domain, system user, PHP version and repository. Use the search box to filter by domain or username.

## Deploy code

Open **Manage** on the site to reach its settings. Git deployment is available from GitHub or GitLab. Add the repository URL and deploy with one click.

For PHP and Laravel sites, set the document root to `public`. For static sites, point it at the folder that holds `index.html`.

## Bulk actions

The site list supports bulk actions for selected sites. Long actions appear in **Tasks** with progress and a cancel button. Cancelling stops the run before the next site. The panel message reports how many sites were cancelled.

Bulk actions include backups, PHP settings, PHP version changes, FPM restarts, maintenance mode, queue worker control, request filters, SSL renewal and HTTPS redirect.

## WordPress

The **WordPress** section manages WordPress installs, staging and plugin and theme updates. The module system can add WordPress and custom modules such as Greeter.

## Next steps

Add a database in [Databases](databases.md), then secure the site with [SSL and DNS](ssl-dns.md).
