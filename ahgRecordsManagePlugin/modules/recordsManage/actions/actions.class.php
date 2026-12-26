<?php

use AtomFramework\Http\Controllers\AhgController;

/**
 * recordsManage module - file plan / classification scheme admin (#118), the
 * function mapping step and record declaration (#258).
 *
 * AhgController::preExecute() calls boot() and then enforces the framework
 * CSRF token on every POST.
 */
class recordsManageActions extends AhgController
{
    /** Editors may declare records; everything else is for administrators. */
    private const EDITOR_ACTIONS = ['declare'];

    public function boot(): void
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect(['module' => 'user', 'action' => 'login']);
        }
        $credential = in_array($this->getActionName(), self::EDITOR_ACTIONS, true)
            ? [['editor', 'administrator']]
            : 'administrator';
        if (!$this->getUser()->hasCredential($credential)) {
            $this->forward('admin', 'secure');
        }
    }

    protected function functionLinkService()
    {
        require_once dirname(__DIR__, 3) . '/lib/Services/FunctionLinkService.php';

        return new \AhgRecordsManage\Services\FunctionLinkService();
    }

    /**
     * POST /recordsManage/declare - declare a record under a file plan class,
     * or remove the declaration. Returns to the record page.
     */
    public function executeDeclare($request)
    {
        if (!$request->isMethod('post')) {
            $this->forward404();
        }
        $objectId = (int) $request->getParameter('object_id');
        $svc = $this->functionLinkService();
        if ('undeclare' === $request->getParameter('do')) {
            $svc->undeclare($objectId);
            $this->getUser()->setFlash('notice', __('Declaration removed.'));
        } else {
            $ok = $svc->declare($objectId, (int) $request->getParameter('fileplan_node_id'), (int) $this->getUser()->getAttribute('user_id') ?: null);
            $this->getUser()->setFlash($ok ? 'notice' : 'error', $ok ? __('Record declared under the file plan class.') : __('Could not declare the record.'));
        }

        // Back to the page the form was on, and only to a page on this site.
        $return = (string) $request->getParameter('return', '');
        if ('' === $return || '/' !== $return[0] || 0 === strpos($return, '//')) {
            $return = '/';
        }
        $this->redirect($return);
    }

    /**
     * /recordsManage/functionMapping - the mapping step between file plan
     * classes and ISDF functions: link to an existing function, create one
     * from the class, or keep them apart.
     */
    public function executeFunctionMapping($request)
    {
        $svc = $this->functionLinkService();
        $userId = (int) $this->getUser()->getAttribute('user_id') ?: null;
        $culture = $this->getUser()->getCulture() ?: 'en';

        if ($request->isMethod('post')) {
            $nodeId = (int) $request->getParameter('node_id');
            $do = (string) $request->getParameter('do');
            $ok = false;
            if ('link' === $do) {
                $ok = $svc->link($nodeId, (int) $request->getParameter('function_id'), $userId);
            } elseif ('apart' === $do) {
                $ok = $svc->keepApart($nodeId, $userId);
            } elseif ('create' === $do && class_exists('\AhgFunctionManage\Services\FunctionCrudService')) {
                $ok = null !== $svc->createFromNode($nodeId, static fn (array $data) => \AhgFunctionManage\Services\FunctionCrudService::create($data, $culture), $userId);
            } elseif ('exact' === $do) {
                $n = $svc->linkExactMatches($userId, $culture);
                $this->getUser()->setFlash('success', __('%1% classes linked to their exact match.', ['%1%' => $n]));
                $this->redirect(['module' => 'recordsManage', 'action' => 'functionMapping']);
            }
            $this->getUser()->setFlash($ok ? 'success' : 'error', $ok ? __('Mapping saved.') : __('Could not save the mapping.'));
            $this->redirect(['module' => 'recordsManage', 'action' => 'functionMapping']);
        }

        $this->rows = $svc->mappingRows($culture);
        $this->functions = $svc->functions($culture);
        $this->canCreate = class_exists('\AhgFunctionManage\Services\FunctionCrudService');
    }

    protected function filePlanService()
    {
        require_once dirname(__DIR__, 3) . '/lib/Services/FilePlanService.php';

        return new \AhgRecordsManage\Services\FilePlanService();
    }

    protected function emailService()
    {
        require_once dirname(__DIR__, 3) . '/lib/Services/EmailCaptureService.php';

        return new \AhgRecordsManage\Services\EmailCaptureService();
    }

    public function executeEmailCapture($request)
    {
        $svc = $this->emailService();
        $userId = (int) $this->getUser()->getAttribute('user_id');

        if ($request->isMethod('post')) {
            $do = $request->getParameter('do');
            try {
                if ($do === 'upload') {
                    $file = $request->getFiles('eml');
                    if (!empty($file['tmp_name']) && is_uploaded_file($file['tmp_name'])) {
                        $res = $svc->captureFromEml($file['tmp_name'], $userId);
                        $this->getUser()->setFlash('success', $res['duplicate']
                            ? 'Email already captured (duplicate Message-ID)'
                            : 'Email captured');
                    } else {
                        $this->getUser()->setFlash('error', 'No .eml file uploaded');
                    }
                } elseif ($do === 'classify') {
                    $svc->classify((int) $request->getParameter('id'),
                        (int) $request->getParameter('fileplan_node_id'),
                        $request->getParameter('disposal_class_id') ? (int) $request->getParameter('disposal_class_id') : null,
                        $userId);
                    $this->getUser()->setFlash('success', 'Email classified');
                } elseif ($do === 'declare') {
                    $ioId = $svc->declareAsRecord((int) $request->getParameter('id'), $userId);
                    $this->getUser()->setFlash($ioId ? 'success' : 'error',
                        $ioId ? 'Declared as record (information object #' . $ioId . ')' : 'Could not declare as record');
                }
            } catch (\Throwable $e) {
                $this->getUser()->setFlash('error', 'Capture failed: ' . $e->getMessage());
            }
            $this->redirect(['module' => 'recordsManage', 'action' => 'emailCapture']);
        }

        $queue = $svc->listQueue(['status' => $request->getParameter('status') ?: null]);
        $this->rows = $queue['rows'];
        $this->counts = $svc->counts();
        $this->nodes = $this->filePlanService()->getNodesForDropdown();
    }

    public function executeFilePlan($request)
    {
        $svc = $this->filePlanService();

        if ($request->isMethod('post')) {
            $do = $request->getParameter('do');
            if ($do === 'add') {
                $svc->createNode(array_merge(
                    $request->getPostParameters(),
                    ['created_by' => $this->getUser()->getAttribute('user_id')]
                ));
                $this->getUser()->setFlash('success', 'File plan node added');
            } elseif ($do === 'edit') {
                $svc->updateNode((int) $request->getParameter('id'), $request->getPostParameters());
                $this->getUser()->setFlash('success', 'Node updated');
            } elseif ($do === 'delete') {
                $ok = $svc->deleteNode((int) $request->getParameter('id'));
                $this->getUser()->setFlash($ok ? 'success' : 'error',
                    $ok ? 'Node deleted' : 'Cannot delete: node has children or linked records');
            } elseif ($do === 'move') {
                $svc->moveNode((int) $request->getParameter('id'), (int) $request->getParameter('new_parent_id'));
                $this->getUser()->setFlash('success', 'Node moved');
            }
            $this->redirect(['module' => 'recordsManage', 'action' => 'filePlan']);
        }

        $this->nodes = $svc->getTreeFlat();
        $this->dropdown = $svc->getNodesForDropdown();
        $this->stats = $svc->getStats();
        $this->functionNames = array_map(static fn ($f) => $f->name, $this->functionLinkService()->functions($this->getUser()->getCulture() ?: 'en'));
        $editId = (int) $request->getParameter('edit', 0);
        $this->editNode = $editId ? $svc->getNode($editId) : null;
    }
}
