# Troubleshooting

## Setup link does not work

The setup URL contains a one time token. If it expired, check the installer output for a new token or run the setup command again from the panel server. Do not share the token in a ticket.

## Site does not load

Check the domain points at the server IP, the site is enabled and the document root is correct. For Laravel sites the root should be `public`. Look at the nginx error logs from the server page.

## SSL challenge fails

DNS must point at the server before a challenge can pass. Wait for propagation, then retry. Wildcard certificates need DNS validation through Cloudflare.

## A task is stuck

Open **Tasks** and check the progress. Cancel the task if it is safe to stop. Bulk runs stop before the next site. Check the queue worker status if no task moves.

## Bulk action only handled part of the sites

The run may have been cancelled. The task message states how many sites were cancelled. Re-run the action for the remaining sites.

## Database restore fails

Check the dump preview and the target database rights. A restore with conflicts needs a clean target or a different name.

## Need help

Collect the panel version, the server OS, the failing action and the exact error text. Open an issue at [GitHub issues](https://github.com/yolanmees/Spikster/issues). Never paste tokens, passwords or `.env` files.
