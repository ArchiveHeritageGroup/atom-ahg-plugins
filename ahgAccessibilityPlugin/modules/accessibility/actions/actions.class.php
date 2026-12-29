<?php

use AtomFramework\Http\Controllers\AhgController;

/**
 * Accessibility module - image alternative text (WCAG 1.1.1).
 *
 * index : coverage dashboard over image master digital objects + authoring list.
 * edit  : author alt text for one digital object across cultures.
 * save  : persist the edit form.
 * apiObject / apiSlug : JSON consumer API (front-end enhancer, IIIF, etc.).
 */
class accessibilityActions extends AhgController
{
    /** Active interface languages alt text may be authored in. @return string[] */
    private function languages(): array
    {
        $langs = \sfConfig::get('sf_languages', ['en']);
        if (!is_array($langs) || empty($langs)) {
            $langs = ['en'];
        }

        return array_values(array_unique($langs));
    }

    /** GET /accessibility/alt-text - coverage dashboard + authoring list. */
    public function executeIndex($request)
    {
        // #252: the alt-text worklist lists every image record, closed ones included: staff only.
        if (!$this->getUser()->hasCredential(['administrator', 'editor'], false)) {
            $this->forward('admin', 'secure');
        }
        $this->requireAuth();

        $svc = new \AhgAccessibility\Service\AltTextService();
        $filters = [
            'missing' => (bool) $request->getParameter('missing', false),
            'q' => trim((string) $request->getParameter('q', '')),
            'page' => (int) $request->getParameter('page', 1),
        ];

        $this->counts = $svc->counts();
        $this->result = $svc->imageList($filters);
        $this->filters = $filters;
    }

    /** GET /accessibility/alt-text/edit/:id - author alt text for one digital object. */
    public function executeEdit($request)
    {
        // Staff only (audit, Dec 2026): any signed-in user could call this.
        if (!$this->getUser()->hasCredential(['administrator', 'editor'], false)) {
            $this->forward('admin', 'secure');
        }
        $this->requireAuth();

        $doId = (int) $request->getParameter('id');
        $do = \Illuminate\Database\Capsule\Manager::table('digital_object')
            ->where('id', $doId)
            ->where('media_type_id', \AhgAccessibility\Service\AltTextService::MEDIA_TYPE_IMAGE)
            ->where('usage_id', \AhgAccessibility\Service\AltTextService::USAGE_MASTER)
            ->first(['id', 'name', 'object_id', 'path']);
        if (!$do) {
            $this->forward404('Image digital object not found');
        }

        $svc = new \AhgAccessibility\Service\AltTextService();
        $this->digitalObject = $do;
        $this->altMap = $svc->map($doId);
        $this->languages = $this->languages();

        $i18n = \Illuminate\Database\Capsule\Manager::table('information_object_i18n')
            ->where('id', $do->object_id)->where('culture', 'en')->first(['title']);
        $this->recordTitle = $i18n ? $i18n->title : null;
        $this->recordSlug = \Illuminate\Database\Capsule\Manager::table('slug')
            ->where('object_id', $do->object_id)->value('slug');
    }

    /** POST /accessibility/alt-text/save - persist the edit form. */
    public function executeSave($request)
    {
        // Staff only (audit, Dec 2026): any signed-in user could call this.
        if (!$this->getUser()->hasCredential(['administrator', 'editor'], false)) {
            $this->forward('admin', 'secure');
        }
        $this->requireAuth();

        $doId = (int) $request->getParameter('digital_object_id');
        $alt = (array) $request->getParameter('alt', []);
        if ($doId > 0) {
            $svc = new \AhgAccessibility\Service\AltTextService();
            foreach ($this->languages() as $lang) {
                $svc->set($doId, $lang, (string) ($alt[$lang] ?? ''), $this->userId());
            }
        }

        $this->redirect('/accessibility/alt-text/edit/' . $doId);

        return;
    }

