# App store classification

Rule from Yolan: anything with money or customer data goes to the private
shop server and repo. Generic panel functions stay in this public repo.
When in doubt, private. Never publish shop data or payment logic here.

## Dashboard

Public in this repo (catalog data only):

- Featured apps
- Popular apps
- Most installed apps (download count)
- Top rated apps
- Recently added apps
- Recently updated apps
- New releases
- Free apps in the spotlight
- Apps from verified developers
- Open updates for installed apps (local panel state)

Private shop (money or customer data):

- Trending apps (needs shop wide behaviour data)
- Recommended apps and personal recommendations
- Recommendations based on installed apps, website analysis, hosting
  package or server capacity
- Temporary offers and featured bundles (pricing and campaigns)
- Recently viewed apps
- Previously installed apps and favourite apps (personal data)
- Active trials and soon expiring licences (purchase data)
- Security warnings for installed apps (shop vulnerability feed)

## Catalog and search

Public: categories, tags, search and filters on catalog fields, sorting,
grid or list view, app detail page with description, screenshots,
versions, compatibility and requirements.

Private: prices, discounts, offers, purchase state, licence state,
trial state, personalised ranking and saved searches with alerts.

## Install and manage apps

Public: install wizard flow, compatibility checks on the local server,
automatic configuration, staging, backups, updates, migrations and
removal flows that act on the local panel only.

Private: licence activation and validation against the shop, purchase
checks, subscription state and any flow that needs a shop account.

## Money and licences

Private, all of it: licence manager, purchases and payments, cart and
checkout, discount codes, subscriptions, refunds, invoices, reseller
commissions, developer payouts and revenue statistics.

## Store operations

Private: admin environment for publishing, pricing and campaigns,
developer portal with payouts, private repositories with access keys,
reseller stores and white labelling, shop statistics and reporting.

Public: generic panel extension points that a shop package can hook
into, such as module widgets, menu items and webhook receivers.

## API and SDK

Public: local panel API for installed apps, status and logs.

Private: shop API for catalog sync, licences, purchases and
subscriptions, plus the developer SDK that talks to the shop.
