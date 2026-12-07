# ahgSharePointPlugin

Microsoft 365 SharePoint integration for AtoM. One-way ingest from SharePoint into AtoM with eventual records-handoff via Graph webhooks and federated search across both surfaces.

**Status:** Phase 1 scaffold (v0.1.0). Tables and config skeleton in place; service implementations are TODO.

**Plan:** [`atom-extensions-catalog/docs/technical/ahgSharePointPlugin_Implementation_Plan.md`](../../atom-extensions-catalog/docs/technical/ahgSharePointPlugin_Implementation_Plan.md)

**Heratio counterpart:** [`heratio/packages/ahg-sharepoint/`](../../../heratio/packages/ahg-sharepoint/) - schema and feature parity required.

## Phases

1. **Foundation** (this scaffold) - tenant config, drive registration, manual delta sync (`sharepoint:sync`), settings UI, audit-trail.
2. **Webhooks** - subscription lifecycle, records handoff into ahgIngestPlugin through the framework's `IngestGateway` (with Ingest disabled, a push or auto-ingest fails with a clear message), Purview retention-label mapping. Gated on a half-day verification spike.
3. **Discovery** - AtoM-side federated search tab (staff-only), M365-side Microsoft Search connector feed.

## Install (once services are implemented)

```bash
cd /usr/share/nginx/archive
php bin/atom extension:enable ahgSharePointPlugin
php symfony sharepoint:install
php symfony sharepoint:test-connection --tenant=1
```

## Tables

`sharepoint_tenant`, `sharepoint_drive`, `sharepoint_mapping`, `sharepoint_sync_state`, `sharepoint_subscription`, `sharepoint_event`. Plus an additive migration on `ingest_session` (adds `source` and `source_id` columns).

## Locked architectural decisions

See plan §2. Highlights:
- Hand-rolled Graph client (no microsoft/microsoft-graph SDK)
- Settings section added to `ahgSettingsPlugin` (precedented edit to locked plugin)
- `firebase/php-jwt` for Phase 3 inbound JWT validation
- Webhook URL: `psis.theahg.co.za/sharepoint/webhook` direct
- Federated search gated to AtoM staff (editor/admin) only

## Ingest wizard and audit trail

- The ingest wizard's **From SharePoint** tab browses drives through `sharepoint/driveBrowse` and imports through `/sharepoint/ingest/:id/import`; both belong to this plugin.
- Ticking **Save this mapping as the default for SharePoint drive** on the wizard's map step stores the mapping as a template named "Saved from ingest" on that drive and makes it the drive's default. Other templates on the drive are kept.
- Pushes (including refused or failed ones), auto-ingests and failed subscription renewals are written to the audit trail through the framework's `AuditHook` when ahgAuditTrailPlugin is enabled.

## SPFx manual push (Phase 2.B) - switched off by default

The push API (`/api/v2/sharepoint/push/projection`, `/api/v2/sharepoint/push`, `/api/v2/sharepoint/push/jobs/:id`) used by the SPFx command set in `atom-extensions-catalog/spfx/atom-archive-push` answers **503 push_disabled** until the setting `sharepoint_push_enabled` (group `sharepoint` in `ahg_settings`) is `1`. **Leave it off until an end-to-end test against a real test tenant has passed**: two users with different SharePoint permissions, a user denied an item in SharePoint (must be refused, with no app-only fallback), another user's job id (must be 404), a disabled or unregistered library, a parent in the wrong repository, a user without create permission, and an unmapped or inactive user.

How a push is checked:

- The bearer token must be a delegated user token for the AtoM API app: signature (RS256, tenant signing keys), `exp`/`nbf`, issuer and `tid` of the configured tenant, audience `api://<client_id>` or `<client_id>` (or setting `expected_jwt_audience`), the scope in `sharepoint_push_required_scope` (default `user_impersonation`), and a calling client app listed in `sharepoint_push_allowed_client_ids` (default: the SharePoint Online Client Extensibility app). App-only tokens are refused.
- The Entra user must be mapped to an **active** AtoM user under Admin > SharePoint > User mappings. Automatic user creation is not implemented, so unmapped users are refused.
- Every SharePoint read (library, item, fields and the file itself) uses the user's on-behalf-of token, so SharePoint permissions apply. If the on-behalf-of exchange or any call fails, the push is refused. Nothing falls back to the app-only token.
- The library is resolved on the server from the site and list the user is in. It must be a registered drive of the same tenant with ingest switched on. Only files in that drive are accepted.
- The drive's default repository is binding when set. The parent must exist, sit in that repository, and the mapped AtoM user must have **create** permission on it (base AtoM ACL).
- Only the ingest target fields for ISAD(G) can be set from the dialog. Up to 50 files, 100 MB each, 500 MB in total.
- Files are staged under unique names before anything is created. A failure removes the staged files, and a failure after the ingest session exists marks that session's `source_metadata.push_state` as `failed`.
- A job can be read only by the user who started it, in the same tenant, or by an AtoM administrator. Any other job id answers 404.
- CORS: only origins listed in `sharepoint_push_allowed_origins` (for example `https://contoso.sharepoint.com`), bearer only, no credentials.

The AtoM API app registration needs the delegated Microsoft Graph permissions `Files.Read.All` and `Sites.Read.All` (used for the on-behalf-of exchange), and must expose the scope named in `sharepoint_push_required_scope`.
