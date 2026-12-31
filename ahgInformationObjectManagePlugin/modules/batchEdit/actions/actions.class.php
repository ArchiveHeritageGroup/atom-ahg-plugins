<?php

use AtomFramework\Http\Controllers\AhgController;

/**
 * Batch edit and batch rename of archival descriptions (#204).
 *
 * One action, three steps, all POST: the clipboard posts the selected slugs
 * (step "form"), the form posts the operations back for a preview (step
 * "preview"), and the preview posts them once more to write (step "apply").
 * The slugs and the operations travel with every step as form fields, so
 * nothing is kept in the session.
 */
class batchEditActions extends AhgController
{
    /** Posted fields carried from step to step. */
    public const FIELDS = [
        'levelId', 'repositoryId', 'pubStatusId', 'accessConditions', 'reproductionConditions',
        'languages', 'languagesMode', 'subject', 'place', 'genre', 'creators',
        'eventTypeId', 'eventDate', 'eventStart', 'eventEnd',
        'renameFind', 'renameReplace', 'renameCi', 'renamePrefix', 'renameSuffix',
    ];

    private const SVC = '\\AhgInformationObjectManage\\Services\\BatchEditService';

    /** Grid rows per page. */
    public const GRID_PAGE_SIZE = 25;

    public function executeBatch($request)
    {
        $this->requireEditor();

        if (!$request->isMethod('post')) {
            $this->redirect(['module' => 'clipboard', 'action' => 'view']);
        }

        $svc = self::SVC;
        $culture = $this->culture();

        $this->slugs = $svc::normaliseSlugs($request->getPostParameter('slugs', []));
        $this->tooMany = count($this->slugs) > $svc::MAX_RECORDS;
        $this->maxRecords = $svc::MAX_RECORDS;
        [$records, $this->missing] = $svc::loadRecords($this->slugs);
        $this->slugs = array_values(array_map(static function ($r) { return (string) $r->slug; }, $records));
        $this->labels = $svc::labels($culture);
        $this->errors = [];
        $this->fieldLabels = $this->fieldLabels();
        $this->mode = 'batch';

        $this->values = [];
        foreach (self::FIELDS as $field) {
            $value = $request->getPostParameter($field);
            if (null !== $value) {
                $this->values[$field] = $value;
            }
        }

        $step = (string) $request->getPostParameter('step', 'form');
        if (!$records) {
            $this->errors[] = $this->context->i18n->__('No descriptions selected. Add descriptions to the clipboard first.');
            $step = 'form';
        }

        if ('form' !== $step && $records) {
            [$ops, $errors] = $svc::parseOperations($this->values, $culture, $this->labels);
            foreach ($errors as $error) {
                $this->errors[] = $this->context->i18n->__($error);
            }
            if (!$errors && !$svc::hasOperations($ops)) {
                $this->errors[] = $this->context->i18n->__('Nothing to change: fill in at least one field.');
            }
            if ($this->errors) {
                $step = 'form';
            }
        }

        $this->records = [];
        foreach ($records as $id => $resource) {
            $this->records[$id] = ['slug' => (string) $resource->slug, 'title' => (string) $resource->getTitle(['cultureFallback' => true])];
        }

        if ('apply' === $step) {
            @set_time_limit(0);
            $batchId = bin2hex(random_bytes(8));
            $this->results = $svc::apply($records, $ops, $this->labels, $culture, $batchId);
            $this->batchId = $batchId;
            $this->rollbackAvailable = $svc::logInstalled();
            $this->setTemplate('result');

            return;
        }

        if ('preview' === $step) {
            $this->rows = $svc::preview($records, $ops, $this->labels, $culture);
            $this->formAction = 'batch';
            $this->backStep = 'form';
            $this->setTemplate('preview');

            return;
        }

        $this->eventTypeDefault = $svc::CREATION_EVENT_ID;
    }

