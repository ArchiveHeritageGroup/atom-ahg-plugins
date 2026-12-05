# Audit E5 - dead code removal

Branch `audit-e5-dead-code` from main v3.121.262. Files only deleted; no file was edited, so there is nothing to `php -l`. Git removed the directories these deletions left empty.

## Method

1. A script listed every PHP file under `<plugin>/lib/` (except `lib/task/`) and the class, interface, trait or enum it declares. It then ran one `rg -w` pass for every class name and file stem across the worktree, `/usr/share/nginx/archive/atom-ahg-plugins` (main checkout, which catches uncommitted work), `atom-framework` (including vendor), `apps`, `lib`, `config` and the real base directories under `plugins/`. Files with zero hits outside themselves became candidates.
2. The candidates were checked again against `/etc/nginx`, `/etc/cron.d` and `/etc/systemd/system`, and every top-level function and `define()` in them was grepped. A read-only search covered about 170 config, job, queue, hook and settings tables in the `archive` database, including `atom_plugin`, `atom_plugin_hook`, `job`, `ahg_settings`, `ahg_queue_job` and `cron_schedule`. It found no hits.
3. Discovery mechanisms excluded whole groups. Everything in `lib/Commands/` stays, because `CommandRegistry` auto-discovers it. `lib/job/` and `lib/task/` stay. The IIIF `Services/Renderers/*` stay, because `RendererRegistry` globs them. Helpers loaded by `use_helper('AhgLabel')` and `use_helper('Heritage')` stay, as does `lib/gate/derivative-gate.php`, which nginx references. I also searched for class names built in strings (`.'Service'`, `"{$x}Adapter"` and similar) and found none that matched a candidate.
4. For templates, I counted a `*Success.php` as live in any of these cases:
   - an `execute<Action>` exists in that module in any plugin, in base, in `apps`, or in a trait anywhere
   - the action name appears as a quoted token in any route, `url_for` or menu
   - `setTemplate` names it
   - its file name appears anywhere, including path-built includes
   For partials, I counted them as live when any of these applied:
   - `'name'`, `'module/name'`, `/name` or `_name.php` appears anywhere
   - a component exists for the name
   Each survivor then went through a case-insensitive substring grep, and I read every hit by hand.
5. All `ahgThemeB5Plugin` templates and partials and all `.mod_*` variants were skipped.

## Deleted (93 files, 17861 lines)

