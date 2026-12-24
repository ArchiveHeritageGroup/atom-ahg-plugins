<?php

use AtomFramework\Http\Controllers\AhgController;

class staticPageManageActions extends AhgController
{
    /**
     * List all static pages.
     */
    public function executeList($request)
    {
        // Require administrator or editor
        if (!$this->getUser()->isAdministrator()) {
            $this->forward('admin', 'secure');

            return;
        }

        $culture = $this->culture();

        $this->response->setTitle(__('Static pages') . ' - ' . $this->response->getTitle());

        $this->pages = \AhgStaticPage\Services\StaticPageCrudService::getAll($culture);
    }

    /**
     * Edit or create a static page.
     */
    public function executeEdit($request)
    {
        // Require administrator or editor
        if (!$this->getUser()->isAdministrator()) {
            $this->forward('admin', 'secure');

            return;
        }

        $culture = $this->culture();
        $this->form = new sfForm();
        $this->form->getValidatorSchema()->setOption('allow_extra_fields', true);

        // Resolve ID: can come from route parameter or 'home' keyword
        $idParam = $request->getParameter('id');
        $this->pageId = null;

        if ('home' === $idParam) {
            // Special route for home page editing
            $this->pageId = \AhgStaticPage\Services\StaticPageCrudService::getHomePageId();
            if (!$this->pageId) {
                $this->forward404(__('Home page not found.'));
            }
        } elseif (!empty($idParam) && is_numeric($idParam)) {
            $this->pageId = (int) $idParam;
        }

        $this->isNew = empty($this->pageId);

        if (!$this->isNew) {
            $this->pageRecord = \AhgStaticPage\Services\StaticPageCrudService::getById($this->pageId, $culture);
            if (!$this->pageRecord) {
                $this->forward404();
            }

            $this->isProtected = \AhgStaticPage\Services\StaticPageCrudService::isProtected($this->pageId);

            $title = $this->pageRecord['title'] ?: __('Untitled');
            $this->response->setTitle(__('Edit %1%', ['%1%' => $title]) . ' - ' . $this->response->getTitle());
        } else {
            $this->pageRecord = [
                'id' => null,
                'title' => '',
                'content' => '',
                'slug' => '',
                'sourceCulture' => $culture,
            ];
            $this->isProtected = false;
            $this->response->setTitle(__('Add static page') . ' - ' . $this->response->getTitle());
        }

        // Page images (catalog #317): the list and the token for the
        // separate upload/delete forms on this page.
        $this->imageDir = \AhgStaticPage\Services\StaticPageImageService::directory();
        $this->images = \AhgStaticPage\Services\StaticPageImageService::listImages($this->imageDir);
        $this->imageCsrf = $this->form->isCSRFProtected()
            ? [sfForm::getCSRFFieldName() => $this->form->getCSRFToken()]
            : [];
        $this->maxImageBytes = \AhgStaticPage\Services\StaticPageImageService::MAX_BYTES;

        // Handle POST
        if ($request->isMethod('post')) {
            $this->form->bind($request->getPostParameters());

            $this->errors = [];

            // The form carried a CSRF token but it was never checked.
            if (!$this->form->isValid()) {
                $this->errors[] = __('Your session has expired or the form was tampered with. Please try again.');
            }
            $title = trim($request->getParameter('title', ''));
            $slug = trim($request->getParameter('slug', ''));
            $content = $request->getParameter('content', '');

            // Validate
            if (empty($title)) {
                $this->errors[] = __('Title is required.');
            }

            if (empty($this->errors)) {
                $data = [
                    'title' => $title,
                    'content' => $content,
                ];

                // Only include slug if not protected
                if (!$this->isProtected && !empty($slug)) {
                    $data['slug'] = $slug;
                }

                if ($this->isNew) {
                    $newId = \AhgStaticPage\Services\StaticPageCrudService::create($data, $culture);
                    $this->getUser()->setFlash('notice', __('Static page created.'));
                    $this->redirect('@staticpage_list');
                } else {
                    \AhgStaticPage\Services\StaticPageCrudService::update($this->pageId, $data, $culture);
                    $this->getUser()->setFlash('notice', __('Static page updated.'));
                    $this->redirect('@staticpage_list');
                }
            }

            // If errors, update record with submitted values for re-display
            $this->pageRecord['title'] = $title;
            $this->pageRecord['content'] = $content;
            if (!$this->isProtected) {
                $this->pageRecord['slug'] = $slug;
            }
        }
    }

