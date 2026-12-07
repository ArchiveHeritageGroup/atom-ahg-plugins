# Audit G3 - plugin coupling

Branches: `audit-g3-coupling` (atom-ahg-plugins, from v3.121.264) and `audit-g3-framework` (atom-framework, from v2.19.65). The plugins branch needs the framework branch: release them together.

## atom-framework

- `src/Services/AuditHook.php` - `AuditHook::record($action, $entityType, ?$entityId, $details)`. Dispatches to the registered handler; does nothing when none is registered; never throws.
- `src/Contracts/IngestGatewayInterface.php` + `src/Services/IngestGateway.php` - what other plugins may ask of ingest (create session, add file, parse rows, start job, job status, created record ids, target fields, work folder). `IngestGateway::get()` throws a RuntimeException with a user-readable message when ahgIngestPlugin is not enabled.
- `src/Services/RelationWriter.php` - `create()` / `delete()` for the `relation` table (object row first; delete also removes the `object` row, which RelationService left behind).

## atom-ahg-plugins

1. Audit hook
   - ahgAuditTrailPlugin registers `AhgAuditService::logAction` as the hook handler (hash-chained writer, honours the per-type audit toggles). Chosen over `AuditService` because the existing callers (Vendor, Rights) already used it, so their behaviour is unchanged.
   - ahgVendorPlugin `VendorService::logAudit` and ahgRightsPlugin `RightsService::logAudit` now call the hook instead of the audit plugin's class. (Vendor's call did work through the `plugins/` symlink; it was still a cross-plugin call.)
   - ahgSharePointPlugin: push records one `import` event per item; auto-ingest records one per event with the created record id; a failed subscription renewal records a failure (was a TODO).
2. SharePoint to Ingest
   - ahgIngestPlugin implements the gateway (`lib/Services/IngestGatewayService.php`) and registers it in its configuration. The wizard's commit step reuses its `launch()`.
   - `SharePointPushService` and `SharePointIngestAdapter` go through the gateway only. Both were broken before: they wrote `ingest_row.row_index` and `ingest_file.filename/path/size` (columns that do not exist), rows had no `enriched_data` so commit would create nothing, and `ingest_job.primary_object_id` does not exist. They now register files with a sidecar, let ingest parse them (`parseRowsFromSharePoint`), and read created ids from ingest. Push runs the job in the background; the adapter (CLI task) runs it inline.
   - `pushJob` and the mapping-templates page read through the gateway (job progress and record id derived from real columns).
3. RiC relations - `RicManageService` uses the framework `RelationWriter` instead of ahgCorePlugin `RelationService` (small, and it is AtoM-table plumbing that belongs in the framework). RelationService itself is untouched.
4. Settings - `IiifManifestV3Service` (`iiif_attribution`) and research `isResearchEmailEnabled` (`research_email_notifications`) read through `AhgSettingsService::get`. Left alone: `MediaHelper` (group read with true/false normalising) and research `email_setting` reads (different table).
5. Ingest module
   - `searchParent` escapes `%`, `_` and `\` in the LIKE term.
   - SharePoint browse/import moved to ahgSharePointPlugin: browse is the existing `sharepoint/driveBrowse` with a new `children` op; import is new `sharepoint/ingestImport` (route `/sharepoint/ingest/:id/import`), same checks (sign-in, session owner or admin). Item ids are now sanitised before use in a path. The upload template links there, and shows the SharePoint tab only when the `sharepoint` module is enabled.
   - "Save this mapping as the default for SharePoint drive" now fires `ingest.save_mapping_template`; SharePoint writes a "Saved from ingest" template and makes it the drive default. The old helper deleted every mapping row of the drive, including all templates.

## Not changed (follow-ups)

- `SharePointAutoIngestService` (cron rule path) still calls ingest classes and writes `ingest_session/ingest_file/ingest_mapping`; it also dispatches queue type `ingest.commit` where `ingest:commit` is registered. Needs gateway methods for mappings, enrich and validate.
- `PostIngestHookService` reads ingest tables; the SharePoint install task adds columns to `ingest_session`; the ingest upload step reads `sharepoint_tenant/drive`. Reads and schema, not class calls.
- Other direct `AhgAuditService` callers (ExtendedRights, Condition, Museum, DonorAgreement, MultiTenant, Privacy, Workflow) can move to the hook in a later pass.

## Checks

`php -l` clean on every changed PHP file. Hook, gateway "not enabled" message, gateway registration and LIKE escaping exercised outside Symfony. Not run against a real SharePoint tenant or in a browser.

## Help

ahgSharePointPlugin README and the map-step checkbox text describe the new template behaviour. The import/browse URLs changed but nothing a user clicks differs.