Lines - file
- 58 - `ahg3DModelPlugin/lib/Extensions/Ar3dViewer/Ar3dAdapter.php`
- 115 - `ahg3DModelPlugin/modules/model3d/templates/_multiAngleGallery.php`
- 81 - `ahg3DModelPlugin/modules/model3d/templates/_splatViewer.php`
- 199 - `ahgAPIPlugin/lib/Services/ApiETagMiddleware.php`
- 191 - `ahgAPIPlugin/lib/Services/WebhookEventListener.php`
- 20 - `ahgAuthorityPlugin/modules/authority/templates/_completenessBadge.php`
- 42 - `ahgAuthorityPlugin/modules/authority/templates/_completenessPanel.php`
- 63 - `ahgAuthorityPlugin/modules/authority/templates/_relationGraphPanel.php`
- 181 - `ahgConditionPlugin/modules/condition/templates/_conditionTemplateForm.php`
- 32 - `ahgCustomFieldsPlugin/modules/customField/templates/_viewFields.php`
- 291 - `ahgDataMigrationPlugin/lib/Detectors/SourceDetector.php`
- 235 - `ahgDataMigrationPlugin/lib/Mappings/CalmMapping.php`
- 226 - `ahgDataMigrationPlugin/lib/Services/MappingLoader.php`
- 55 - `ahgDisplayPlugin/lib/DisplayViewFilter.php`
- 96 - `ahgDisplayPlugin/lib/Elasticsearch/DisplayElasticsearchListener.php`
- 31 - `ahgDisplayPlugin/lib/Elasticsearch/QubitTermCompat.php`
- 157 - `ahgDisplayPlugin/lib/Helpers/DisplayModeHelper.php`
- 58 - `ahgDisplayPlugin/lib/ZoomPan/ZoomPanAdapter.php`
- 10 - `ahgDonorAgreementPlugin/lib/form/DonorAgreementDocumentForm.class.php`
- 86 - `ahgDonorAgreementPlugin/lib/form/DonorAgreementForm.class.php`
- 11 - `ahgDonorAgreementPlugin/lib/form/DonorAgreementReminderForm.class.php`
- 450 - `ahgDonorAgreementPlugin/lib/Repository/DonorAgreementRepository.php`
- 968 - `ahgExportPlugin/lib/ahgArchivalExportService.class.php`
- 64 - `ahgFavoritesPlugin/modules/favorites/templates/_favoriteButton.php`
- 907 - `ahgFederationPlugin/lib/VocabSyncService.php`
- 58 - `ahgHeritageAccountingPlugin/modules/heritageAccounting/templates/_accountingMenu.php`
- 80 - `ahgHeritagePlugin/modules/heritage/templates/_activitySection.php`
- 81 - `ahgHeritagePlugin/modules/heritage/templates/_contributeButton.php`
- 161 - `ahgHeritagePlugin/modules/heritage/templates/_entityPanel.php`
- 63 - `ahgHeritagePlugin/modules/heritage/templates/_filterCards.php`
- 149 - `ahgHeritagePlugin/modules/heritage/templates/_heroSection.php`
- 82 - `ahgHeritagePlugin/modules/heritage/templates/_recentAdditions.php`
- 85 - `ahgHeritagePlugin/modules/heritage/templates/_statsSection.php`
- 95 - `ahgHeritagePlugin/modules/heritage/templates/_storiesSection.php`
- 100 - `ahgIiifPlugin/lib/ThreeDThumbnailFilter.class.php`
- 71 - `ahgIiifPlugin/lib/ThreeDThumbnailObserver.class.php`
- 95 - `ahgLoanPlugin/lib/Adapters/AdapterFactory.php`
- 188 - `ahgMarketplacePlugin/lib/Services/MarketplaceNotificationService.php`
- 158 - `ahgMarketplacePlugin/lib/Services/ShippingService.php`
- 52 - `ahgMarketplacePlugin/modules/marketplace/templates/_auctionTimer.php`
- 94 - `ahgMarketplacePlugin/modules/marketplace/templates/_imageGallery.php`
- 23 - `ahgMarketplacePlugin/modules/marketplace/templates/_priceDisplay.php`
- 40 - `ahgMarketplacePlugin/modules/marketplace/templates/_sellerBadge.php`
- 54 - `ahgMarketplacePlugin/modules/marketplace/templates/_shippingInfo.php`
- 72 - `ahgMetadataExtractionPlugin/lib/MetadataExtractionAdapter.php`
- 503 - `ahgMuseumPlugin/lib/Adapters/PropelMuseumObjectAdapter.php`
- 53 - `ahgMuseumPlugin/lib/ahgMuseumPluginInstall.class.php`
- 174 - `ahgMuseumPlugin/lib/Services/Getty/GettyServiceFactory.php`
- 282 - `ahgMuseumPlugin/modules/museum/templates/objectComparisonSuccess.php`
- 244 - `ahgPreservationPlugin/modules/preservation/templates/_tiffPdfMergeJobs.php`
- 42 - `ahgRegistryPlugin/lib/Repositories/AttachmentRepository.php`
- 148 - `ahgRegistryPlugin/lib/Repositories/BlogRepository.php`
- 55 - `ahgRegistryPlugin/lib/Repositories/ContactRepository.php`
- 236 - `ahgRegistryPlugin/lib/Repositories/DiscussionRepository.php`
- 90 - `ahgRegistryPlugin/lib/Repositories/InstanceRepository.php`
- 160 - `ahgRegistryPlugin/lib/Repositories/RelationshipRepository.php`
- 261 - `ahgRegistryPlugin/lib/Repositories/SoftwareRepository.php`
- 319 - `ahgRegistryPlugin/lib/Repositories/StandardRepository.php`
- 96 - `ahgRegistryPlugin/lib/Repositories/SyncRepository.php`
- 116 - `ahgRegistryPlugin/lib/Repositories/TagRepository.php`
- 247 - `ahgRegistryPlugin/lib/Repositories/UserGroupRepository.php`
- 397 - `ahgRegistryPlugin/lib/Services/GitIntegrationService.php`
- 99 - `ahgRegistryPlugin/modules/registry/templates/_attachmentList.php`
- 82 - `ahgRegistryPlugin/modules/registry/templates/_attachmentUpload.php`
- 196 - `ahgRegistryPlugin/modules/registry/templates/blogFormSuccess.php`
- 187 - `ahgReportBuilderPlugin/lib/Export/ChartRenderer.php`
- 336 - `ahgReportsPlugin/modules/reports/templates/auditActorSuccess.php`
- 750 - `ahgReportsPlugin/modules/reports/templates/auditArchivalDescriptionSuccess.php`
- 137 - `ahgReportsPlugin/modules/reports/templates/auditDonorSuccess.php`
- 309 - `ahgReportsPlugin/modules/reports/templates/auditPhysicalStorageSuccess.php`
- 890 - `ahgReportsPlugin/modules/reports/templates/auditRepositorySuccess.php`
- 219 - `ahgReportsPlugin/modules/reports/templates/auditTaxonomySuccess.php`
- 251 - `ahgRicExplorerPlugin/modules/ricSemanticSearch/templates/_searchWidget.php`
- 633 - `ahgRicExplorerPlugin/modules/ricSemanticSearch/templates/_semanticSearch.php`
- 16 - `ahgSecurityClearancePlugin/lib/AccessControlFilterRegistration.class.php`
- 95 - `ahgSecurityClearancePlugin/lib/SecurityAccessFilter.class.php`
- 33 - `ahgSecurityClearancePlugin/modules/accessFilter/templates/_searchResultBadge.php`
- 108 - `ahgSecurityClearancePlugin/modules/securityClearance/templates/compartmentAccessSuccess.php`
- 86 - `ahgSecurityClearancePlugin/modules/securityClearance/templates/pendingRequestsSuccess.php`
- 88 - `ahgSecurityClearancePlugin/modules/securityClearance/templates/traceWatermarkSuccess.php`
- 33 - `ahgSecurityClearancePlugin/modules/securityClearance/templates/_userBadge.php`
- 304 - `ahgSecurityClearancePlugin/modules/securityClearance/templates/userClearanceSuccess.php`
- 49 - `ahgSecurityClearancePlugin/modules/securityClearance/templates/_warningBanner.php`
- 135 - `ahgSemanticSearchPlugin/modules/searchEnhancement/templates/adminTemplateEditSuccess.php`
- 150 - `ahgSettingsPlugin/modules/ahgSettings/templates/_glamDamTiffPdfMerge.blade.php`
- 155 - `ahgSettingsPlugin/modules/ahgSettings/templates/_glamDamTiffPdfMerge.php`
- 809 - `ahgSpectrumPlugin/lib/ahgSpectrumExportService.class.php`
- 370 - `ahgSpectrumPlugin/lib/ahgSpectrumInstallService.class.php`
- 598 - `ahgSpectrumPlugin/lib/ahgSpectrumTemplateService.class.php`
- 46 - `ahgSpectrumPlugin/modules/spectrum/templates/spectrumExportSuccess.php`
- 36 - `ahgThemeB5Plugin/lib/filter/ahgHomepageFilter.class.php`
- 715 - `ahgThemeB5Plugin/lib/SchemaOrgService.php`
- 95 - `ahgWorkflowPlugin/modules/workflow/templates/_inlineGateValidation.php`

