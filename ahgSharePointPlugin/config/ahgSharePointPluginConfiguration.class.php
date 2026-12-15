<?php

/**
 * ahgSharePointPlugin configuration.
 *
 * Microsoft 365 SharePoint integration. One-way SharePoint -> AtoM ingest.
 * Phased rollout: foundation (1) -> webhooks (2) -> discovery surfaces (3).
 *
 * Mirrored in heratio/packages/ahg-sharepoint/src/Providers/AhgSharePointServiceProvider.php.
 */
class ahgSharePointPluginConfiguration extends sfPluginConfiguration
{
    public static $summary = 'Microsoft 365 SharePoint integration: tenant config, drives, ingest, federated search';
    public static $version = '0.1.0';

    public function contextLoadFactories(sfEvent $event)
    {
        $frameworkPath = sfConfig::get('sf_root_dir').'/atom-framework/bootstrap.php';
        if (file_exists($frameworkPath)) {
            require_once $frameworkPath;
        }
    }

    public function initialize()
    {
        $this->dispatcher->connect('context.load_factories', [$this, 'contextLoadFactories']);
        $this->dispatcher->connect('routing.load_configuration', [$this, 'addRoutes']);
        // The ingest wizard's "save this mapping as the default for the drive".
        $this->dispatcher->connect('ingest.save_mapping_template', [$this, 'onIngestSaveMappingTemplate']);

        $enabledModules = sfConfig::get('sf_enabled_modules', []);
        $enabledModules[] = 'sharepoint';
        sfConfig::set('sf_enabled_modules', array_unique($enabledModules));

        // Navigation entry: the SharePoint page had no link.
        if (class_exists('AhgNav')) {
            AhgNav::register('manage', 'SharePoint', [
                'route' => '@sharepoint_index',
                'label' => 'SharePoint',
                'credentials' => ['administrator'],
                'weight' => 75,
            ]);
        }

        if (class_exists('\AtomFramework\Services\QueueJobRegistry')) {
            \AtomFramework\Services\QueueJobRegistry::register(
                'sharepoint:sync',
                \AtomFramework\Services\QueueCliTaskHandler::class
            );
            // Phase 2 handlers - registered up-front but only dispatched once Phase 2 ships.
            \AtomFramework\Services\QueueJobRegistry::register(
                'sharepoint:ingest-event',
                \AtomFramework\Services\QueueCliTaskHandler::class
            );
            \AtomFramework\Services\QueueJobRegistry::register(
                'sharepoint:renew-subscriptions',
                \AtomFramework\Services\QueueCliTaskHandler::class
            );
        }
    }

    public function addRoutes(sfEvent $event)
    {
        if (!class_exists('\AtomFramework\Routing\RouteLoader')) {
            return;
        }

        $r = new \AtomFramework\Routing\RouteLoader('sharepoint');

        // Phase 1 - foundation
        $r->any('sharepoint_index',         '/sharepoint',                              'index');
        $r->any('sharepoint_tenants',       '/sharepoint/tenants',                      'tenants');
        $r->any('sharepoint_tenant_edit',   '/sharepoint/tenants/:id',                  'tenantEdit',     ['id' => '\d+']);
        $r->any('sharepoint_tenant_test',   '/sharepoint/tenants/:id/test',             'tenantTest',     ['id' => '\d+']);
        $r->any('sharepoint_drives',        '/sharepoint/drives',                       'drives');
        $r->any('sharepoint_drive_browse',  '/sharepoint/drives/browse',                'driveBrowse');
        $r->any('sharepoint_drive_mapping', '/sharepoint/drives/:id/mapping',           'mapping',        ['id' => '\d+']);

        // Phase 2 - webhooks (routes registered up-front; actions return 503 until Phase 2 ships)
        $r->any('sharepoint_subscriptions', '/sharepoint/subscriptions',                'subscriptions');
        $r->any('sharepoint_events',        '/sharepoint/events',                       'events');
        $r->any('sharepoint_event_detail',  '/sharepoint/events/:id',                   'eventDetail',    ['id' => '\d+']);
        $r->any('sharepoint_webhook',       '/sharepoint/webhook',                      'webhook'); // PUBLIC, NO CSRF

        // Phase 2.B - manual push (SPFx → AtoM)
        $r->any('sharepoint_user_mappings', '/sharepoint/user-mappings',                'userMappings');
        $r->any('sharepoint_user_mapping_edit', '/sharepoint/user-mappings/:id',        'userMappingEdit', ['id' => '\d+']);
        $r->any('sharepoint_push_projection', '/api/v2/sharepoint/push/projection',     'pushProjection');
        $r->any('sharepoint_push',          '/api/v2/sharepoint/push',                  'push');
        $r->any('sharepoint_push_job',      '/api/v2/sharepoint/push/jobs/:id',         'pushJob', ['id' => '\d+']);

        // Phase 3 - discovery
        $r->any('sharepoint_federated',     '/sharepoint/federated-search',             'federatedSearch');

        // Phase 2 - v2 ingest plan: auto-ingest rules + per-drive mapping templates
        $r->any('sharepoint_rules',         '/sharepoint/rules',                        'rules');
        $r->any('sharepoint_rule_edit',     '/sharepoint/rules/edit',                   'ruleEdit');
        $r->any('sharepoint_rule_save',     '/sharepoint/rules/save',                   'ruleSave');
        $r->any('sharepoint_rule_delete',   '/sharepoint/rules/:id/delete',             'ruleDelete', ['id' => '\d+']);
        $r->any('sharepoint_rule_run',      '/sharepoint/rules/:id/run',                'ruleRun',    ['id' => '\d+']);
        $r->any('sharepoint_mappings',      '/sharepoint/mappings',                     'mappings');
        $r->any('sharepoint_mappings_save', '/sharepoint/mappings/save',                'mappingsSave');
        $r->any('sharepoint_mapping_template_delete', '/sharepoint/mappings/template/delete', 'mappingTemplateDelete');
        $r->any('sharepoint_columns',       '/sharepoint/columns',                      'columns');

        // Drives admin (replaces the Phase 1 stub)
        $r->any('sharepoint_drive_register', '/sharepoint/drives/register',             'driveRegister');
        $r->any('sharepoint_drive_save',     '/sharepoint/drives/save',                 'driveSave');
        $r->any('sharepoint_drive_delete',   '/sharepoint/drives/:id/delete',           'driveDelete', ['id' => '\d+']);

        // Ingest wizard: import picked SharePoint files into an ingest session
        $r->any('sharepoint_ingest_import',  '/sharepoint/ingest/:id/import',           'ingestImport', ['id' => '\d+']);

        // Without this none of the routes above existed: pages answered only
        // through base AtoM's /:module/:action route, so every route with an
        // :id (tenant edit, events, mappings, rules) and the /api/v2 push
        // routes were 404.
        $r->register($event->getSubject());
    }

