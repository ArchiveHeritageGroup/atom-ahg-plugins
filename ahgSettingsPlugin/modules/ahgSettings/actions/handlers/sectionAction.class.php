<?php

use AtomFramework\Http\Controllers\AhgController;
use AtomExtensions\Services\AclService;
use Illuminate\Database\Capsule\Manager as DB;

class AhgSettingsSectionAction extends AhgController
{
    protected $sections = [
        'general' => ['label' => 'General Settings', 'icon' => 'fa-cog'],
        'whatsapp' => ['label' => 'WhatsApp Bubble', 'icon' => 'fa-comment-dots', 'description' => 'Floating WhatsApp contact button, shown to every visitor including those not logged in'],
        'multi_tenant' => ['label' => 'Multi-Tenancy', 'icon' => 'fa-building', 'description' => 'Repository-based multi-tenancy with user hierarchy'],
        'metadata' => ['label' => 'Metadata Extraction', 'icon' => 'fa-database'],
        'iiif' => ['label' => 'IIIF Viewer', 'icon' => 'fa-images'],
        'spectrum' => ['label' => 'Collections Procedures', 'icon' => 'fa-archive'],
        'privacy' => ['label' => 'Privacy & PII Scanner', 'icon' => 'fa-user-shield', 'description' => 'Which installed jurisdictions the PII scanner can detect national identifiers for'],
        'faces' => ['label' => 'Face Detection', 'icon' => 'fa-user-circle'],
        'media' => ['label' => 'Media Player', 'icon' => 'fa-play-circle'],
        'photos' => ['label' => 'Condition Photos', 'icon' => 'fa-camera'],
        'jobs' => ['label' => 'Background Jobs', 'icon' => 'fa-tasks'],
		'fuseki' => ['label' => 'Fuseki / RIC', 'icon' => 'fa-project-diagram'],
        'ingest' => ['label' => 'Data Ingest Defaults', 'icon' => 'fa-file-import', 'description' => 'Default processing options for batch data ingest'],
        'portable_export' => ['label' => 'Portable Export', 'icon' => 'fa-compact-disc', 'description' => 'Standalone portable catalogue viewer for offline access'],
        'encryption' => ['label' => 'Encryption', 'icon' => 'fa-lock', 'description' => 'XChaCha20-Poly1305 encryption for digital object files and sensitive database fields'],
        'voice_ai' => ['label' => 'Voice & AI', 'icon' => 'fa-microphone', 'description' => 'Voice commands, speech recognition, and AI image description settings'],
        'integrity' => ['label' => 'Integrity Assurance', 'icon' => 'fa-shield-alt', 'description' => 'Default settings for integrity verification, dead letter queue, and alerting'],
        'accession' => [
            'label' => 'Accession Management',
            'icon' => 'fa-inbox',
            'description' => 'Intake queue, appraisal, container and rights settings',
        ],
        'authority' => [
            'label' => 'Authority Records',
            'icon' => 'fa-id-card',
            'description' => 'External linking, completeness, NER pipeline, merge/dedup, occupations, functions',
        ],
        'security' => [
            'label' => 'Security & Access Control',
            'icon' => 'fa-shield-alt',
            'description' => 'Password policy, account lockout, session security, and access control settings',
        ],
        'library' => [
            'label' => 'Library Settings',
            'icon' => 'fa-book',
            'description' => 'Loan rules, circulation, fines, patron defaults, OPAC, ISBN providers',
        ],
        'ftp' => [
            'label' => 'FTP / SFTP',
            'icon' => 'fa-upload',
            'description' => 'FTP/SFTP upload settings for CSV import digital objects',
        ],
        'sharepoint' => [
            'label' => 'SharePoint Integration',
            'icon' => 'fa-cloud',
            'description' => 'Microsoft 365 SharePoint: tenant, drives, webhook URL, retention-label map, push controls',
        ],
        'share_link' => [
            'label' => 'Share Links',
            'icon' => 'fa-share-alt',
            'description' => 'Time-limited share links: default/max expiry, retention sweeps, HMAC secret rotation',
        ],
    ];