    /**
     * POST /accessibility/alt-text/draft/:id - an English alt text draft from the AI
     * gateway's vision model (catalogue#240). Returns the text only; a person checks it
     * and saves. Refused at night (GPU hours 06:00-18:00 SAST) and for records excluded from AI.
     */
    public function executeDraft($request)
    {
        if (!$this->getUser()->isAuthenticated() || !$this->getUser()->hasCredential(['administrator', 'editor'], false)) {
            $this->forward('admin', 'secure');
        }
        $out = function (array $a) {
            $this->getResponse()->setContentType('application/json');

            return $this->renderText(json_encode($a));
        };
        if (!$request->isMethod('post')) {
            return $out(['ok' => false, 'error' => 'Not allowed.']);
        }
        $hour = (int) (new \DateTime('now', new \DateTimeZone('Africa/Johannesburg')))->format('G');
        if ($hour < 6 || $hour >= 18) {
            return $out(['ok' => false, 'error' => 'AI drafts are available between 06:00 and 18:00.']);
        }
        $do = \Illuminate\Database\Capsule\Manager::table('digital_object')
            ->where('id', (int) $request->getParameter('id'))
            ->where('usage_id', \AhgAccessibility\Service\AltTextService::USAGE_MASTER)
            ->first(['id', 'object_id', 'path', 'name', 'mime_type']);
        if (!$do) {
            return $out(['ok' => false, 'error' => 'Image not found.']);
        }
        if (class_exists('\AtomFramework\Services\AI\AiExclusionService') && \AtomFramework\Services\AI\AiExclusionService::isExcluded((int) $do->object_id)) {
            return $out(['ok' => false, 'error' => 'This record is excluded from AI. Write the alt text yourself.']);
        }
        // The reference copy (smaller) if there is one, else a plain-image master.
        $root = rtrim((string) \sfConfig::get('sf_web_dir', \sfConfig::get('sf_root_dir')), '/');
        $ref = \Illuminate\Database\Capsule\Manager::table('digital_object')->where('parent_id', $do->id)->where('usage_id', 141)->first(['path', 'name']);
        $file = null;
        foreach ([$ref, in_array($do->mime_type, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true) ? $do : null] as $f) {
            if ($f && is_file($p = $root.'/'.ltrim((string) $f->path, '/').$f->name) && filesize($p) < 8 * 1024 * 1024) {
                $file = $p;
                break;
            }
        }
        if (!$file) {
            return $out(['ok' => false, 'error' => 'No image file to look at.']);
        }
        $title = (string) \Illuminate\Database\Capsule\Manager::table('information_object_i18n')->where('id', $do->object_id)->where('culture', 'en')->value('title');
        $prompt = 'Write alternative text for this image for a blind reader of an archive catalogue. '
            .'One or two plain sentences, at most 250 characters. Describe what is visible; do not start with "Image of" or "Picture of"; '
            .'do not guess names, dates or places that are not visible. Catalogue title, for context only: '.mb_substr($title, 0, 200);
        $model = (string) (\AtomExtensions\Services\AhgSettingsService::get('voice_local_llm_model') ?: 'llava:7b');
        $res = \AtomFramework\Services\AI\AiGatewayClient::fromSettings()->visionGenerate($prompt, [base64_encode((string) file_get_contents($file))], $model, ['temperature' => 0, 'timeout' => 90]);
        $text = trim(preg_replace('/\s+/u', ' ', (string) ($res['text'] ?? '')), " \"'");
        if (empty($res['success']) || '' === $text) {
            return $out(['ok' => false, 'error' => 'The AI gateway gave no draft ('.($res['error'] ?? 'empty answer').').']);
        }

        return $out(['ok' => true, 'draft' => mb_substr($text, 0, 1000)]);
    }

    /** GET /accessibility/alt-text/api/object/:id - alt map for one digital object. */
    public function executeApiObject($request)
    {
        $doId = (int) $request->getParameter('id');
        $svc = new \AhgAccessibility\Service\AltTextService();
        // #252: alt text describes the image; none for a draft or restricted record.
        $ioId = (int) \Illuminate\Database\Capsule\Manager::table('digital_object')->where('id', $doId)->value('object_id');
        if (!$ioId || !\AtomExtensions\Services\Search\SearchAccessFilterService::getInstance()->viewerCanSee($ioId)) {
            return $this->renderJson(['digital_object_id' => $doId, 'alt' => []]);
        }

        return $this->renderJson(['digital_object_id' => $doId, 'alt' => $svc->map($doId)]);
    }

    /** GET /accessibility/alt-text/api/slug/:slug - alt for every image master on a record. */
    public function executeApiSlug($request)
    {
        $slug = (string) $request->getParameter('slug');
        $row = \Illuminate\Database\Capsule\Manager::table('slug')
            ->where('slug', $slug)->first(['object_id']);
        if (!$row || !\AtomExtensions\Services\Search\SearchAccessFilterService::getInstance()->viewerCanSee((int) $row->object_id)) { // #252
            return $this->renderJson(['slug' => $slug, 'images' => []]);
        }

        $svc = new \AhgAccessibility\Service\AltTextService();
        $images = [];
        foreach ($svc->forInformationObject((int) $row->object_id) as $d) {
            $images[] = [
                'digital_object_id' => (int) $d->id,
                'name' => $d->name,
                'alt' => $d->alt,
            ];
        }

        return $this->renderJson(['slug' => $slug, 'object_id' => (int) $row->object_id, 'images' => $images]);
    }
}
