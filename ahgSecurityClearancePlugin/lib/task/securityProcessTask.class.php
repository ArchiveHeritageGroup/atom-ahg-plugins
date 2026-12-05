<?php

/**
 * Security Clearance Scheduled Tasks.
 *
 * Processes:
 * - Automatic declassification
 * - Expired clearance notifications
 * - 2FA session cleanup
 * - Audit log retention
 *
 * Run via cron: php symfony security:process
 *
 * @author Johan Pieterse <johan@theahg.co.za>
 */
class securityProcessTask extends arBaseTask
{
    protected function configure(): void
    {
        $this->addOptions([
            new sfCommandOption('application', null, sfCommandOption::PARAMETER_OPTIONAL, 'Application name', 'qubit'),
            new sfCommandOption('env', null, sfCommandOption::PARAMETER_REQUIRED, 'Environment', 'cli'),
            new sfCommandOption('connection', null, sfCommandOption::PARAMETER_REQUIRED, 'Connection name', 'propel'),
        ]);

        $this->namespace = 'security';
        $this->name = 'process';
        $this->briefDescription = 'Process security clearance scheduled tasks';
        $this->detailedDescription = <<<'EOF'
The [security:process|INFO] task processes scheduled security tasks:

  - Automatic declassification of objects
  - Clearance expiry notifications
  - 2FA session cleanup
  - Audit log retention enforcement

  [php symfony security:process|INFO]

Add to crontab for daily execution:
  0 1 * * * /usr/bin/php /var/www/atom/symfony security:process
EOF;
    }

    public function execute($arguments = [], $options = []): int
    {
        parent::execute($arguments, $options);

        $this->logSection('security', 'Starting security scheduled tasks');

        // Load services
        require_once sfConfig::get('sf_plugins_dir').'/ahgSecurityClearancePlugin/lib/Services/SecurityClearanceService.php';

        // 1. Process declassifications
        $this->processDeclassifications();

        // 2. Process expired clearances
        $this->processExpiredClearances();

        // 3. Send expiry warnings
        $this->sendExpiryWarnings();

        // 4. Cleanup expired 2FA sessions
        $this->cleanup2FASessions();

        // 5. Enforce audit log retention
        $this->enforceAuditRetention();

        $this->logSection('security', 'Security tasks completed');

        return 0;
    }

    /**
     * Process due declassifications.
     */
    private function processDeclassifications(): void
    {
        $this->logSection('security', 'Processing declassifications...');

        // Get system user ID (admin)
        $systemUserId = $this->getSystemUserId();

        $processed = SecurityClearanceService::processDueDeclassifications($systemUserId);

        $this->logSection('security', sprintf('Processed %d declassifications', $processed));
    }

    /**
     * Remove clearances past expires_at, as a revocation does, and record each
     * expiry in the clearance history. An expired clearance already grants
     * nothing (reads check expires_at); this keeps the table and history true.
     * It read and wrote active and expiry_date, which the table does not have,
     * so it failed on every run (catalog #314).
     */
    private function processExpiredClearances(): void
    {
        $this->logSection('security', 'Processing expired clearances...');

        $db = Illuminate\Database\Capsule\Manager::connection();

        $expired = $db->table('user_security_clearance')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', date('Y-m-d H:i:s'))
            ->get();

        $count = 0;
        foreach ($expired as $clearance) {
            $db->table('user_security_clearance')
                ->where('id', $clearance->id)
                ->delete();

            $db->table('security_clearance_history')->insert([
                'user_id' => $clearance->user_id,
                'previous_classification_id' => $clearance->classification_id,
                'new_classification_id' => null,
                'action' => 'expired',
                'changed_by' => $this->getSystemUserId(),
                'reason' => 'Automatic expiry',
                'created_at' => date('Y-m-d H:i:s'),
            ]);

            ++$count;
        }

        $this->logSection('security', sprintf('Expired %d clearances', $count));
    }

