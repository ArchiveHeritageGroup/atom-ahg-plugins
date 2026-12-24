<?php

use AtomFramework\Http\Controllers\AhgController;

/**
 * Test FTP/SFTP Connection Action
 * AJAX endpoint for testing FTP/SFTP connectivity from settings page
 */
class AhgSettingsFtpTestAction extends AhgController
{
    public function execute($request)
    {
        $this->getResponse()->setContentType('application/json');

        if (!$this->getUser()->isAdministrator()) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Unauthorized']));
        }

        $data = json_decode($request->getContent(), true);
        $protocol = $data['protocol'] ?? 'sftp';
        $host = $data['host'] ?? '';
        $port = $data['port'] ?? ($protocol === 'sftp' ? 22 : 21);
        $username = $data['username'] ?? '';
        $password = $data['password'] ?? '';
        if ('' === (string) $password) {
            // The settings page no longer shows the saved password; test with it when the field is left blank,
            // but only against the saved host and user, so it cannot be sent to another server.
            $saved = \Illuminate\Database\Capsule\Manager::table('ahg_settings')
                ->whereIn('setting_key', ['ftp_password', 'ftp_host', 'ftp_username'])
                ->pluck('setting_value', 'setting_key');
            if ((string) ($saved['ftp_host'] ?? '') === (string) ($data['host'] ?? '')
                && (string) ($saved['ftp_username'] ?? '') === (string) ($data['username'] ?? '')) {
                $password = (string) ($saved['ftp_password'] ?? '');
            }
        }
        $remotePath = $data['remote_path'] ?? '/uploads';

        if (empty($host)) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'No host specified']));
        }

        try {
            // Load FtpService from plugin
            $pluginDir = sfConfig::get('sf_plugins_dir') . '/ahgFtpPlugin';
            $servicePath = $pluginDir . '/lib/Services/FtpService.php';

            if (!file_exists($servicePath)) {
                return $this->renderText(json_encode(['success' => false, 'error' => 'FTP plugin not installed']));
            }

            require_once $servicePath;

            $svc = new \AhgFtpPlugin\Services\FtpService([
                'protocol' => $protocol,
                'host' => $host,
                'port' => $port,
                'username' => $username,
                'password' => $password,
                'remote_path' => $remotePath,
                'passive_mode' => $data['passive_mode'] ?? 'true',
            ]);

            $result = $svc->testConnection();

            return $this->renderText(json_encode([
                'success' => $result['success'],
                'message' => $result['message'],
            ]));
        } catch (\Exception $e) {
            return $this->renderText(json_encode(['success' => false, 'error' => $e->getMessage()]));
        }
    }
}