    protected $checkboxFields = [
        'general' => ['ahg_theme_enabled', 'ahg_show_branding', 'hide_error_notifications'],
        'whatsapp' => ['whatsapp_bubble_enabled'],
        'multi_tenant' => ['tenant_enabled', 'tenant_enforce_filter', 'tenant_show_switcher', 'tenant_allow_branding'],
        'metadata' => [
            'meta_extract_on_upload', 'meta_auto_populate',
            'meta_images', 'meta_pdf', 'meta_office', 'meta_video', 'meta_audio',
            'meta_extract_gps', 'meta_extract_technical', 'meta_extract_xmp', 'meta_extract_iptc',
            'meta_overwrite_existing', 'meta_create_access_points', 'meta_field_mappings',
            'meta_dam_batch_mode', 'meta_dam_preserve_filename', 'meta_dam_extract_color',
            'meta_dam_extract_faces', 'meta_dam_auto_tag', 'meta_dam_generate_thumbnail',
            'meta_dam_thumb_small', 'meta_dam_thumb_medium', 'meta_dam_thumb_large', 'meta_dam_thumb_preview',
            'map_title_dam', 'map_creator_dam', 'map_keywords_dam', 'map_description_dam',
            'map_date_dam', 'map_copyright_dam', 'map_technical_dam', 'map_gps_dam', 'meta_replace_placeholders'
        ],
        'spectrum' => ['spectrum_enabled', 'spectrum_auto_create_movement', 'spectrum_require_photos', 'spectrum_email_notifications'],
        'iiif' => ['iiif_enabled', 'iiif_show_navigator', 'iiif_show_rotation', 'iiif_show_fullscreen'],
        'faces' => ['face_detect_enabled', 'face_auto_match', 'face_auto_link', 'face_blur_unmatched', 'face_store_embeddings'],
        'media' => ['media_autoplay', 'media_show_controls', 'media_loop', 'media_show_waveform', 'media_transcription_enabled'],
        'photos' => ['photo_create_thumbnails', 'photo_extract_exif', 'photo_auto_rotate'],
        'jobs' => ['jobs_enabled', 'jobs_notify_on_failure'],
		'fuseki' => ['fuseki_sync_enabled', 'fuseki_queue_enabled', 'fuseki_sync_on_save', 'fuseki_sync_on_delete', 'fuseki_cascade_delete'],
        'ingest' => [
            'ingest_ner', 'ingest_ocr', 'ingest_virus_scan', 'ingest_summarize',
            'ingest_spellcheck', 'ingest_translate', 'ingest_format_id', 'ingest_face_detect',
            'ingest_create_records', 'ingest_generate_sip', 'ingest_generate_aip', 'ingest_generate_dip',
            'ingest_thumbnails', 'ingest_reference',
        ],
        'portable_export' => [
            'portable_export_enabled', 'portable_export_include_objects',
            'portable_export_include_thumbnails', 'portable_export_include_references',
            'portable_export_include_masters', 'portable_export_description_button',
            'portable_export_clipboard_button',
        ],
        'encryption' => [
            'encryption_enabled', 'encryption_encrypt_derivatives',
            'encryption_field_contact_details', 'encryption_field_financial_data',
            'encryption_field_donor_information', 'encryption_field_personal_notes',
            'encryption_field_access_restrictions',
        ],
        'voice_ai' => [
            'voice_enabled', 'voice_continuous_listening', 'voice_show_floating_btn', 'voice_hover_read_enabled', 'voice_audit_ai_calls',
        ],
        'integrity' => [
            'integrity_enabled', 'integrity_auto_baseline', 'integrity_notify_on_failure', 'integrity_notify_on_mismatch',
        ],
        'accession' => [
            'accession_auto_assign_enabled',
            'accession_require_donor_agreement',
            'accession_require_appraisal',
            'accession_allow_container_barcodes',
            'accession_rights_inheritance_enabled',
            'accession_caais_enabled',
        ],
        'authority' => [
            'authority_wikidata_enabled',
            'authority_viaf_enabled',
            'authority_ulan_enabled',
            'authority_lcnaf_enabled',
            'authority_isni_enabled',
            'authority_auto_verify_wikidata',
            'authority_completeness_auto_recalc',
            'authority_ner_auto_stub_enabled',
            'authority_merge_require_approval',
            'authority_hide_stubs_from_public',
            'authority_function_linking_enabled',
        ],
        'security' => [
            'security_password_expiry_notify',
            'security_lockout_enabled',
            'security_force_password_change',
        ],
        'library' => [
            'library_opac_enabled',
            'library_opac_show_availability',
            'library_opac_show_covers',
            'library_opac_allow_holds',
            'library_auto_fine',
            'library_auto_expire_holds',
            'library_auto_expire_patrons',
            'library_barcode_auto_generate',
        ],
        'ftp' => [
            'ftp_passive_mode',
        ],
        'sharepoint' => [
            'sharepoint_enabled',
            'sharepoint_records_handoff_enabled',
            'sharepoint_federated_search_enabled',
            'sharepoint_m365_search_enabled',
            'sharepoint_inherit_ai_defaults',
            'sharepoint_push_user_create_enabled',
        ],
    ];

    
    // Map sections to required plugins - section only shows if plugin is enabled
    protected $sectionPluginMap = [
        'spectrum' => 'ahgSpectrumPlugin',
        'privacy' => 'ahgPrivacyPlugin',
        'photos' => 'ahgConditionPlugin',
        'fuseki' => 'ahgRicExplorerPlugin',
        'ingest' => 'ahgIngestPlugin',
        'audit' => 'ahgAuditTrailPlugin',
        'faces' => 'ahgFaceDetectionPlugin',
        'multi_tenant' => 'ahgMultiTenantPlugin',
        'portable_export' => 'ahgPortableExportPlugin',
        'integrity' => 'ahgIntegrityPlugin',
        'accession' => 'ahgAccessionManagePlugin',
        'authority' => 'ahgAuthorityPlugin',
        'library' => 'ahgLibraryPlugin',
        'ftp' => 'ahgFtpPlugin',
        'sharepoint' => 'ahgSharePointPlugin',
        'share_link' => 'ahgTimeLimitedShareLinkPlugin',

            // Added 2026-08-18. These sections were reachable on every instance,
            // including ones where the plugin behind them was not installed, so the
            // page either led nowhere or failed on a missing table.
            'iiif' => 'ahgIiifPlugin',
            'media' => 'ahgIiifPlugin',
            'media_processing' => 'ahgIiifPlugin',
            'semantic_search' => 'ahgSemanticSearchPlugin',

            // The watermark page is served by ahgSecurityClearancePlugin but reads
            // custom_watermark, watermark_type and object_watermark_setting, which
            // ahgDAMPlugin owns. Gate on the plugin that owns the data.
            'watermark' => 'ahgDAMPlugin',
    ];