    /**
     * Grid editing (#289): the clipboard descriptions as a table whose cells
     * are edited from the keyboard. Like batch edit it is all POST: the slugs,
     * the chosen columns and every edited cell travel with each step (page,
     * preview, apply), and saving goes through the same write path, so the
     * preview, per-record rights, audit and rollback are the same.
     */
    public function executeGrid($request)
    {
        $this->requireEditor();
        if (!$request->isMethod('post')) {
            $this->redirect(['module' => 'clipboard', 'action' => 'view']);
        }

        $svc = self::SVC;
        $culture = $this->culture();
        $i18n = $this->context->i18n;

        $this->slugs = $svc::normaliseSlugs($request->getPostParameter('slugs', []));
        $this->tooMany = count($this->slugs) > $svc::MAX_RECORDS;
        $this->maxRecords = $svc::MAX_RECORDS;
        [$records, $this->missing] = $svc::loadRecords($this->slugs);
        $this->slugs = array_values(array_map(static function ($r) { return (string) $r->slug; }, $records));
        $this->labels = $svc::labels($culture);
        $this->fieldLabels = $this->fieldLabels();
        $this->mode = 'grid';
        $this->errors = [];
        $this->cellErrors = [];

        $cols = array_values(array_intersect(array_keys($svc::GRID_COLUMNS), (array) $request->getPostParameter('cols', [])));
        $this->cols = $cols ?: $svc::GRID_DEFAULT_COLUMNS;

        // Edited cells: only for records in this batch and fields the grid knows.
        $allowed = array_merge(...array_values($svc::GRID_COLUMNS));
        $cells = [];
        foreach ((array) $request->getPostParameter('cells', []) as $id => $fields) {
            if (isset($records[(int) $id]) && is_array($fields)) {
                foreach ($fields as $field => $value) {
                    if (in_array($field, $allowed, true) && is_string($value)) {
                        $cells[(int) $id][$field] = $value;
                    }
                }
            }
        }
        $this->cells = $cells;
        $this->values = ['cols' => $this->cols, 'cells' => $cells];

        $ids = array_keys($records);
        $this->total = count($ids);
        $this->pageCount = max(1, (int) ceil($this->total / self::GRID_PAGE_SIZE));
        $page = min($this->pageCount, max(1, (int) $request->getPostParameter('page', 1)));

        $step = (string) $request->getPostParameter('step', 'grid');
        if (!$records) {
            $this->errors[] = $i18n->__('No descriptions selected. Add descriptions to the clipboard first.');
            $step = 'grid';
        }
        if (in_array($step, ['preview', 'apply'], true)) {
            if (!$cells) {
                $this->errors[] = $i18n->__('Nothing to save: edit at least one cell.');
                $step = 'grid';
            } else {
                $this->rows = $svc::gridPreview($records, $cells, $this->labels, $culture);
                foreach ($this->rows as $id => $row) {
                    if ($row['errors']) {
                        $this->cellErrors[$id] = $row['errors'];
                    }
                }
                if ($this->cellErrors) {
                    $this->errors[] = $i18n->__('Some edited cells are not valid. Correct them, then preview again.');
                    // Open the page holding the first cell in error.
                    $page = intdiv((int) array_search(array_key_first($this->cellErrors), $ids, true), self::GRID_PAGE_SIZE) + 1;
                    $step = 'grid';
                }
            }
        }

        if ('apply' === $step) {
            @set_time_limit(0);
            $this->batchId = bin2hex(random_bytes(8));
            $this->results = $svc::gridApply($records, $cells, $this->labels, $culture, $this->batchId);
            $this->rollbackAvailable = $svc::logInstalled();
            $this->setTemplate('result');

            return;
        }

        if ('preview' === $step) {
            $this->formAction = 'grid';
            $this->backStep = 'grid';
            $this->setTemplate('preview');

            return;
        }

        $this->page = $page;
        $this->gridRows = [];
        foreach (array_slice($records, ($page - 1) * self::GRID_PAGE_SIZE, self::GRID_PAGE_SIZE, true) as $id => $resource) {
            $snap = $svc::snapshot($resource, $culture);
            $this->gridRows[$id] = [
                'slug' => $snap['slug'],
                'title' => (string) ($snap['title'] ?? $resource->getTitle(['cultureFallback' => true])),
                'values' => $svc::gridRow($snap),
                'editable' => \AtomExtensions\Services\AclService::check($resource, 'update'),
            ];
        }
        $this->rowOffset = ($page - 1) * self::GRID_PAGE_SIZE;
    }

