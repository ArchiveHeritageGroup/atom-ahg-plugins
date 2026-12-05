# Audit F4 - shared helpers

Branch `audit-f4-helpers`, from main v3.121.263. Every changed file passes `php -l`. No base AtoM or atom-framework edits and no SQL.

## Task 1 - settings reads

`\AtomExtensions\Services\AhgSettingsService` loads all of `ahg_settings` once per process into a static cache. `get()` returns the default for a missing key and for a NULL value. A DB error is caught, logged with `error_log`, and the cache stays empty. `getGroup()` ignores its group and returns every setting.

**Replaced (25 reads in 20 files).** Each read was a single-key read by `setting_key`. It sat inside a try/catch whose fallback equals the missing-key result, or its helper already treats NULL as the default. Only short-lived web requests or CLI tasks are involved, and nothing in the same request writes that key before reading it.

- ahgAuthorityResolutionPlugin: DecisionProvenanceWriter (2), FieldProvenanceWriter (2), FusekiUpdateService::setting, Lookup/AbstractLookupAdapter::setting, Lookup/PrefillEngine (2), task/authResStatusTask::setting
- ahgConditionPlugin: ConditionAIService::getSetting, ConditionAnnotationService::getUploadPath
- ahgDiscoveryPlugin: KeywordSearchStrategy::fieldBoosts
- ahgFtpPlugin: FtpService::fromSettings
- ahgIngestPlugin: IngestCommitService (2)
- ahgMetadataExportPlugin: C2pa/C2paManifestService
- ahgMultiTenantPlugin: TenantResolver (2)
- ahgPreservationPlugin: tiffpdfmerge actions getImportBases
- ahgSpectrumPlugin: ahgSpectrumNotificationService::sendEmailNotification
- ahgTimeLimitedShareLinkPlugin: IssueService, PruneService, shareLink actions readShareLinkSetting
- ahgVersionControlPlugin: versionPruneTask::readSetting
- ahgWorkflowPlugin: WorkflowService::queueNotification

One side effect: on a DB error the log line now comes from the service's `error_log` instead of `AhgLog::swallowed`. The returned value is the same.

**Left as they are:**
- Locked or stable plugins (project CLAUDE.md): ahgThemeB5Plugin, ahgSecurityClearancePlugin, ahgIiifPlugin, ahgResearchPlugin, ahgLibraryPlugin, ahgDisplayPlugin, ahgMuseumPlugin. Edits to IiifManifestV3Service and research `isResearchEmailEnabled` were made and then reverted for this reason. They are identical candidates if those plugins get unlocked.
- Every `where('setting_group', ...)` read (FTP, ingest, media, metadata, fuseki, spectrum, photos, semantic_search, voice_ai, portable_export, sso, sharepoint, settings section loaders, CSS generators). `getGroup()` does not filter by group.
- Single-key reads also filtered by group, which the service cannot filter: SharePoint (6), ResourceSyncService, PromoteToMentionService, the `dam_tools_enabled` settings templates.
- Reads with no try/catch, where an error would throw today but return the default after the change: CaaisProfileService, PageClassifier::setting, CandidateGeneratorService, authorityResolution actions (3), DisclosureGate, portableCleanupTask, portableExport calculateExpiresAt, TenantService, TenantContext, PostIngestHookService, SecurityClearanceService.
- Error result differs from the missing result: InferenceService::fusekiSyncEnabled (false vs true), CollectionChatbotService cap (skips the cap check on error), accessRequest sendApproverEmail (no email on error), ftpUpload ftp_disk_path (error message on failure).
- Same-request write then read, where the cache would serve a stale value: DocumentPriorService prior cache, TenantAccess/TenantContext user lists, TokenService secret bootstrap, TenantBranding.
- Long-running job worker, where the cache would hide admin changes until restart: TiffPdfMergeJob, ahgMetadataExtractionJob.
- `aiCompliancePruneTask` reads nonexistent columns `name`/`value`. The query always throws and falls back to the default. This is a bug, not a copy, and is left for a separate fix.
- `ahgSettingsPlugin/lib/Services/AhgSettingsService.php` (`AhgSettings\Services`) is a near-verbatim copy of the framework service. Its only caller is libraryEmailUsageReportsTask (ahgLibraryPlugin, locked).
- `ahgThemeB5Plugin/lib/process_metadata.php` uses raw PDO on its own connection.

## Task 2 - slug generation

No changes. `SlugService::slugify` lowercases with `mb_strtolower`, transliterates with a fixed map (for example ä to ae and ß to ss), collapses `[^a-z0-9]+` to `-`, cuts at 250 characters and falls back to `untitled-<time>`. Uniqueness uses `-1`, `-2` against `slug`, excluding the object's own id.

None of the 44 local generators matches. Each one differs in at least one of these:
- transliteration: none, or `iconv` instead of the map
- lowercasing: `strtolower` on bytes instead of `mb_strtolower`
- length cut: 200, 240 or 245
- empty fallback: `untitled`, `item`, `story`, `location-<md5>`, or none
- uniqueness: other tables (registry, exhibition, marketplace, landing pages, storage), random suffixes (AuthorityCreator), or counters starting at 2

Switching any of them would change the slugs produced.

## Task 3 - contact information

Removed `ahgContactPlugin/lib/Extensions/Contact/Services/ContactInformationService.php` (`AtomFramework\Extensions\Contact\Services`). Nothing in atom-ahg-plugins, atom-framework or config references that class. All callers (9 files) use `AhgCore\Services\ContactInformationService`. ahgContactPlugin stays, and so does its `ContactInformationRepository`, which the sfIsaarPlugin overrides in ahgThemeB5Plugin and ahgUiOverridesPlugin use. The plugin autoloader is unchanged.

## Task 4 - outbound HTTP

No changes. I checked 109 `curl_init` / `file_get_contents(url)` sites. Four take a URL a user or record can influence, and each is already guarded:
- ahgReportBuilderPlugin LinkService::fetchOpenGraph already uses HttpClientService.
- ahgAPIPlugin WebhookService::sendRequest has the same checks as HttpClientService (metadata hosts, DNS pinning, private and reserved ranges, no redirects). Registration enforces https.
- ahgAIPlugin StorySourceService::fetchUrlText has its own stricter guard (per-hop re-check, protocol whitelist, IPv6, streamed size cap).
- ahgIiifPlugin ContentStateService fetches only from the same host.

Every other site is an admin-configured endpoint, a fixed public service, or a fixed URL built from sanitised input:
- admin-configured: AI gateway, Ollama, Qdrant, Elasticsearch, Fuseki, Cantaloupe, DataCite, ORCID, OIDC, Central, federation peers, integrity alert webhook, TripoSR, Azure Face
- fixed public services: Wikidata, VIAF, Getty, PRONOM, PayFast, GitHub, LocalContexts
- fixed URL from sanitised input: Open Library covers by ISBN

These stay as they are.