    // Check if a plugin is enabled
    protected function isPluginEnabled($pluginName)
    {
        static $enabledPlugins = null;
        if ($enabledPlugins === null) {
            $enabledPlugins = [];
            try {
                $results = \Illuminate\Database\Capsule\Manager::table('atom_plugin')
                    ->where('is_enabled', 1)
                    ->pluck('name')
                    ->toArray();
                $enabledPlugins = array_flip($results);
            } catch (\Exception $e) {
                \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                // Fallback - check class exists
            }
        }
        return isset($enabledPlugins[$pluginName]) || class_exists($pluginName . 'Configuration');
    }

    // Get filtered sections (only show if required plugin is enabled)
    protected function getFilteredSections()
    {
        $filtered = [];
        foreach ($this->sections as $key => $config) {
            // Check if section requires a plugin
            if (isset($this->sectionPluginMap[$key])) {
                if (!$this->isPluginEnabled($this->sectionPluginMap[$key])) {
                    continue; // Skip this section - plugin not enabled
                }
            }
            $filtered[$key] = $config;
        }
        return $filtered;
    }

    public function execute($request)
    {
        if (!$this->getUser()->isAdministrator()) {
            AclService::forwardUnauthorized();
        }

        $this->sections = $this->getFilteredSections();
        $this->currentSection = $request->getParameter('section', 'general');

        if (!isset($this->sections[$this->currentSection])) {
            $this->currentSection = 'general';
        }

        if ($request->isMethod('post')) {
            $this->processSettings($request);
        }

        $this->settings = $this->loadSettings($this->currentSection);

        return [
            '_blade' => 'section',
            'sections' => $this->sections,
            'currentSection' => $this->currentSection,
            'settings' => $this->settings,
            'jurisdictionCoverage' => 'privacy' === $this->currentSection
                ? $this->getJurisdictionCoverage()
                : [],
        ];
    }

    /**
     * Per-jurisdiction identifier coverage for the Privacy section.
     *
     * Read-only status, not settings. Installing a jurisdiction reads as
     * coverage and mostly is not: the scanner implements national identifier
     * patterns for some of them, and the universal patterns (email, payment
     * cards, IBAN, international dialling) run everywhere regardless, so an
     * unsupported jurisdiction still returns findings and looks supported.
     *
     * @return array<int,array<string,mixed>>
     */
    protected function getJurisdictionCoverage(): array
    {
        try {
            require_once $this->config('sf_plugins_dir') . '/ahgPrivacyPlugin/lib/Service/PiiDetectionService.php';

            $rows = DB::table('privacy_jurisdiction_registry')
                ->where('is_installed', 1)
                ->orderBy('code')
                ->get();

            $out = [];
            foreach ($rows as $row) {
                $types = \ahgPrivacyPlugin\Service\PiiDetectionService::patternTypesForJurisdiction((string) $row->code);
                $out[] = [
                    'code' => $row->code,
                    'name' => $row->name,
                    'country' => $row->country ?? '',
                    'types' => $types,
                    'covered' => !empty($types),
                ];
            }

            return $out;
        } catch (\Throwable $e) {
            error_log('[ahgSettings] jurisdiction coverage unavailable: ' . $e->getMessage());

            return [];
        }
    }

