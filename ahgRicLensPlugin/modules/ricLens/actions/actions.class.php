<?php

use AhgRicLens\Lens\LensAccess;
use AhgRicLens\Lens\LensCatalogue;
use AhgRicLens\Lens\LensDefinition;
use AhgRicLens\Lens\LensError;
use AhgRicLens\Lens\LensStore;
use AhgRicLens\Lens\LensView;
use AhgRicLens\Lens\LensVocabulary;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * Contextual lenses on the screen: the list, the form (from a preset, from
 * nothing, or from a pasted definition), a lens's page, its runs, and each
 * result as a graph and a table. Who may see or change what is decided by
 * LensStore; what an entity may be named is decided by LensAccess.
 */
class ricLensActions extends sfActions
{
    public function preExecute()
    {
        // The autoloader is registered by the plugin configuration; this keeps the module usable if it is loaded first.
        foreach (['LensError', 'LensVocabulary', 'LensDefinition', 'LensAccess', 'LensCatalogue', 'LensTraversal', 'LensManifest', 'LensStore', 'LensView'] as $class) {
            require_once __DIR__.'/../../../lib/Lens/'.$class.'.php';
        }
        $this->base = $this->base();
        $this->store = new LensStore($this->base);
        $this->access = LensAccess::current();
        $this->userId = $this->access->userId();
        $this->authenticated = $this->getUser()->isAuthenticated();
        $this->mayPublish = $this->authenticated && $this->getUser()->hasCredential(['administrator', 'editor'], false);
    }

    public function executeIndex(sfWebRequest $request)
    {
        $this->lenses = $this->store->visible($this->userId, $this->authenticated);
        $this->presets = LensVocabulary::PRESETS;
    }

    public function executeNew(sfWebRequest $request)
    {
        $preset = (string) $request->getParameter('preset', 'research');
        $preset = isset(LensVocabulary::PRESETS[$preset]) ? $preset : 'research';
        $start = LensVocabulary::PRESETS[$preset];
        $seed = trim((string) $request->getParameter('seed', ''));
        $this->form = [
            'title' => '', 'purpose' => '', 'seeds' => '' !== $seed ? $seed : '',
            'predicates' => $start['predicates'], 'direction' => $start['direction'], 'depth' => $start['depth'],
            'entityTypes' => [], 'assertionKinds' => ['documented'], 'reviewStatuses' => ['accepted'], 'limits' => [],
        ];
        $this->preset = $preset;
        $this->lens = null;
        $this->baseRevision = 0;
        $this->error = null;
        $this->setTemplate('edit');
    }

    public function executeEdit(sfWebRequest $request)
    {
        $lens = $this->lensFor($request, true);
        $definition = $this->store->definition($lens);
        $this->form = $this->formFrom($definition->data);
        $this->preset = null;
        $this->lens = $lens;
        $this->baseRevision = (int) $lens->current_revision;
        $this->error = null;
    }

    public function executeSave(sfWebRequest $request)
    {
        $this->requirePost($request);
        $uuid = (string) $request->getParameter('lens', '');
        $lens = '' !== $uuid ? $this->store->find($uuid) : null;
        if ('' !== $uuid && (null === $lens || !LensStore::canEdit($lens, $this->userId, $this->mayPublish))) {
            $this->forward404();
        }

        $pasted = trim((string) $request->getParameter('definition_json', ''));
        try {
            if ('' !== $pasted) {
                $data = json_decode($pasted, true);
                if (!is_array($data)) {
                    throw new LensError(LensError::INVALID, 'The pasted definition is not valid JSON.');
                }
                $typed = [];
            } else {
                [$data, $typed] = $this->dataFrom($request);
            }
            $definition = LensDefinition::parse($data, $this->base);
            $this->checkSeeds($definition, $typed);
            if (null === $lens) {
                $uuid = $this->store->create($definition, (int) $this->userId);
            } else {
                $this->store->revise($lens, (int) $request->getParameter('base_revision'), $definition, (int) $this->userId);
            }
        } catch (LensError $e) {
            $this->getResponse()->setStatusCode($e->httpStatus());
            $this->form = isset($data) && is_array($data) ? $this->formFrom($data, $typed ?? []) : $this->formFrom([]);
            $this->preset = null;
            $this->lens = $lens;
            $this->baseRevision = (int) $request->getParameter('base_revision');
            $this->error = $e->getMessage();
            $this->pasted = $pasted;
            $this->setTemplate('edit');

            return sfView::SUCCESS;
        }

        if ($request->getParameter('and_run')) {
            return $this->runAndShow($this->store->find($uuid));
        }
        $this->redirect('@ric_lens_show?lens='.$uuid);
    }

