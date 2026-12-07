# Monitoring and tasks

## Server monitoring

The dashboard shows servers, sites, domains and customers. The server page shows live CPU, RAM, disk and load data. Pending package and security updates are listed there too.

Disk and mount information is available on the server page and through the API. Checked mount entries can be applied or removed, and `fstab` edits are backed up first.

Alerts can be sent by email or webhook. You can enable or mute alerts per user for failed cron jobs and failed deploys. Replica alerts and failover incident runbooks are available for database setups.

## Queue workers

Queue workers are Supervisor backed. The panel can create, start, stop and restart workers per site. Bulk queue worker control is available from the site list.

## Tasks

Long actions appear in **Tasks**. A task shows progress as each site finishes. Open a task to cancel a running bulk action. The run stops before the next site and the panel message tells you how many sites were cancelled.

Tasks cover bulk backups, SSL renewal, PHP changes, FPM restarts, maintenance changes, request filters and more.

## Real time updates

Laravel Reverb provides WebSocket support. The panel uses it for live updates where available. Sites can use Reverb as well.
