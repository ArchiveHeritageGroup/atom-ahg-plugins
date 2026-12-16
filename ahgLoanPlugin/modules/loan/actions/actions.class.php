<?php

use AtomFramework\Http\Controllers\AhgController;
/**
 * Shared Loan module actions.
 *
 * Handles loan management for all GLAM sectors.
 * Self-contained - does not depend on ahgMuseumPlugin.
 *
 * @author Johan Pieterse <johan@theahg.co.za>
 */
class loanActions extends AhgController
{
    /**
     * SECURITY: require an authenticated user for every loan action (the whole
     * module was previously unauthenticated - anonymous CRUD + document upload).
     * The editor/administrator credential is enforced by
     * modules/loan/config/security.yml; this is a defense-in-depth gate.
     */
    public function boot(): void
    {
        $this->requireAuth();
    }

    /**
     * Browse/list loans.
     */
    public function executeIndex($request)
    {
        $service = $this->getLoanService();
        // /loan lists every sector; /loan/gallery (etc.) lists that sector only.
        // It used to filter on museum always, hiding gallery loans everywhere.
        $service->setSector($request->getParameter('sector'));
        $sector = $request->getParameter('sector', 'museum');
        $objectId = (int) $request->getParameter('object_id');
        // The sector the list was reached on (/loan/gallery), so the filter
        // form and the paging stay on that list.
        $routeSector = $request->getParameter('sector');
        $this->routeSector = in_array($routeSector, ['museum', 'gallery', 'archive', 'library', 'dam'], true) ? $routeSector : null;

        $filters = ['sector' => $sector];
        if ($objectId) {
            $filters['object_id'] = $objectId;
        }
        if ($type = $request->getParameter('type')) {
            $filters['loan_type'] = $type;
        }
        if ($status = $request->getParameter('status')) {
            $filters['status'] = $status;
        }
        if ($request->getParameter('overdue')) {
            $filters['overdue'] = true;
        }
        if ($search = $request->getParameter('search')) {
            $filters['search'] = $search;
        }

        $page = max(1, (int) $request->getParameter('page', 1));
        $limit = 20;
        $offset = ($page - 1) * $limit;

        $result = $service->search($filters, $limit, $offset);

        // The status column shows the workflow state, as the loan page does.
        $this->loans = array_map(function ($loan) use ($service) {
            $display = $service->getStateDisplay($loan);
            $loan['current_state'] = $display['state'];
            $loan['state_label'] = $display['label'];
            $loan['state_color'] = $display['color'];

            return $loan;
        }, $result['results']);
        $this->total = $result['total'];
        $this->page = $page;
        $this->pages = ceil($result['total'] / $limit);
        $this->filters = $filters;
        $this->sector = $sector;
        $this->objectId = $objectId;
        $this->objectLabel = $objectId ? $this->getObjectLabel($objectId) : null;
        $this->sectorName = $this->getSectorName($sector);

        $this->stats = $service->getStatistics($sector);
        $this->purposes = $this->getPurposes($sector);
        $this->insuranceTypes = $this->getInsuranceTypes();
        $this->statusOptions = $service->getStatusFilterOptions();
    }

    /**
     * Show loan details.
     */
    public function executeShow($request)
    {
        $service = $this->getLoanService();

        $id = $request->getParameter('id');
        $this->loan = $service->get((int) $id);

        if (!$this->loan) {
            $this->forward404('Loan not found');
        }

        $this->sector = $this->loan['sector'] ?? 'museum';
        $this->sectorName = $this->getSectorName($this->sector);
        $this->purposes = $this->getPurposes($this->sector);
        $this->insuranceTypes = $this->getInsuranceTypes();

        // The template reads these; nothing set them, so every loan showed
        // "Pending" and no workflow buttons.
        $workflow = $service->getWorkflow($this->loan);
        $state = $service->getWorkflowState($this->loan);
        $this->currentState = $workflow->getStateLabel($state);
        $color = $workflow->getStateColor($state);
        $this->stateColor = 'default' === $color ? 'secondary' : $color;
        $this->availableTransitions = array_values($workflow->getAvailableTransitions($state));
        $this->isOverdue = !empty($this->loan['end_date'])
            && $this->loan['end_date'] < date('Y-m-d')
            && !in_array($state, \AhgLoan\Services\Loan\LoanService::FINISHED_STATUSES, true);
    }

