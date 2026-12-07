# Audit G2 - dead code removal

Branch `audit-g2-deadcode`, from main v3.121.264. About 12,600 lines removed across 58 files.

## How each deletion was verified

Each class name, file stem, template or partial name, function name and route name was searched across atom-ahg-plugins (not .claude/), atom-framework, apps, lib, config, the real (non-symlink) base plugins, /etc/nginx, /etc/cron.d, /etc/systemd/system and bin. The search covered .php, .yml, .json, .js, .sql, .md, .sh, .conf, .ini, .html and .txt files. A file was deleted only when nothing outside the file itself referred to it. Mentions in CHANGES-F*.md, in atom-framework MIGRATION_STATUS.md and in the stale lint baseline `.cross-plugin-queries-baseline.txt` were treated as history, not use. For job classes, the PSIS `job` table was queried read-only: no Spectrum or MetadataExtraction rows. Every `runJob()` call names a literal job, or a CSV/XML export job built from the export type.

## Deleted (lines)

### Task 1 - classes

- ahgSpectrumPlugin/lib/Extensions/Spectrum/ (1,790): SpectrumAdapter with LabelService, LoanService, ProvenanceService, MigrationRunner, CreateSpectrumTables and README. Nothing names the `AtomFramework\Extensions\Spectrum` namespace. These files were the only ones using spectrum_loan, spectrum_loan_item, spectrum_label, museum_object_properties and place_i18n.
- ahgSpectrumPlugin/lib/job/ahgSpectrumBulkOperationsJob.class.php (484). The README and INSTALLATION_GUIDE tree lines for it were removed too.
- ahgPrivacyPlugin/lib/Display/DisplayPrivacyExtension.php (114), together with ahgDisplayPlugin/docs/INTEGRATION_PATCH.php (165). The patch file was a docs-only sketch, the only thing that mentioned the class, and was never applied.
- ahgHeritageAccountingPlugin/lib/Extensions/Grap/ (928): GrapAdapter, GrapService, MigrationRunner, CreateGrapTables and README.
- ahgMuseumPlugin/lib/job/ahgMetadataExtractionJob.class.php (826). Never dispatched.
- ahgSettingsPlugin/lib/Services/AhgSettingsService.php (135). It matched the framework service in every way except the namespace. Its only caller, ahgLibraryPlugin libraryEmailUsageReportsTask, now uses `\AtomExtensions\Services\AhgSettingsService` and loads the framework file if the class is not yet loaded.
- The locked-core candidates:
  - ahgAuditTrailListener (554) and ahgAuditTrailPluginFilter (486). Neither appears in apps/qubit/config/filters.yml, and no `connect()` call or plugin configuration names them.
  - AhgSectorProfile (143) and ahgEmbeddedMetadataParser (33).
  - AhgPluginHelper (49). No `use_helper('AhgPlugin')`, its functions `ahg_plugin_exists` and `ahg_plugin_enabled` are never called, and nothing globs the helper directory.
  - AccessionFinalisationService (165). An unwired Heratio parity port; git history keeps it.
  - BookCoverHelper (55). No `use_helper('BookCover')`, and none of its `book_cover*` functions are called.
  - _requestAccessButton (28).

### Task 2 - templates with no action

- cco module:
  - indexSuccess (1,166). executeIndex forwards to provenance, and no action sets the index template.
  - _actions (285). Only cco indexSuccess included it.
  - conditionReport (94), grapDashboard (562), loanDashboard (353), multiFileUpload (225) and gettyLinks (174). museumApi renders museum/gettyLinks, not the cco copy.
- museum module: conditionReport (94), grapDashboard (582), loanDashboard (353) and multiFileUpload (160). No links point at museum or cco for these actions. The live versions are museumReports/conditionReport and spectrum/grapDashboard.
- reports module:
  - auditPermissions (219), browse (95), browsePublish (151) and reportAccess (164).
  - A stray template copy, actions/reportPhysicalStorageSuccess.php (205). Symfony never loads a template from the actions folder.
- extendedRights viewSuccess (125), loan dashboardSuccess (351) and landingPageBuilder _nestedBlock (41).
- securityClearance templates without actions (1,170 in all): accessRequest, audit, classify, clearances, declassification, denied, myRequests, object and reviewRequest. That is nine, not the eight in the brief. Also deleted: config/routing.yml.php (95), which is never loaded. Its route names are either unused or registered for real by RouteLoader.

### Task 3 - library copies

- ahgThemeB5Plugin web/js 3d-force-graph 1.73.0 and three-spritetext 1.6.5. ahgRicExplorerPlugin loads its own copies.
- ahgSpectrumPlugin web/js/JsBarcode.all.min.js. Only ahgLibraryPlugin uses JsBarcode, and it uses its own copy.

## Links changed

- reportSelectAction: removed the branches for audit_trail, access, booked_in, booked_out, preservation, registry, researcher and service_provider. Their form options were already commented out and their actions do not exist. Anything else still falls through to reportUpdates.
- reportUserSuccess: an ACL group row linked to a missing `auditPermissions` action with an empty module, and passed a stdClass to link_to. It now prints the group name as plain text.
- securityClearance dashboardSuccess: rows without a `review_url` linked to the missing `reviewRequest` action. The Review button now shows only when `review_url` is set, which covers every access_request row.

## Kept, with doubt

- Model3DProvider::generateThumbnail. The framework `Model3DProviderInterface` declares it, so removing it would be a fatal error. It still queries the absent object_3d_thumbnail table. Fixing that needs an interface change in atom-framework.
- ahgSecurityClearancePlugin `security` module (accessRequests and the approve, deny and view request actions). The module is not in sf_enabled_modules, so it looks unreachable, and viewRequest has no template. This needs a decision on whether to enable it or remove it. security_access_request is empty on PSIS.
- ahgSecurityClearancePlugin modules/sfIsadPlugin/editSuccess. It has no action of its own, but it overrides the base sfIsadPlugin edit template.
- Client sites could name the audit filter in their own filters.yml. Stock AtoM does not, and PSIS does not.
- The ahgSpectrumPlugin templates load condition-photos.js and media-player.js from web/js, which does not hold them. This was found while checking and is not fixed here.

`php -l` passes on all four changed PHP files.