    protected function processSettings($request)
    {
        $settings = $request->getParameter('settings', []);

        // Handle unchecked checkboxes
        if (isset($this->checkboxFields[$this->currentSection])) {
            foreach ($this->checkboxFields[$this->currentSection] as $checkboxField) {
                if (!isset($settings[$checkboxField])) {
                    $settings[$checkboxField] = 'false';
                }
            }
        }

        // The FTP password is never written back into the page; a blank field keeps the saved one.
        if (array_key_exists('ftp_password', $settings) && '' === (string) $settings['ftp_password']) {
            unset($settings['ftp_password']);
        }

        $saved = 0;
        foreach ($settings as $key => $value) {
            if (is_array($value)) {
                $value = json_encode($value);
            }

            try {
                DB::table('ahg_settings')->updateOrInsert(
                    ['setting_key' => $key],
                    [
                        'setting_value' => $value,
                        'setting_group' => $this->currentSection,
                        'updated_at' => DB::raw('NOW()')
                    ]
                );
                $saved++;
            } catch (Exception $e) {
                error_log("AHG Settings: Error saving $key: " . $e->getMessage());
            }
        }

        // Active-theme switch (Heratio <-> base AtoM): rebuild the compiled config
        // so ProjectConfiguration::setup() re-reads ahg_active_theme on the next
        // request. A cache rebuild alone flips it (no php-fpm restart needed).
        // Done post-response (shutdown) so the current request isn't disrupted.
        if ('general' === $this->currentSection && isset($settings['ahg_active_theme'])) {
            $prod = sfConfig::get('sf_root_dir') . '/cache/qubit/prod';
            register_shutdown_function(function () use ($prod) {
                foreach (['config', 'modules'] as $sub) {
                    $dir = $prod . '/' . $sub;
                    if (!is_dir($dir)) {
                        continue;
                    }
                    try {
                        $it = new RecursiveIteratorIterator(
                            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
                            RecursiveIteratorIterator::CHILD_FIRST
                        );
                        foreach ($it as $f) {
                            $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
                        }
                    } catch (\Throwable $e) {
                        \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                        // best-effort; admin can run `php symfony cc` if needed
                    }
                }
            });
        }

        // Sync authority settings to ahg_authority_config (plugin reads from there)
        if ($this->currentSection === 'authority') {
            $prefix = 'authority_';
            foreach ($settings as $key => $value) {
                if (strpos($key, $prefix) === 0) {
                    $configKey = substr($key, strlen($prefix));
                    $configValue = ($value === 'true') ? '1' : (($value === 'false') ? '0' : $value);
                    try {
                        DB::table('ahg_authority_config')->updateOrInsert(
                            ['config_key' => $configKey],
                            ['config_value' => $configValue, 'updated_at' => DB::raw('NOW()')]
                        );
                    } catch (\Exception $e) {
                        \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                        // Table may not exist if plugin not installed
                    }
                }
            }
        }

        // Sync accession settings to accession_config (plugin reads from there)
        if ($this->currentSection === 'accession') {
            $prefix = 'accession_';
            foreach ($settings as $key => $value) {
                if (strpos($key, $prefix) === 0) {
                    $configKey = substr($key, strlen($prefix));
                    $configValue = ($value === 'true') ? '1' : (($value === 'false') ? '0' : $value);
                    try {
                        DB::table('accession_config')->updateOrInsert(
                            ['config_key' => $configKey, 'tenant_id' => null],
                            ['config_value' => $configValue, 'updated_at' => DB::raw('NOW()')]
                        );
                    } catch (\Exception $e) {
                        \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                        // Table may not exist if plugin not installed
                    }
                }
            }
        }

        // Sync library settings to library_settings (plugin reads from there)
        if ($this->currentSection === 'library') {
            $prefix = 'library_';
            foreach ($settings as $key => $value) {
                if (strpos($key, $prefix) === 0) {
                    $configKey = substr($key, strlen($prefix));
                    $configValue = ($value === 'true') ? '1' : (($value === 'false') ? '0' : $value);
                    try {
                        DB::table('library_settings')->updateOrInsert(
                            ['setting_key' => $configKey],
                            ['setting_value' => $configValue, 'updated_at' => DB::raw('NOW()')]
                        );
                    } catch (\Exception $e) {
                        \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                        // Table may not exist
                    }
                }
            }
        }

        // Sync IIIF section settings to iiif_viewer_settings (plugin reads from there)
        if ($this->currentSection === 'iiif') {
            // Map ahg_settings keys → iiif_viewer_settings keys
            $iiifKeyMap = [
                'iiif_viewer'            => 'viewer_type',
                'iiif_show_navigator'    => 'show_navigator',
                'iiif_show_rotation'     => 'show_rotation',
                'iiif_show_fullscreen'   => 'enable_fullscreen',
                'iiif_max_zoom'          => 'max_zoom',
                'iiif_default_zoom'      => 'default_zoom',
                'iiif_enable_annotations' => 'enable_annotations',
                'iiif_enabled'           => 'iiif_enabled',
            ];
            foreach ($settings as $key => $value) {
                $targetKey = $iiifKeyMap[$key] ?? null;
                if (!$targetKey) {
                    continue;
                }
                $configValue = ($value === 'true') ? '1' : (($value === 'false') ? '0' : $value);
                try {
                    DB::table('iiif_viewer_settings')->updateOrInsert(
                        ['setting_key' => $targetKey],
                        ['setting_value' => $configValue]
                    );
                } catch (\Exception $e) {
                    \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                    // Table may not exist
                }
            }
        }

        // Handle library loan rules
        if ($this->currentSection === 'library') {
            $loanRules = $request->getParameter('loan_rule', []);
            foreach ($loanRules as $ruleId => $fields) {
                $update = [
                    'loan_period_days'    => (int) ($fields['loan_period_days'] ?? 14),
                    'renewal_period_days' => (int) ($fields['renewal_period_days'] ?? 14),
                    'max_renewals'        => (int) ($fields['max_renewals'] ?? 2),
                    'fine_per_day'        => (float) ($fields['fine_per_day'] ?? 1.00),
                    'fine_cap'            => isset($fields['fine_cap']) && $fields['fine_cap'] !== '' ? (float) $fields['fine_cap'] : null,
                    'grace_period_days'   => (int) ($fields['grace_period_days'] ?? 0),
                    'is_loanable'         => isset($fields['is_loanable']) ? 1 : 0,
                ];
                DB::table('library_loan_rule')->where('id', (int) $ruleId)->update($update);
            }

            // Add new rule
            $newMaterial = $request->getParameter('new_rule_material_type', '');
            $newPatron = $request->getParameter('new_rule_patron_type', '');
            if (!empty($newMaterial) && $request->getParameter('_add_rule', '')) {
                $exists = DB::table('library_loan_rule')
                    ->where('material_type', $newMaterial)
                    ->where('patron_type', $newPatron)
                    ->exists();
                if (!$exists) {
                    DB::table('library_loan_rule')->insert([
                        'material_type'      => $newMaterial,
                        'patron_type'        => $newPatron ?: '*',
                        'loan_period_days'   => 14,
                        'renewal_period_days' => 14,
                        'max_renewals'       => 2,
                        'fine_per_day'       => 1.00,
                        'grace_period_days'  => 0,
                        'is_loanable'        => 1,
                        'created_at'         => DB::raw('NOW()'),
                    ]);
                }
            }

            // Delete rule
            $deleteRuleId = $request->getParameter('_delete_rule', '');
            if (!empty($deleteRuleId)) {
                DB::table('library_loan_rule')->where('id', (int) $deleteRuleId)->delete();
            }
        }

        // Regenerate static CSS
        if ($this->currentSection === 'general') {
            require_once $this->config('sf_plugins_dir') . '/ahgThemeB5Plugin/lib/AhgCssGenerator.class.php';
            AhgCssGenerator::generate();
        }
        $this->getUser()->setFlash('notice', "Settings saved successfully. ($saved items)");
        $this->redirect(['module' => 'ahgSettings', 'action' => 'section', 'section' => $this->currentSection]);
    }

    protected function loadSettings($section)
    {
        $settings = [];
        try {
            $rows = DB::table('ahg_settings')
                ->where('setting_group', $section)
                ->get(['setting_key', 'setting_value']);
            foreach ($rows as $row) {
                $settings[$row->setting_key] = $row->setting_value;
            }
        } catch (Exception $e) {
            error_log("AHG Settings: Error loading: " . $e->getMessage());
        }
        return $settings;
    }
}