    /**
     * Create new loan form.
     */
    public function executeAdd($request)
    {
        $service = $this->getLoanService();
        $sector = $request->getParameter('sector', 'museum');
        $objectId = $request->getParameter('object_id');

        $this->loanType = $request->getParameter('type', 'out');
        $this->sector = $sector;
        $this->objectId = $objectId;
        $this->sectorName = $this->getSectorName($sector);
        $this->purposes = $this->getPurposes($sector);
        $this->insuranceTypes = $this->getInsuranceTypes();

        // Pre-populate object info if provided
        $this->object = null;
        if ($objectId) {
            $db = $this->getDatabase();
            $this->object = $db->table('information_object as io')
                ->leftJoin('information_object_i18n as ioi', function ($join) {
                    $join->on('ioi.id', '=', 'io.id')->where('ioi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
                })
                ->where('io.id', '=', $objectId)
                ->select('io.id', 'io.identifier', 'ioi.title')
                ->first();
        }

        if ($request->isMethod('post')) {
            $userId = $this->getUser()->getAttribute('user_id', 1);

            $data = [
                'title' => $request->getParameter('title'),
                'description' => $request->getParameter('description'),
                'purpose' => $request->getParameter('purpose'),
                'partner_institution' => $request->getParameter('partner_institution'),
                'partner_contact_name' => $request->getParameter('partner_contact_name'),
                'partner_contact_email' => $request->getParameter('partner_contact_email'),
                'partner_contact_phone' => $request->getParameter('partner_contact_phone'),
                'partner_address' => $request->getParameter('partner_address'),
                'start_date' => $request->getParameter('start_date') ?: null,
                'end_date' => $request->getParameter('end_date') ?: null,
                'insurance_type' => $request->getParameter('insurance_type'),
                'insurance_value' => $request->getParameter('insurance_value') ?: null,
                'insurance_currency' => $request->getParameter('insurance_currency') ?: 'ZAR',
                'insurance_provider' => $request->getParameter('insurance_provider'),
                'loan_fee' => $request->getParameter('loan_fee') ?: null,
                'notes' => $request->getParameter('notes'),
                'sector' => $sector,
            ];

            try {
                $loanId = $service->create($this->loanType, $data, $userId);

                // Add object if specified
                if ($objectId && $this->object) {
                    $service->addObject($loanId, [
                        'information_object_id' => $objectId,
                        'object_title' => $this->object->title ?? '',
                        'object_identifier' => $this->object->identifier ?? '',
                    ]);
                }

                $this->getUser()->setFlash('notice', 'Loan created successfully');
                $this->redirect(['module' => 'loan', 'action' => 'show', 'id' => $loanId]);
            } catch (\sfStopException $e) {
                throw $e; // redirect() throws this; catching it flashed an empty error after a successful save
            } catch (\Exception $e) {
                $this->getUser()->setFlash('error', 'Error: '.$e->getMessage());
            }
        }
    }

    /**
     * Edit loan.
     */
    public function executeEdit($request)
    {
        $service = $this->getLoanService();

        $id = (int) $request->getParameter('id');
        $this->loan = $service->get($id);

        if (!$this->loan) {
            $this->forward404('Loan not found');
        }

        $this->sector = $this->loan['sector'] ?? 'museum';
        $this->sectorName = $this->getSectorName($this->sector);
        $this->purposes = $this->getPurposes($this->sector);
        $this->insuranceTypes = $this->getInsuranceTypes();

        if ($request->isMethod('post')) {
            $data = [
                'title' => $request->getParameter('title'),
                'description' => $request->getParameter('description'),
                'purpose' => $request->getParameter('purpose'),
                'partner_institution' => $request->getParameter('partner_institution'),
                'partner_contact_name' => $request->getParameter('partner_contact_name'),
                'partner_contact_email' => $request->getParameter('partner_contact_email'),
                'partner_contact_phone' => $request->getParameter('partner_contact_phone'),
                'partner_address' => $request->getParameter('partner_address'),
                'start_date' => $request->getParameter('start_date') ?: null,
                'end_date' => $request->getParameter('end_date') ?: null,
                'insurance_type' => $request->getParameter('insurance_type'),
                'insurance_value' => $request->getParameter('insurance_value') ?: null,
                'insurance_currency' => $request->getParameter('insurance_currency') ?: 'ZAR',
                'insurance_provider' => $request->getParameter('insurance_provider'),
                'loan_fee' => $request->getParameter('loan_fee') ?: null,
                'notes' => $request->getParameter('notes'),
            ];

            try {
                $service->update($id, $data);
                $this->getUser()->setFlash('notice', 'Loan updated successfully');
                $this->redirect(['module' => 'loan', 'action' => 'show', 'id' => $id]);
            } catch (\sfStopException $e) {
                throw $e; // redirect() throws this; catching it flashed an empty error after a successful save
            } catch (\Exception $e) {
                $this->getUser()->setFlash('error', 'Error: '.$e->getMessage());
            }
        }
    }

    /**
     * Generate loan agreement document.
     */
    public function executeAgreement($request)
    {
        $service = $this->getLoanService();

        $id = (int) $request->getParameter('id');
        $loan = $service->get($id);

        if (!$loan) {
            $this->forward404('Loan not found');
        }

        // Load the agreement generator
        require_once $this->config('sf_plugins_dir').'/ahgLoanPlugin/lib/Services/Loan/LoanAgreementGenerator.php';
        $generator = new \AhgLoan\Services\Loan\LoanAgreementGenerator($service);

        // Set institution details from settings if available
        // The lending institution is the repository holding the loan's objects when
        // they all share one; the site title is only the fallback (on PSIS it is
        // "AtoM/Heratio", which is no institution's name).
        $repoNames = $this->getDatabase()->table('ahg_loan_object as lo')
            ->join('information_object as io', 'io.id', '=', 'lo.information_object_id')
            ->join('actor_i18n as ai', function ($j) {
                $j->on('ai.id', '=', 'io.repository_id')->where('ai.culture', '=', 'en');
            })
            ->where('lo.loan_id', (int) $request->getParameter('id'))
            ->distinct()->pluck('ai.authorized_form_of_name')->all();

        $generator->setInstitution([
            'name' => 1 === count($repoNames) ? $repoNames[0] : $this->config('app_siteTitle', 'The Archive and Heritage Group'),
            'address' => $this->config('app_siteAddress', ''),
            'phone' => $this->config('app_sitePhone', ''),
            'email' => $this->config('app_siteEmail', ''),
        ]);

        $format = $request->getParameter('format', 'html');
        $template = $request->getParameter('template', 'standard');

        try {
            $content = $generator->generate($id, $template, $format);

            if ('pdf' === $format) {
                $this->getResponse()->setContentType('application/pdf');
                $this->getResponse()->setHttpHeader('Content-Disposition', 'inline; filename="loan-agreement-'.$loan['loan_number'].'.pdf"');
            } else {
                $this->getResponse()->setContentType('text/html; charset=utf-8');
            }

            // Send the headers before the body: echoing first sent PHP's default
            // text/html, so the PDF reached the browser labelled as a web page.
            $this->getResponse()->sendHttpHeaders();
            echo $content;

            return sfView::NONE;
        } catch (\sfStopException $e) {
            throw $e; // redirect() throws this; catching it flashed an empty error after a successful save
        } catch (\Exception $e) {
            $this->getUser()->setFlash('error', 'Error generating agreement: '.$e->getMessage());
            $this->redirect(['module' => 'loan', 'action' => 'show', 'id' => $id]);
        }
    }

    /**
     * Extend loan period.
     */
    public function executeExtend($request)
    {
        $service = $this->getLoanService();
        $id = (int) $request->getParameter('id');
        $loan = $service->get($id);

        if (!$loan) {
            $this->forward404('Loan not found');
        }

        if ($request->isMethod('post')) {
            $newEndDate = $request->getParameter('new_end_date');
            $reason = $request->getParameter('reason');

            if (!$newEndDate) {
                $this->getUser()->setFlash('error', 'New end date is required');
                $this->redirect(['module' => 'loan', 'action' => 'show', 'id' => $id]);
            }

            try {
                $service->update($id, ['end_date' => $newEndDate]);

                // Log the extension
                $db = $this->getDatabase();
                $db->table('ahg_loan_history')->insert([
                    'loan_id' => $id,
                    'action' => 'extended',
                    'details' => json_encode([
                        'previous_end_date' => $loan['end_date'],
                        'new_end_date' => $newEndDate,
                        'reason' => $reason,
                    ]),
                    'user_id' => $this->getUser()->getAttribute('user_id', 1),
                    'created_at' => date('Y-m-d H:i:s'),
                ]);

                $this->getUser()->setFlash('notice', 'Loan period extended successfully');
            } catch (\sfStopException $e) {
                throw $e; // redirect() throws this; catching it flashed an empty error after a successful save
            } catch (\Exception $e) {
                $this->getUser()->setFlash('error', 'Error: '.$e->getMessage());
            }
        }

        $this->redirect(['module' => 'loan', 'action' => 'show', 'id' => $id]);
    }

    /**
     * Record loan return.
     */
    public function executeReturn($request)
    {
        $service = $this->getLoanService();
        $id = (int) $request->getParameter('id');
        $loan = $service->get($id);

        if (!$loan) {
            $this->forward404('Loan not found');
        }

        if ($request->isMethod('post')) {
            $returnDate = $request->getParameter('return_date');
            $notes = $request->getParameter('notes');

            try {
                // Through the service: it marks the loan's objects returned and
                // writes the status and loan history.
                $service->recordReturn($id, $returnDate, $notes ?: null, (int) $this->getUser()->getAttribute('user_id', 1));

                $this->getUser()->setFlash('notice', 'Return recorded successfully');
            } catch (\sfStopException $e) {
                throw $e; // redirect() throws this; catching it flashed an empty error after a successful save
            } catch (\Exception $e) {
                $this->getUser()->setFlash('error', 'Error: '.$e->getMessage());
            }
        }

        $this->redirect(['module' => 'loan', 'action' => 'show', 'id' => $id]);
    }

    /**
     * Add object to loan.
     */
    public function executeAddObject($request)
    {
        $service = $this->getLoanService();
        $id = (int) $request->getParameter('id');

        if (!$service->get($id)) {
            $this->forward404('Loan not found');
        }

        if ($request->isMethod('post')) {
            $objectId = $request->getParameter('information_object_id');

            if (!$objectId) {
                $this->getUser()->setFlash('error', 'Please select an object');
                $this->redirect(['module' => 'loan', 'action' => 'show', 'id' => $id]);
            }

            try {
                $service->addObject($id, [
                    'information_object_id' => (int) $objectId,
                    'object_title' => $request->getParameter('object_title', ''),
                    'object_identifier' => $request->getParameter('object_identifier', ''),
                    'insurance_value' => $request->getParameter('insurance_value') ?: null,
                    'special_requirements' => $request->getParameter('special_requirements'),
                    'display_requirements' => $request->getParameter('display_requirements'),
                ]);

                $this->getUser()->setFlash('notice', 'Object added to loan');
            } catch (\sfStopException $e) {
                throw $e; // redirect() throws this; catching it flashed an empty error after a successful save
            } catch (\Exception $e) {
                $this->getUser()->setFlash('error', 'Error: '.$e->getMessage());
            }
        }

        $this->redirect(['module' => 'loan', 'action' => 'show', 'id' => $id]);
    }

    /**
     * Remove object from loan.
     */
    public function executeRemoveObject($request)
    {
        $service = $this->getLoanService();
        $loanId = (int) $request->getParameter('id');

        if (!$service->get($loanId)) {
            $this->forward404('Loan not found');
        }

        if ($request->isMethod('post')) {
            $objectId = (int) $request->getParameter('object_id');

            try {
                $service->removeObject($loanId, $objectId);
                $this->getUser()->setFlash('notice', 'Object removed from loan');
            } catch (\sfStopException $e) {
                throw $e; // redirect() throws this; catching it flashed an empty error after a successful save
            } catch (\Exception $e) {
                $this->getUser()->setFlash('error', 'Error: '.$e->getMessage());
            }
        }

        $this->redirect(['module' => 'loan', 'action' => 'show', 'id' => $loanId]);
    }

    /**
     * Upload document to loan.
     */
    public function executeUploadDocument($request)
    {
        $service = $this->getLoanService();
        $id = (int) $request->getParameter('id');
        $loan = $service->get($id);

        if (!$loan) {
            $this->forward404('Loan not found');
        }

        // Symfony 1.4 has only getFiles(): hasFile()/getFile() fell through to the request's
        // catch-all, which returns a copy of the request, so every upload was refused.
        $file = $request->isMethod('post') ? $request->getFiles('document') : [];
        if (!empty($file)) {

            if ($file['error'] === UPLOAD_ERR_OK) {
                try {
                    $uploadDir = $this->config('sf_upload_dir').'/loans/'.$id;
                    if (!is_dir($uploadDir)) {
                        mkdir($uploadDir, 0755, true);
                    }

                    // Allow-listed document/image types only (no SVG/HTML), with a
                    // server-side filename; the client name is kept as display metadata.
                    $docExts = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp',
                        'rtf', 'txt', 'csv', 'jpg', 'jpeg', 'png', 'gif', 'tif', 'tiff', 'webp', ];
                    $validation = \AtomExtensions\Services\FileValidationService::validateUpload($file, ['allowed_extensions' => $docExts]);
                    if (!$validation['valid']) {
                        throw new \RuntimeException(implode(' ', $validation['errors']));
                    }

                    $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
                    $filename = 'loandoc_'.bin2hex(random_bytes(8)).'.'.$ext;
                    $filepath = $uploadDir.'/'.$filename;

                    $moved = move_uploaded_file($file['tmp_name'], $filepath);
                    $mimeCheck = $moved ? \AtomExtensions\Services\FileValidationService::validateMime($filepath) : null;
                    if ($moved && !$mimeCheck['valid']) {
                        @unlink($filepath);
                        throw new \RuntimeException(implode(' ', $mimeCheck['errors']));
                    }

                    if ($moved) {
                        // ahg_loan_document (singular) has file_name, not filename/original_name;
                        // the client name is kept as the display file name.
                        $service->addDocument($id, (string) ($request->getParameter('document_type') ?: 'other'), $filepath, [
                            'file_name' => $file['name'],
                            'file_size' => $file['size'],
                            'mime_type' => $mimeCheck['detected_mime'],
                            'description' => $request->getParameter('description'),
                            'uploaded_by' => $this->getUser()->getAttribute('user_id', 1),
                        ]);

                        $this->getUser()->setFlash('notice', 'Document uploaded successfully');
                    } else {
                        $this->getUser()->setFlash('error', 'Failed to move uploaded file');
                    }
                } catch (\sfStopException $e) {
                    throw $e; // redirect() throws this; catching it flashed an empty error after a successful save
                } catch (\Exception $e) {
                    $this->getUser()->setFlash('error', 'Error: '.$e->getMessage());
                }
            } else {
                $this->getUser()->setFlash('error', UPLOAD_ERR_NO_FILE === ($file['error'] ?? null)
                    ? 'Choose a file to upload.' : 'Upload error: '.($file['error'] ?? 'unknown'));
            }
        }

        $this->redirect(['module' => 'loan', 'action' => 'show', 'id' => $id]);
    }