    public function executeShow(sfWebRequest $request)
    {
        $lens = $this->lensFor($request, false);
        $definition = $this->store->definition($lens);
        $this->lens = $lens;
        $this->definition = $definition->data;
        $this->canEdit = LensStore::canEdit($lens, $this->userId, $this->mayPublish);
        // Starting points the reader may not read are left off the page, without a count.
        $catalogue = new LensCatalogue($this->base);
        $seeds = array_keys($this->access->readable(array_values($catalogue->resolve($definition->data['seeds']))));
        $this->seeds = [];
        $labels = $catalogue->labels($seeds, $this->culture());
        $pages = $catalogue->pages($seeds);
        foreach ($seeds as $key) {
            $this->seeds[] = ['label' => $labels[$key], 'page' => $pages[$key] ?? null];
        }
        $this->revisions = $this->store->revisions($lens);
        $this->runs = $this->store->runs($lens, $this->userId);
        $this->notice = $this->getUser()->getFlash('ric_lens_notice');
    }

    public function executeRun(sfWebRequest $request)
    {
        $this->requirePost($request);

        return $this->runAndShow($this->lensFor($request, false));
    }

    public function executeResult(sfWebRequest $request)
    {
        [$execution, $lens] = $this->runFor($request);
        $this->lens = $lens;
        $this->execution = $execution;
        $this->lensView = null;
        $this->error = null;
        try {
            $this->lensView = new LensView($execution, $this->store->definition($lens, (int) $execution->revision), new LensCatalogue($this->base), $this->access, $this->culture());
        } catch (LensError $e) {
            $this->getResponse()->setStatusCode($e->httpStatus());
            $this->error = $e->getMessage();
        }
        $this->canRun = LensStore::canView($lens, $this->userId, $this->authenticated);
        $this->resultIri = $this->store->resultIri($execution->uuid);
    }

    /** The manifest as kept, after the same check the page makes. */
    public function executeManifest(sfWebRequest $request)
    {
        [$execution, $lens] = $this->runFor($request);
        try {
            new LensView($execution, $this->store->definition($lens, (int) $execution->revision), new LensCatalogue($this->base), $this->access);
        } catch (LensError $e) {
            return $this->json(['error' => ['code' => $e->errorCode, 'message' => $e->getMessage()]], $e->httpStatus());
        }
        $this->getResponse()->setHttpHeader('Cache-Control', 'private, no-store');
        $this->getResponse()->setHttpHeader('Content-Disposition', 'attachment; filename="lens-result-'.$execution->uuid.'.json"');
        $this->getResponse()->setHttpHeader('X-Lens-Checksum', 'sha-256='.$execution->checksum);
        $this->getResponse()->setContentType('application/json; charset=utf-8');

        return $this->renderText($execution->manifest);
    }

    /** The definition names its starting points, so it downloads only for who may revise the lens. */
    public function executeDefinition(sfWebRequest $request)
    {
        $lens = $this->lensFor($request, true);
        $revision = (int) $request->getParameter('revision', 0) ?: null;
        $definition = $this->store->definition($lens, $revision);
        $creator = DB::table('user')->where('id', $lens->owner_id)->value('username');
        $this->getResponse()->setHttpHeader('Content-Disposition', 'attachment; filename="lens-'.$lens->uuid.'.json"');
        $this->getResponse()->setHttpHeader('Cache-Control', 'private, no-store');

        return $this->json($definition->exchange($this->store->lensIri($lens->uuid), $revision ?? (int) $lens->current_revision, $creator ? (string) $creator : null));
    }

    public function executeShare(sfWebRequest $request)
    {
        $this->requirePost($request);
        $lens = $this->lensFor($request, true);
        try {
            $this->store->share($lens, (string) $request->getParameter('visibility'), $this->mayPublish);
            $this->getUser()->setFlash('ric_lens_notice', 'Who may see the lens was changed.');
        } catch (LensError $e) {
            $this->getUser()->setFlash('ric_lens_notice', $e->getMessage());
        }
        $this->redirect('@ric_lens_show?lens='.$lens->uuid);
    }

