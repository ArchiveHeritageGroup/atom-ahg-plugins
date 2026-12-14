<?php

use AtomExtensions\Services\AclService;
use AtomFramework\Http\Controllers\AhgController;

/**
 * User activity report.
 *
 * The audit trail plugin records user activity and has the report for it, so this
 * address leads there. The report that used to live here read tables AtoM does not
 * have and could never show anything.
 */
class reportsReportUserAction extends AhgController
{
    public function execute($request)
    {
        if (!$this->getUser()->isAdministrator()) {
            AclService::forwardUnauthorized();
        }

        if (in_array('ahgAuditTrailPlugin', sfProjectConfiguration::getActive()->getPlugins(), true)) {
            $this->redirect(['module' => 'auditTrail', 'action' => 'statistics']);
        }

        $this->getUser()->setFlash('error', 'User activity needs the audit trail plugin, which is not switched on.');
        $this->redirect(['module' => 'reports', 'action' => 'index']);
    }
}