    /**
     * Send expiry warning emails.
     */
    private function sendExpiryWarnings(): void
    {
        $this->logSection('security', 'Sending expiry warnings...');

        $expiringClearances = SecurityClearanceService::getExpiringClearances(30);
        $warningsSent = 0;

        foreach ($expiringClearances as $clearance) {
            // Check if warning already sent recently
            $recentWarning = Illuminate\Database\Capsule\Manager::table('security_access_log')
                ->where('user_id', $clearance->user_id)
                ->where('action', 'expiry_warning')
                ->where('created_at', '>=', date('Y-m-d', strtotime('-7 days')))
                ->exists();

            if (!$recentWarning && $clearance->email) {
                // Send email (simplified - integrate with your email system)
                $this->sendExpiryWarningEmail($clearance);

                // Log the warning
                Illuminate\Database\Capsule\Manager::table('security_access_log')->insert([
                    'user_id' => $clearance->user_id,
                    'action' => 'expiry_warning',
                    'access_granted' => 1,
                    'justification' => sprintf('Clearance expires in %d days', $clearance->days_remaining),
                    'created_at' => date('Y-m-d H:i:s'),
                ]);

                ++$warningsSent;
            }
        }

        $this->logSection('security', sprintf('Sent %d expiry warnings', $warningsSent));
    }

    /**
     * Send expiry warning email.
     */
    private function sendExpiryWarningEmail($clearance): void
    {
        $subject = 'Security Clearance Expiry Warning';
        $body = sprintf(
            "Dear %s,\n\n".
            "Your %s security clearance will expire on %s (%d days remaining).\n\n".
            "Please contact your security administrator to request a renewal.\n\n".
            "Regards,\nSecurity Administration",
            $clearance->username,
            $clearance->clearance_name,
            $clearance->expiry_date,
            $clearance->days_remaining
        );

        // Send email using PHP mail or Symfony mailer
        try {
            $fromEmail = sfConfig::get('app_mail_from', 'noreply@' . ($_SERVER['HTTP_HOST'] ?? 'localhost'));
            $siteName = sfConfig::get('app_siteTitle', 'AtoM');

            // Try Symfony mailer first if available
            if (class_exists('sfMail')) {
                $mail = new sfMail();
                $mail->initialize();
                $mail->setFrom($fromEmail, $siteName);
                $mail->addAddress($clearance->email);
                $mail->setSubject($subject);
                $mail->setBody($body);
                $mail->send();
            } else {
                // Fallback to PHP mail
                $headers = [
                    'From: ' . $fromEmail,
                    'Reply-To: ' . $fromEmail,
                    'X-Mailer: PHP/' . phpversion(),
                    'Content-Type: text/plain; charset=UTF-8',
                ];
                mail($clearance->email, $subject, $body, implode("\r\n", $headers));
            }

            $this->logSection('security', 'Sent expiry warning to: ' . $clearance->email);
        } catch (Exception $e) {
            $this->logSection('security', 'Email failed: ' . $e->getMessage(), null, 'ERROR');
        }
    }

    /**
     * Cleanup expired 2FA sessions.
     */
    private function cleanup2FASessions(): void
    {
        $this->logSection('security', 'Cleaning up 2FA sessions...');

        $deleted = SecurityClearanceService::cleanupExpired2FASessions();

        $this->logSection('security', sprintf('Removed %d expired 2FA sessions', $deleted));
    }

    /**
     * Enforce audit log retention policy.
     */
    private function enforceAuditRetention(): void
    {
        $this->logSection('security', 'Enforcing audit retention...');

        $retentionDays = sfConfig::get('app_security_audit_retention_days', 365);
        $cutoffDate = date('Y-m-d', strtotime("-$retentionDays days"));

        $deleted = Illuminate\Database\Capsule\Manager::table('security_access_log')
            ->where('created_at', '<', $cutoffDate)
            ->delete();

        $this->logSection('security', sprintf('Removed %d old audit entries', $deleted));
    }

    /**
     * Get system user ID for automated actions.
     */
    private function getSystemUserId(): int
    {
        // Get first admin user
        // acl_user_group / acl_group (snake case); the group name lives in
        // acl_group_i18n, so match the administrator group by its fixed id.
        $admin = Illuminate\Database\Capsule\Manager::table('user')
            ->join('acl_user_group', 'user.id', '=', 'acl_user_group.user_id')
            ->where('acl_user_group.group_id', \QubitAclGroup::ADMINISTRATOR_ID)
            ->orderBy('user.id')
            ->select('user.id')
            ->first();

        return $admin ? $admin->id : 1;
    }
}