    public function executeDelete(sfWebRequest $request)
    {
        $this->requirePost($request);
        $this->store->delete($this->lensFor($request, true));
        $this->redirect('@ric_lens_index');
    }

    /**
     * Starting points to choose from: units of description, authority records,
     * repositories and places whose name holds the words, only those the
     * reader may read. Signed-in readers only.
     */
    public function executeFind(sfWebRequest $request)
    {
        $q = trim((string) $request->getParameter('q', ''));
        if (mb_strlen($q) < 2 || mb_strlen($q) > 100) {
            return $this->json(['results' => []]);
        }
        $like = '%'.addcslashes($q, '%_\\').'%';
        $culture = $this->culture();
        $ids = array_merge(
            DB::table('information_object_i18n')->where('title', 'like', $like)->where('id', '>', 1)->orderBy('id')->limit(60)->pluck('id')->all(),
            DB::table('actor_i18n')->where('authorized_form_of_name', 'like', $like)->orderBy('id')->limit(60)->pluck('id')->all(),
            DB::table('term_i18n as t')->join('term', 'term.id', '=', 't.id')->whereIn('term.taxonomy_id', array_keys(LensVocabulary::TERM_TAXONOMIES))
                ->where('t.name', 'like', $like)->orderBy('t.id')->limit(60)->pluck('t.id')->all()
        );
        $catalogue = new LensCatalogue($this->base);
        $keys = [];
        foreach ($catalogue->kinds($ids) as $id => $kind) {
            if ('event' !== $kind) {
                $keys[] = $kind.':'.$id;
            }
        }
        $keys = array_slice(array_keys($this->access->readable($keys)), 0, 25);
        $labels = $catalogue->labels($keys, $culture);
        $classes = $catalogue->classes($keys);
        $iris = $catalogue->iris($keys);
        $out = [];
        foreach ($keys as $key) {
            $out[] = ['iri' => $iris[$key], 'label' => $labels[$key], 'type' => LensVocabulary::ENTITY_TYPES[$classes[$key]] ?? $classes[$key]];
        }

        return $this->json(['results' => $out]);
    }

    // ------------------------------------------------------------------ helpers

    private function runAndShow(object $lens)
    {
        @set_time_limit(60);
        try {
            $run = $this->store->execute($lens, new LensCatalogue($this->base), $this->access);
        } catch (LensError $e) {
            $this->getUser()->setFlash('ric_lens_notice', $e->getMessage());
            $this->redirect('@ric_lens_show?lens='.$lens->uuid);
        }
        $this->redirect('@ric_lens_result?run='.$run);
    }

    /** The lens named in the route, if this reader may see it (and change it, when asked). */
    private function lensFor(sfWebRequest $request, bool $toChange): object
    {
        $lens = $this->store->find((string) $request->getParameter('lens', ''));
        if (null === $lens || !LensStore::canView($lens, $this->userId, $this->authenticated)
            || ($toChange && !LensStore::canEdit($lens, $this->userId, $this->mayPublish))) {
            $this->forward404();
        }

        return $lens;
    }

    /** @return array{0: object, 1: object} */
    private function runFor(sfWebRequest $request): array
    {
        $execution = $this->store->execution((string) $request->getParameter('run', ''));
        $lens = null !== $execution ? DB::table('ric_lens')->where('id', $execution->lens_id)->first() : null;
        if (null === $execution || null === $lens || !LensStore::mayOpenRun($execution, $lens, $this->userId, $this->authenticated)) {
            $this->forward404();
        }

        return [$execution, $lens];
    }

    private function requirePost(sfWebRequest $request): void
    {
        $token = class_exists('\AtomFramework\Services\CsrfService') ? AtomFramework\Services\CsrfService::getTokenFromRequest() : null;
        if (!$request->isMethod('post') || null === $token || !AtomFramework\Services\CsrfService::validateToken($token)) {
            $response = $this->getResponse();
            $response->setStatusCode(403);
            $response->setContentType('text/plain; charset=utf-8');
            $response->setContent('The form has expired. Go back, reload the page and try again.');
            $response->send();

            throw new sfStopException();
        }
    }