    /**
     * Save an ingest session's column mapping as the drive's default template,
     * named "Saved from ingest" (created once, then replaced on each save). The
     * ingest plugin sends the session and its ingest_mapping rows; only this
     * plugin writes sharepoint_mapping*.
     */
    public function onIngestSaveMappingTemplate(sfEvent $event): void
    {
        $session = $event['session'];
        $meta = !empty($session->source_metadata) ? (json_decode((string) $session->source_metadata, true) ?: []) : [];
        $db = \Illuminate\Database\Capsule\Manager::connection();
        $drivePk = (int) ($meta['sp_drive_pk'] ?? 0);
        if ($drivePk <= 0 && !empty($meta['sp_drive_id'])) {
            $drivePk = (int) $db->table('sharepoint_drive')->where('drive_id', $meta['sp_drive_id'])->value('id');
        }
        if ($drivePk <= 0) {
            if (sfContext::hasInstance()) {
                sfContext::getInstance()->getUser()->setFlash('error', 'Could not resolve SharePoint drive; mapping template NOT saved.');
            }

            return;
        }

        $standard = $session->standard ?? 'isadg';
        $mappings = array_values(array_filter((array) $event['mappings'], static fn ($m) => empty($m->is_ignored) && '' !== (string) ($m->target_field ?? '')));
        $db->transaction(function () use ($db, $drivePk, $session, $standard, $mappings) {
            $now = date('Y-m-d H:i:s');
            $name = 'Saved from ingest';
            $templateId = (int) $db->table('sharepoint_mapping_template')
                ->where('drive_id', $drivePk)->where('name', $name)->value('id');
            if ($templateId <= 0) {
                $templateId = (int) $db->table('sharepoint_mapping_template')->insertGetId([
                    'drive_id' => $drivePk,
                    'name' => $name,
                    'sector' => $session->sector ?? 'archive',
                    'standard' => $standard,
                    'is_default' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
            $db->table('sharepoint_mapping_template')->where('drive_id', $drivePk)->where('id', '!=', $templateId)
                ->update(['is_default' => 0, 'updated_at' => $now]);
            $db->table('sharepoint_mapping_template')->where('id', $templateId)
                ->update(['is_default' => 1, 'standard' => $standard, 'updated_at' => $now]);
            $db->table('sharepoint_mapping')->where('template_id', $templateId)->delete();
            foreach ($mappings as $i => $m) {
                $db->table('sharepoint_mapping')->insert([
                    'drive_id' => $drivePk,
                    'template_id' => $templateId,
                    'content_type_id' => null,
                    'source_field' => $m->source_column,
                    'target_field' => $m->target_field,
                    'target_standard' => $standard,
                    'transform' => $m->transform,
                    'default_value' => $m->default_value,
                    'is_required' => 0,
                    'sort_order' => (int) ($m->sort_order ?? $i),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });
    }
}