    /**
     * Roll back a batch edit or grid save as one step (#293). GET shows what
     * would be restored; POST does it. The whole rollback is refused when any
     * record was changed after the batch, with the list of those records.
     */
    public function executeRollback($request)
    {
        $this->requireEditor();
        $svc = self::SVC;
        $i18n = $this->context->i18n;
        $user = $this->getUser();
        $userId = $user->getAttribute('user_id');
        $isAdmin = $user->hasGroup(\AtomExtensions\Constants\AclConstants::ADMINISTRATOR_ID);

        $this->batchId = (string) $request->getParameter('batch', '');
        $this->fieldLabels = $this->fieldLabels();
        $this->installed = $svc::logInstalled();
        $logRows = $svc::batchRows($this->batchId);
        if (!$logRows) {
            $this->forward404();
        }
        if (!$svc::mayRollBack($logRows, $userId, $isAdmin)) {
            \AtomExtensions\Services\AclService::forwardUnauthorized();
        }
        $this->kind = (string) $logRows[0]->kind;
        $this->ranBy = (string) $logRows[0]->username;
        $this->ranAt = (string) $logRows[0]->created_at;
        $this->alreadyRolledBack = count(array_filter($logRows, static function ($r) { return null !== $r->rolled_back_at; }));
        $labels = $svc::labels($this->culture());

        if ($request->isMethod('post')) {
            @set_time_limit(0);
            $newBatchId = bin2hex(random_bytes(8));
            [$results, $this->rows] = $svc::rollback($this->batchId, $labels, $newBatchId, $userId);
            if (null !== $results) {
                $this->results = $results;
                $this->mode = 'rollback';
                $this->rollbackAvailable = false;
                $this->setTemplate('result');

                return;
            }
            $this->refused = true;
        } else {
            [$this->rows] = $svc::rollbackPreview($logRows, $labels);
            $this->refused = false;
        }
        $this->conflicts = array_filter($this->rows, static function ($r) { return null !== $r['skip']; });
    }

    /** The user's recent batch and grid saves (everyone's for administrators). */
    public function executeHistory($request)
    {
        $this->requireEditor();
        $svc = self::SVC;
        $user = $this->getUser();
        $this->isAdmin = $user->hasGroup(\AtomExtensions\Constants\AclConstants::ADMINISTRATOR_ID);
        $this->installed = $svc::logInstalled();
        $this->page = max(1, (int) $request->getParameter('page', 1));
        $this->batches = $svc::history($user->getAttribute('user_id'), $this->isAdmin, $this->page, 51);
        $this->hasMore = count($this->batches) > 50;
        $this->batches = array_slice($this->batches, 0, 50);
    }

    /** Administrators and editors only, as for batch edit. */
    private function requireEditor(): void
    {
        $user = $this->getUser();
        if (!$user->isAuthenticated()
            || !($user->hasGroup(\AtomExtensions\Constants\AclConstants::ADMINISTRATOR_ID) || $user->hasGroup(\AtomExtensions\Constants\AclConstants::EDITOR_ID))
        ) {
            \AtomExtensions\Services\AclService::forwardUnauthorized();
        }
    }

    private function fieldLabels(): array
    {
        $i18n = $this->context->i18n;

        return [
            'title' => $i18n->__('Title'), 'identifier' => $i18n->__('Identifier'), 'levelId' => $i18n->__('Level of description'),
            'repositoryId' => $i18n->__('Repository'), 'pubStatusId' => $i18n->__('Publication status'),
            'accessConditions' => $i18n->__('Conditions governing access'),
            'reproductionConditions' => $i18n->__('Conditions governing reproduction'),
            'languages' => $i18n->__('Language(s) of material'), 'subject' => $i18n->__('Subject access points'),
            'place' => $i18n->__('Place access points'), 'genre' => $i18n->__('Genre access points'),
            'event' => $i18n->__('Date'), 'creators' => $i18n->__('Creator(s)'),
            'date' => $i18n->__('Date'), 'dateStart' => $i18n->__('Start'), 'dateEnd' => $i18n->__('End'),
            'dates' => $i18n->__('Dates'), 'removeEvents' => $i18n->__('Added dates and creators'),
        ];
    }
}
