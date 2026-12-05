# Audit F3 - tables the plugin code uses but nothing creates (5 December 2026)

Decisions: a = wrong table/column, code fixed; b = dead code, left as is; c = new table in install.sql plus migration; d = optional table, guarded with hasTable.

## Fixed (a)
- aclGroup / aclUserGroup (a) - ahgSecurityClearancePlugin/lib/task/securityProcessTask.class.php: acl_user_group, administrator group id 100
- ahg_loan_documents (a) - ahgLoanPlugin/modules/loan/actions/actions.class.php: now LoanService::addDocument into ahg_loan_document (file_name, not filename/original_name)
- spectrum_procedure, cco_provenance (a) - ahgMuseumPlugin/modules/museum/actions/dashboardAction.class.php: museum_metadata condition_term/condition_date and provenance/provenance_text
- search_log (a) - ahgReportsPlugin/modules/reports/actions/reportAction.class.php: search_history
- researcher, reading_room, reading_room_visit, material_request (a) - same file: research_researcher, research_booking, research_reading_room, research_material_request; reportReadingRoom renamed reportReadingRoomUsage to match the reading_room_usage code (it was never dispatched)
- conservation_treatment (a) - same file: spectrum_conservation_treatment (outcome shown as status)
- dam_iptc_metadata.digital_object_id (a) - ahgReportsPlugin/lib/SpatialAnalysisExport.php: join io.id = dim.object_id
- museum_object (a) - ahgLabelPlugin/modules/label/templates/indexSuccess.php, ahgSpectrumPlugin/modules/spectrum/templates/labelSuccess.php: museum_metadata row sets sector museum; no accession/object number columns exist (object number is the identifier)
- donor_i18n (a) - ahgExtendedRightsPlugin/modules/extendedRights/actions/components.class.php: actor_i18n
- ner_entity (a) - ahgAuthorityPlugin/lib/Services/AuthorityNerPipelineService.php: ahg_ner_entity, plus hasTable guard
- right_i18n (a) - ahgResearchPlugin/lib/Services/SnapshotService.php: rights_i18n, and relation type 168 (was 159)
- researcher (a) - ahgResearchPlugin/modules/training/actions/actions.class.php: research_researcher
- security_classification_record (a) - ahgWorkflowPlugin/lib/Services/PublishGateService.php: object_security_classification + security_classification level (level 0 passes)
- semantic_synonym (a) - ahgSemanticSearchPlugin/bin/semantic-search-cron.php: ahg_thesaurus_term/ahg_thesaurus_embedding (generateTermEmbedding) and ahg_thesaurus_synonym
- settings_i18n (a) - ahgAiCompliancePlugin/lib/task/aiCompliancePruneTask.class.php: setting + setting_i18n
- user_i18n (a) - ahgSecurityClearancePlugin/lib/Services/SecurityAuditService.php: join removed
- workflow_state (a) - ahgAPIPlugin/modules/api/apiReportsPendingCountsAction.class.php: ahg_workflow_task status
- ahg_io_security (a) - ahgAuditTrailPlugin/lib/Services/AuditService.php: object_security_classification

## New tables (c)
- ahg_loan_history (c) - ahgLoanPlugin/database/install.sql - 20261205_ahg_loan_history.sql
- donor_agreement_reminder_log (c) - ahgDonorAgreementPlugin/database/install.sql - 20261205_donor_agreement_reminder_log.sql
- registry_erd_software (c) - ahgRegistryPlugin/database/install.sql - 20261205_registry_erd_software.sql
- registry_vendor_call_log (c) - ahgRegistryPlugin/database/install.sql - 20261205_registry_vendor_call_log.sql
- service_monitor_log (c) - ahgSettingsPlugin/database/install.sql - 20261205_service_monitor_log.sql

## Optional, guarded (d)
- atom_data_import_log (d) - ahgDataMigrationPlugin/modules/dataMigration/actions/indexAction.class.php: hasTable added
- gallery_metadata (d) - ahgDataMigrationPlugin GalleryCsvImportCommand.php, galleryCsvImportTask.class.php, GalleryExporter.php: hasTable added (executeAhgImportAction already guarded)
- rad_information_object (d) - ahgDataMigrationPlugin/lib/Exporters/LibraryExporter.php: hasTable added
- embargo_notification_log (d) - ahgExtendedRightsPlugin ProcessCommand.php, EmbargoNotificationService.php: SHOW TABLES replaced by hasTable
- spectrum_media_settings (d) - ahgSpectrumPlugin SpectrumMediaPlayer.php, SpectrumPhotoService.class.php: hasTable added
- ahg_exhibition_furniture, ahg_pii_scan_report, audit_trail, cart_item, digital_object_i18n, library_vendors, rm_disposal_class, rm_record_disposal_class, semantic_entity_link (d) - already guarded, no change

## Dead, left (b)
- museum_object_properties, place_i18n (b) - ahgSpectrumPlugin ProvenanceService, only used by SpectrumAdapter, which nothing loads
- spectrum_entry (b) - ahgSpectrumPlugin/lib/job/ahgSpectrumBulkOperationsJob.class.php, never referenced (real table: spectrum_object_entry)
- object_3d_thumbnail (b) - ahg3DModelPlugin Model3DProvider::generateThumbnail, no caller
- privacy_pii_entity (b) - ahgPrivacyPlugin DisplayPrivacyExtension, only referenced from a docs patch
- donor_i18n in ahgReportsPlugin actions.class.php executeReportDonor (b) - shadowed by reportDonorAction.class.php

## Out of scope (other workers or decided)
- aclusergroup, rights_granted, rights_audit_log, rights_orphan_search_source (ahgRightsPlugin); grap_spectrum_procedure_link (GRAP); museum_custody; data_migration_log
