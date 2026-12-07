# SSL and DNS

## Free SSL

Spikster issues Let's Encrypt certificates for managed domains. Certificate renewal is automatic.

From a site you can request, replace and revoke certificates. Bulk SSL renewal is available from the site list for selected sites. Long renewals show progress in **Tasks** and can be cancelled.

Wildcard certificates need DNS validation. Spikster can use Cloudflare DNS for validation and sync DNS records for a zone. The Cloudflare check looks at the zone and at the live nameservers.

## DNS management

Open **Domains and DNS** to manage domains and records. You can add and edit records and keep them in sync with Cloudflare where a zone is connected.

The registrar layer supports multiple providers. TransIP is the first driver. Registration and transfer are available through the panel and API. You can change nameservers and glue records at the registrar.

## Domain checks

The API can check if a domain is available. The panel checks nameservers before it asks for a certificate so you see problems early.

## Tips

Point both the root domain and `www` at the server before you request a certificate. Wait for DNS to settle if a challenge fails, then retry.
