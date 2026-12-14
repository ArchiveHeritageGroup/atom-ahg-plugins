<?php

use AtomFramework\Http\Controllers\AhgController;
use AtomExtensions\Services\AclService;

use Illuminate\Database\Capsule\Manager as DB;

class AhgSettingsEmailAction extends AhgController
{
    public function execute($request)
    {
        if (!$this->getUser()->isAdministrator()) {
            AclService::forwardUnauthorized();
        }

        // Bootstrap Laravel DB if needed
        \AhgCore\Core\AhgDb::init();

        if ($request->isMethod('post')) {
            $settings = $request->getParameter('settings', []);

            foreach ($settings as $key => $value) {
                DB::table('email_setting')
                    ->where('setting_key', $key)
                    ->update([
                        'setting_value' => $value,
                        'updated_at' => date('Y-m-d H:i:s'),
                    ]);
            }

            // Save error alert settings
            $errorAlertSettings = $request->getParameter('error_alert', []);
            $errorAlertKeys = ['error_alert_enabled', 'error_alert_throttle_ttl', 'error_alert_daily_cap', 'error_alert_env_gate'];
            foreach ($errorAlertKeys as $eak) {
                if (array_key_exists($eak, $errorAlertSettings)) {
                    DB::table('email_setting')
                        ->where('setting_key', $eak)
                        ->update([
                            'setting_value' => $errorAlertSettings[$eak],
                            'updated_at' => date('Y-m-d H:i:s'),
                        ]);
                }
            }

            // Save notification toggles to ahg_settings
            $notifKeys = [
                'research_email_notifications',
                'access_request_email_notifications',
                'workflow_email_notifications',
                'publish_request_email_notifications',
            ];
            $notifToggles = $request->getParameter('notif_toggles', []);
            foreach ($notifKeys as $nk) {
                $val = isset($notifToggles[$nk]) ? 'true' : 'false';
                try {
                    DB::table('ahg_settings')->updateOrInsert(
                        ['setting_key' => $nk],
                        ['setting_value' => $val, 'setting_group' => 'email', 'updated_at' => DB::raw('NOW()')]
                    );
                } catch (\Exception $e) {
                    \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                    // ignore
                }
            }

            $this->getUser()->setFlash('success', 'Email settings saved successfully');
            $this->redirect(['module' => 'ahgSettings', 'action' => 'email']);
        }

        // Plugins add the settings they need here
        $this->dispatcher->notify(new sfEvent($this, 'email_settings.load'));

        // Load settings grouped
        $this->smtpSettings = DB::table('email_setting')
            ->where('setting_group', 'smtp')
            ->orderBy('id')
            ->get()
            ->toArray();

        // The error_alert_* keys live in the 'notifications' group but are NOT
        // email-address fields - they have their own dedicated section (rendered
        // from $errorAlertSettings and saved via the error_alert[] params). Exclude
        // them here so they aren't ALSO rendered as bogus type="email" inputs in the
        // notifications loop (which made them appear unsaveable).
        $this->notificationSettings = DB::table('email_setting')
            ->where('setting_group', 'notifications')
            ->whereNotIn('setting_key', ['error_alert_enabled', 'error_alert_throttle_ttl', 'error_alert_daily_cap', 'error_alert_env_gate'])
            ->orderBy('id')
            ->get()
            ->toArray();

        $this->templateSettings = DB::table('email_setting')
            ->where('setting_group', 'templates')
            ->orderBy('id')
            ->get()
            ->toArray();

        // Load error alert settings
        $errorAlertSettings = [];
        try {
            $eaRows = DB::table('email_setting')
                ->whereIn('setting_key', ['error_alert_enabled', 'error_alert_throttle_ttl', 'error_alert_daily_cap', 'error_alert_env_gate'])
                ->get(['setting_key', 'setting_value']);
            foreach ($eaRows as $row) {
                $errorAlertSettings[$row->setting_key] = $row->setting_value;
            }
        } catch (\Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            // table may not have these rows yet
        }
        $this->errorAlertSettings = $errorAlertSettings;

        // Load notification toggle settings from ahg_settings
        $notifToggles = [];
        try {
            $rows = DB::table('ahg_settings')
                ->whereIn('setting_key', [
                    'spectrum_email_notifications',
                    'research_email_notifications',
                    'access_request_email_notifications',
                    'workflow_email_notifications',
                    'publish_request_email_notifications',
                ])
                ->get(['setting_key', 'setting_value']);
            foreach ($rows as $row) {
                $notifToggles[$row->setting_key] = $row->setting_value;
            }
        } catch (\Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            // table may not exist yet
        }
        $this->notifToggles = $notifToggles;
    }
}