## Kept with doubt

- **Found dead, but the plugin is locked or stable and was not named in the brief** (left for Dr Johan Pieterse to decide):
  - `ahgAuditTrailPlugin/lib/ahgAuditTrailListener.class.php` (554)
  - `ahgAuditTrailPlugin/lib/filter/ahgAuditTrailPluginFilter.class.php` (486)
  - `ahgCorePlugin/lib/AhgSectorProfile.php` (143)
  - `ahgCorePlugin/lib/ahgEmbeddedMetadataParser.class.php` (33)
  - `ahgCorePlugin/lib/helper/AhgPluginHelper.php` (49)
  - `ahgAccessionManagePlugin/lib/Services/AccessionFinalisationService.php` (165)
  - `ahgLibraryPlugin/lib/helper/BookCoverHelper.php` (55)
  - `ahgAccessRequestPlugin/modules/accessRequest/templates/_requestAccessButton.php` (28)
- `ahgDataMigrationPlugin/modules/dataMigration/templates/_digitalObjectHelp.php` holds `#digitalObjectHelpModal`. A button in `mapSuccess.php` targets that modal, but nothing includes the partial. This looks like a missing include (a bug), not dead code.
- `ahgFederationPlugin/modules/federation/templates/_heritageMetadata.xml.php` has no caller. `OaiHeritageMetadataFormat` says it hooks in "at template level", so it is kept until the OAI flow is traced.
- Templates that have links or routes but no action were kept because something still references them:
  - museum and cco `conditionReport`, `grapDashboard`, `loanDashboard` and `multiFileUpload`
  - reports `auditPermissions`, `browse`, `browsePublish` and `reportAccess`
  - extendedRights `view`
  - loan `dashboard`
  - landingPageBuilder `_nestedBlock`
  - securityClearance `accessRequest`, `audit`, `classify`, `clearances`, `declassification`, `myRequests`, `object` and `reviewRequest`
- multiTenant `unknownDomainSuccess.php` and `unknownTenantSuccess.php` are live, because the plugin configuration loads them by path.
- `lib/Commands/*` (about 60 files), `lib/job/*`, the IIIF renderers, `AhgLabelHelper`, `HeritageHelper` and `derivative-gate.php` are all live through discovery, as set out above.
- `ahgThemeB5Plugin` partials and templates, and the `.mod_cas`, `.mod_standard` and `.mod_ext_auth` variants, were not assessed.

## Notes

- Several deletions are in plugins listed as locked or stable in the project CLAUDE.md or `atom-framework/CLAUDE.md`, because the brief named them: SecurityClearance, Museum, Display, Iiif and ThemeB5. They need explicit approval before release.
- The other client sites (WDB, Archaeology, RARI) could not be checked for database-stored class names. Only PSIS was searched.

Total removed: 17861 lines in 93 files.