    /**
     * Search objects (AJAX).
     */
    public function executeSearchObjects($request)
    {
        $this->getResponse()->setContentType('application/json');

        $query = $request->getParameter('q', '');
        $results = ['objects' => []];

        if (strlen($query) >= 2) {
            $db = $this->getDatabase();
            $objects = $db->table('information_object as io')
                ->leftJoin('information_object_i18n as ioi', function ($join) {
                    $join->on('ioi.id', '=', 'io.id')->where('ioi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
                })
                ->where(function ($q) use ($query) {
                    $q->where('io.identifier', 'LIKE', "%{$query}%")
                      ->orWhere('ioi.title', 'LIKE', "%{$query}%");
                })
                ->whereNotNull('io.identifier')
                ->select('io.id', 'io.identifier', 'ioi.title')
                ->limit(20)
                ->get();

            foreach ($objects as $obj) {
                $results['objects'][] = [
                    'id' => $obj->id,
                    'identifier' => $obj->identifier,
                    'title' => $obj->title,
                ];
            }
        }

        echo json_encode($results);

        return sfView::NONE;
    }

    /**
     * Workflow transition (AJAX).
     */
    public function executeTransition($request)
    {
        $this->getResponse()->setContentType('application/json');

        $id = (int) $request->getParameter('id');
        $transition = $request->getParameter('transition');
        $comment = $request->getParameter('comment', '');

        $result = ['success' => false];

        try {
            $service = $this->getLoanService();
            $loan = $service->get($id);

            if (!$loan) {
                $result['error'] = 'Loan not found';
                echo json_encode($result);

                return sfView::NONE;
            }

            // Perform the transition
            $service->transition($id, $transition, $this->getUser()->getAttribute('user_id', 1), $comment);
            $result['success'] = true;
        } catch (\sfStopException $e) {
            throw $e; // redirect() throws this; catching it flashed an empty error after a successful save
        } catch (\Exception $e) {
            $result['error'] = $e->getMessage();
        }

        echo json_encode($result);

        return sfView::NONE;
    }

    /**
     * Get human-readable sector name.
     */
    /**
     * Title and identifier of the record a loan list is limited to.
     */
    private function getObjectLabel(int $objectId): string
    {
        $culture = \AtomExtensions\Helpers\CultureHelper::getCulture();
        $row = \Illuminate\Database\Capsule\Manager::table('information_object as io')
            ->leftJoin('information_object_i18n as ioi', function ($join) use ($culture) {
                $join->on('ioi.id', '=', 'io.id')->where('ioi.culture', '=', $culture);
            })
            ->where('io.id', $objectId)
            ->select('io.identifier', 'ioi.title')
            ->first();
        if (!$row) {
            return '#'.$objectId;
        }
        $label = trim((string) ($row->title ?? ''));
        if ('' !== (string) ($row->identifier ?? '')) {
            $label = '' === $label ? $row->identifier : $label.' ('.$row->identifier.')';
        }

        return '' === $label ? '#'.$objectId : $label;
    }

    private function getSectorName(string $sector): string
    {
        return [
            'museum' => 'Museum',
            'gallery' => 'Gallery',
            'archive' => 'Archive',
            'library' => 'Library',
            'dam' => 'Digital Assets',
        ][$sector] ?? ucfirst($sector);
    }

    /**
     * Get purposes for sector.
     */
    private function getPurposes(string $sector): array
    {
        $common = [
            'exhibition' => 'Exhibition',
            'research' => 'Research',
            'conservation' => 'Conservation',
            'photography' => 'Photography',
            'education' => 'Education',
        ];

        $sectorSpecific = [
            'museum' => ['touring' => 'Touring Exhibition'],
            'gallery' => ['sale' => 'Potential Sale', 'consignment' => 'Consignment'],
            'dam' => ['licensing' => 'Licensing', 'publication' => 'Publication'],
            'library' => ['interlibrary' => 'Interlibrary Loan'],
        ];

        return array_merge($common, $sectorSpecific[$sector] ?? []);
    }

    /**
     * Get insurance types.
     */
    private function getInsuranceTypes(): array
    {
        return [
            'borrower' => 'Borrower Covers',
            'lender' => 'Lender Covers',
            'shared' => 'Shared Coverage',
            'government' => 'Government Indemnity',
            'self' => 'Self-Insured',
            'none' => 'No Insurance Required',
        ];
    }

    /**
     * Get loan service.
     */
    private function getLoanService()
    {
        static $service = null;

        if (null === $service) {
            require_once $this->config('sf_plugins_dir').'/ahgLoanPlugin/lib/Services/Loan/LoanService.php';
            $db = $this->getDatabase();
            $service = new \AhgLoan\Services\Loan\LoanService($db);
        }

        return $service;
    }

    /**
     * Get database connection.
     */
    private function getDatabase()
    {
        return \Illuminate\Database\Capsule\Manager::connection();
    }
}