    /**
     * The form, read into a definition. Each starting point may be typed as an
     * IRI or as a slug of this catalogue.
     *
     * @return array{0: array<string, mixed>, 1: array<string, string>} the data, and IRI => what was typed
     */
    private function dataFrom(sfWebRequest $request): array
    {
        $typed = [];
        foreach (preg_split('/\R/', (string) $request->getParameter('seeds', '')) as $line) {
            $line = trim($line);
            if ('' === $line) {
                continue;
            }
            $iri = 1 === preg_match('#^https?://#', $line) ? $line : $this->base.'/'.ltrim($line, '/');
            $typed[$iri] = $line;
        }
        $list = static fn ($v) => array_values(array_filter(array_map('strval', (array) $v), 'strlen'));
        $data = [
            'schemaVersion' => LensDefinition::VERSION,
            'title' => (string) $request->getParameter('title', ''),
            'purpose' => (string) $request->getParameter('purpose', ''),
            'seeds' => array_keys($typed),
            'predicates' => array_map([LensVocabulary::class, 'iri'], $list($request->getParameter('predicates', []))),
            'direction' => (string) $request->getParameter('direction', ''),
            'depth' => ctype_digit((string) $request->getParameter('depth', '')) ? (int) $request->getParameter('depth') : -1,
            'entityTypes' => array_map([LensVocabulary::class, 'iri'], $list($request->getParameter('entityTypes', []))),
            'assertionKinds' => $list($request->getParameter('assertionKinds', [])),
            'reviewStatuses' => $list($request->getParameter('reviewStatuses', [])),
        ];
        $limits = [];
        foreach (array_keys(LensVocabulary::CEILING) as $key) {
            $value = trim((string) $request->getParameter('limit_'.$key, ''));
            if ('' !== $value) {
                $limits[$key] = ctype_digit($value) ? (int) $value : -1;
            }
        }
        if ([] !== $limits) {
            $data['limits'] = $limits;
        }

        return [$data, $typed];
    }

    /** Every starting point names an entity the keeper may read; one that does not is refused, the same way whether it is missing or hidden. */
    private function checkSeeds(LensDefinition $definition, array $typed): void
    {
        $catalogue = new LensCatalogue($this->base);
        $resolved = $catalogue->resolve($definition->data['seeds']);
        $readable = $this->access->readable(array_values($resolved));
        foreach ($definition->data['seeds'] as $iri) {
            if (!isset($resolved[$iri]) || !isset($readable[$resolved[$iri]])) {
                throw new LensError(LensError::INVALID, 'This catalogue has nothing you may read at: '.mb_substr($typed[$iri] ?? $iri, 0, 200));
            }
        }
    }

    /** @return array<string, mixed> */
    private function formFrom(array $data, array $typed = []): array
    {
        $local = static fn ($v) => array_values(array_filter(array_map(static fn ($i) => is_string($i) ? (LensVocabulary::local($i) ?? '') : '', (array) $v), 'strlen'));
        $seeds = [];
        foreach ((array) ($data['seeds'] ?? []) as $iri) {
            if (is_string($iri)) {
                $seeds[] = $typed[$iri] ?? $iri;
            }
        }

        return [
            'title' => is_string($data['title'] ?? null) ? $data['title'] : '',
            'purpose' => is_string($data['purpose'] ?? null) ? $data['purpose'] : '',
            'seeds' => implode("\n", $seeds),
            'predicates' => $local($data['predicates'] ?? []),
            'direction' => is_string($data['direction'] ?? null) ? $data['direction'] : 'both',
            'depth' => is_int($data['depth'] ?? null) ? $data['depth'] : 1,
            'entityTypes' => $local($data['entityTypes'] ?? []),
            'assertionKinds' => array_values(array_filter((array) ($data['assertionKinds'] ?? ['documented']), 'is_string')),
            'reviewStatuses' => array_values(array_filter((array) ($data['reviewStatuses'] ?? ['accepted']), 'is_string')),
            'limits' => is_array($data['limits'] ?? null) ? $data['limits'] : [],
        ];
    }

    private function json(array $data, int $status = 200)
    {
        $this->getResponse()->setStatusCode($status);
        $this->getResponse()->setContentType('application/json; charset=utf-8');

        return $this->renderText(json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    private function base(): string
    {
        $configured = rtrim((string) sfConfig::get('app_siteBaseUrl', ''), '/');

        return '' !== $configured ? $configured : rtrim($this->getRequest()->getUriPrefix().$this->getRequest()->getRelativeUrlRoot(), '/');
    }

    private function culture(): string
    {
        return (string) ($this->getUser()->getCulture() ?: 'en');
    }
}