    /**
     * Upload a static page image (catalog #317). POST only, CSRF checked,
     * administrators and editors only. Answers JSON when asked for it,
     * otherwise redirects back to the page being edited.
     */
    public function executeImageUpload($request)
    {
        $error = $this->checkImageRequest($request);
        $result = null;

        if (null === $error) {
            $files = $request->getFiles();
            $file = $files['image'] ?? null;

            if (!is_array($file) || is_array($file['tmp_name'] ?? null)) {
                $error = __('No file was uploaded.');
            } else {
                try {
                    $name = \AhgStaticPage\Services\StaticPageImageService::store(
                        $file,
                        \AhgStaticPage\Services\StaticPageImageService::directory()
                    );
                    $result = [
                        'name' => $name,
                        'url' => \AhgStaticPage\Services\StaticPageImageService::url($name),
                    ];
                } catch (\RuntimeException $e) {
                    $error = __($e->getMessage());
                }
            }
        }

        return $this->imageResponse($request, $error, $result, __('Image uploaded.'));
    }

    /**
     * Delete a static page image (catalog #317). Same guards as the upload.
     */
    public function executeImageDelete($request)
    {
        $error = $this->checkImageRequest($request);

        if (null === $error) {
            $name = (string) $request->getPostParameter('name', '');
            if (!\AhgStaticPage\Services\StaticPageImageService::delete(
                \AhgStaticPage\Services\StaticPageImageService::directory(),
                $name
            )) {
                $error = __('The image could not be deleted.');
            }
        }

        return $this->imageResponse($request, $error, null, __('Image deleted.'));
    }

    /**
     * Shared guard: signed-in administrator or editor, POST, valid CSRF token.
     * Returns an error message, or null when the request may proceed.
     */
    protected function checkImageRequest($request): ?string
    {
        $user = $this->getUser();
        if (!$user->isAuthenticated() || !$user->hasCredential(['administrator', 'editor'], false)) {
            $this->getResponse()->setStatusCode(403);

            return __('You do not have permission to manage static page images.');
        }

        if (!$request->isMethod('post')) {
            $this->getResponse()->setStatusCode(405);

            return __('Method not allowed.');
        }

        $form = new sfForm();
        $form->getValidatorSchema()->setOption('allow_extra_fields', true);
        $form->bind($request->getPostParameters());
        if (!$form->isValid()) {
            $this->getResponse()->setStatusCode(403);

            return __('Your session has expired. Reload the page and try again.');
        }

        return null;
    }

    protected function imageResponse($request, ?string $error, ?array $result, string $notice)
    {
        $wantsJson = false !== strpos((string) $request->getHttpHeader('Accept'), 'application/json');

        if ($wantsJson) {
            if (null !== $error && $this->getResponse()->getStatusCode() < 400) {
                $this->getResponse()->setStatusCode(422);
            }

            return $this->renderJson(null === $error ? ['ok' => true] + ($result ?? []) : ['ok' => false, 'error' => $error]);
        }

        $this->getUser()->setFlash(null === $error ? 'notice' : 'error', $error ?? $notice);

        // Back to the page being edited; a bare id only, never a URL.
        $pageId = (int) $request->getPostParameter('page_id', 0);
        $this->redirect($pageId > 0 ? '@staticpage_edit?id='.$pageId : '@staticpage_add');
    }

    /**
     * Delete a static page (with confirmation).
     */
    public function executeDelete($request)
    {
        // Require administrator
        if (!$this->getUser()->isAdministrator()) {
            $this->forward('admin', 'secure');

            return;
        }

        $culture = $this->culture();
        $this->form = new sfForm();
        $id = (int) $request->getParameter('id');

        $this->pageRecord = \AhgStaticPage\Services\StaticPageCrudService::getById($id, $culture);
        if (!$this->pageRecord) {
            $this->forward404();
        }

        // Cannot delete protected pages
        if (\AhgStaticPage\Services\StaticPageCrudService::isProtected($id)) {
            $this->getUser()->setFlash('error', __('This page is protected and cannot be deleted.'));
            $this->redirect('@staticpage_list');
        }

        if ($request->isMethod('delete')) {
            $this->form->bind($request->getPostParameters());
            if ($this->form->isValid()) {
                try {
                    \AhgStaticPage\Services\StaticPageCrudService::delete($id);
                    $this->getUser()->setFlash('notice', __('Static page deleted.'));
                } catch (\RuntimeException $e) {
                    $this->getUser()->setFlash('error', $e->getMessage());
                }
                $this->redirect('@staticpage_list');
            }
        }
    }
}
