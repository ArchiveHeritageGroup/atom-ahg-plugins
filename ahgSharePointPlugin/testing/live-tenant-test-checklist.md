# SharePoint plugin - live tenant test checklist (#282)

Status: **untested against Microsoft Graph.** The dashboard counts, mapping
editor columns panel, grouped subscriptions list and tenant save validation were
built on 31 December 2026 and checked offline only (`testing/screens-check.php`,
in-memory database, no network). Nothing in this plugin has yet been run against
a real Microsoft 365 tenant. Dr Johan Pieterse runs this checklist with his
SharePoint account, on the test VM or another non-production AtoM site, never on PSIS.

Record each step as Pass, Fail (with what you saw) or Skipped (with why).

## 1. Before you start

1. A Microsoft 365 test tenant with one SharePoint site and a document library
   holding a handful of files, at least one with a custom column (for example a
   Choice column "Record type") filled in.
2. An Entra ID (Azure AD) app registration for the site with a client secret.
   The sync and subscriptions use the app-only (client credentials) token, so
   grant **application** permissions `Sites.Read.All` and `Files.Read.All` and
   give admin consent. Note the tenant ID, client ID and secret value.
3. The AtoM site has a readable encryption key (`/etc/atom/encryption.key`),
   ahgSharePointPlugin enabled and its `database/install.sql` loaded.
4. For webhooks only: the site must be reachable from the internet over HTTPS at
   `/sharepoint/webhook`.
5. Sign in as an administrator. Every SharePoint page refuses other users: check
   once with an editor account that `/sharepoint` shows the "secure" page.

## 2. Tenant save and secret handling

1. Open `/sharepoint/tenants/0`. Save with every field empty: each required field
   shows its own message and nothing is saved.
2. Enter a tenant ID that is not a GUID: refused with the GUID message.
3. Fill in name, tenant ID, client ID and the client secret; save. Expect
   "Tenant saved." and the tenant in the list.
4. Open the tenant again. The secret field is **empty**; the help text says a
   secret is stored. View the page source: the secret value appears nowhere.
5. Ask the coordinator to confirm in the database (read-only SELECT) that
   `sharepoint_tenant.webhook_client_state` is a 32-character hex string and
   `client_secret_ref` is `client_secret_<id>`, with no plaintext secret in the row.
6. Save the tenant again with the secret field blank: the stored secret still
   works (step 3.1 passes afterwards).
7. Search the PHP and nginx error logs for the secret value: no match.

## 3. Connection

1. On the tenant edit page press **Test connection**. Expect a token and up to
   five site names. Or on the VM: `php symfony sharepoint:test-connection --tenant=<id>`.
2. Enter a wrong secret, save, test: a clear failure, and the wrong secret is not
   echoed in the message. Put the right secret back.

## 4. Drives and dashboard counts

1. `/sharepoint/drives/register`: register the library, tick "ingest enabled".
2. Open `/sharepoint`. Check the tiles: Tenants 1 (1 active, 0 disabled);
   Drives 1 (1 enabled for ingest); sync errors 0, 1 never synced; subscriptions 0.
3. The "By tenant" table shows the tenant with 1 drive, 1 ingest enabled,
   1 never synced, and the last token time from step 3.
4. Run `php symfony sharepoint:sync --drive=<id> --limit=5`. Reload `/sharepoint`:
   the drive moves from "Never synced" to "Synced" (or "Sync error" if it failed:
   note the error).
5. Compare the tiles with `php symfony sharepoint:status`; the numbers must agree.

## 5. Mapping editor and Graph columns

1. Open `/sharepoint/drives/<id>/mapping`: it opens the mapping templates page
   on that drive.
2. Press **Discover SP fields**. Expect a green summary and the panel
   "SharePoint columns in this library" listing the library's own columns (your
   custom column included) with internal name and type; SharePoint system
   columns are hidden.
3. With no template yet, rows are prefilled from the columns. Map two columns to
   AtoM fields, save the template, reload: the rows are kept and the panel shows
   those two columns as "Mapped to" their targets, the rest "Not mapped".
4. Press **Add mapping row** for an unmapped column: a row appears with the
   column filled in and focus on the AtoM target list.
5. Use only the keyboard for steps 2 to 4 (Tab, Enter, Space): everything works
   and focus is visible.
6. Break the secret on purpose and press Discover: the error shows as text in a
   red box (no markup rendered). Restore the secret.

## 6. Webhook subscriptions

1. Set the public webhook URL (`sharepoint.webhook_public_url` in AHG settings)
   or pass it: `php symfony sharepoint:subscribe --drive=<id> --webhook-url=https://<site>/sharepoint/webhook`.
   Graph calls the URL with a validation token first; the command must report two
   subscriptions (driveItem and list).
2. Open `/sharepoint/subscriptions`: one section for the drive (site / library and
   tenant name), two rows, each with "in N d N h" in green and the expiry time.
   The client state value is not shown anywhere on the page or in its source.
3. Upload a file to the library. Within a minute an event appears at
   `/sharepoint/events`.
4. Run `php symfony sharepoint:renew-subscriptions`. Subscriptions inside 12 hours
   of expiry are renewed; on the page "Last renewed" updates. A subscription inside
   the window shows an amber badge "due for renewal" before renewal.
5. Optional: let a subscription expire (or stop renewals for 3 days). It shows a
   red "expired ... ago" badge and its drive section moves to the top.
6. The dashboard subscription tile counts the active subscriptions and how many
   expire within 24 hours.

## 7. Report back

List each step with Pass / Fail / Skipped, the plugin version tested, and any
error text (with secrets removed). Only after sections 2 to 6 pass may the
issue's "live test against a real Microsoft 365 tenant" item be ticked.
