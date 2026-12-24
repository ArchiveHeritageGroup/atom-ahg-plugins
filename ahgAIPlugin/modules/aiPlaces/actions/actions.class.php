<?php

use AtomFramework\Http\Controllers\AhgController;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * Place-name review list (atom-ahg-plugins#196, twin of heratio#1524): the place
 * names found in records' text, grouped by printed form and checked against an
 * offline GeoNames gazetteer, for a person to confirm. Records and transcripts
 * are never changed; decisions are kept in ahg_ai_place_review.
 */
class aiPlacesActions extends AhgController
{
    private const MAX_ROWS = 500;

    private function prepare(): void
    {
        $this->getContext()->getConfiguration()->loadHelpers(['I18N']);
        $u = $this->getUser();
        if (!$u->isAuthenticated() || !($u->isAdministrator() || $u->hasCredential('editor'))) {
            \AtomExtensions\Services\AclService::forwardUnauthorized();
        }
        $lib = dirname(__DIR__, 3) . '/lib/Services/';
        require_once $lib . 'PageClassifier.php';
        require_once $lib . 'GroundedEntityService.php';
        require_once $lib . 'GazetteerService.php';
    }

    /** The collection named by ?ancestor=<slug>, or null for the whole site. */
    private function ancestor($request): ?object
    {
        $slug = trim((string) $request->getParameter('ancestor'));
        if ('' === $slug) {
            return null;
        }
        $io = DB::table('slug')->join('information_object as io', 'io.id', '=', 'slug.object_id')
            ->leftJoin('information_object_i18n as i', fn ($j) => $j->on('i.id', '=', 'io.id')->on('i.culture', '=', 'io.source_culture'))
            ->where('slug.slug', $slug)->first(['io.id', 'slug.slug', 'i.title']);
        if (!$io) {
            $this->forward404('Record not found.');
        }

        return $io;
    }

    private function back(?object $io, string $filter = ''): void
    {
        $q = array_filter(['ancestor' => $io->slug ?? null, 'filter' => $filter]);
        $this->redirect('@ahg_ai_places' . ($q ? '?' . http_build_query($q) : ''));
    }

    /** GET: the review list (format=csv for a download). */
    public function executeIndex($request)
    {
        $this->prepare();
        $this->io = $this->ancestor($request);
        $this->filter = 'undecided' === $request->getParameter('filter') ? 'undecided' : '';
        $ids = $this->io
            ? \AhgAIPlugin\Services\GroundedEntityService::scope((int) $this->io->id)
            : DB::table('ahg_ner_entity')->whereIn('entity_type', ['GPE', 'LOC', 'FAC'])->distinct()->limit(20000)->pluck('object_id')->map(fn ($i) => (int) $i)->all();

        $places = (new \AhgAIPlugin\Services\GroundedEntityService())->groupedEntities($ids, ['place']);
        $this->total = count($places);
        $gz = new \AhgAIPlugin\Services\GazetteerService();
        $rows = $gz->check($places);
        $this->decisions = \AhgAIPlugin\Services\GazetteerService::decisions(array_column($rows, 'key'));
        if ('undecided' === $this->filter) {
            $rows = array_values(array_filter($rows, fn ($r) => !isset($this->decisions[$r['key']])));
        }

        if ('csv' === $request->getParameter('format')) {
            $fp = fopen('php://temp', 'w+');
            \AhgAIPlugin\Services\GazetteerService::writeCsv($fp, $rows, $this->decisions);
            rewind($fp);
            $this->getResponse()->setContentType('text/csv; charset=utf-8');
            $this->getResponse()->setHttpHeader('Content-Disposition', 'attachment; filename="place-names-' . ($this->io->slug ?? 'all') . '.csv"');

            return $this->renderText(stream_get_contents($fp));
        }

        $this->rows = array_slice($rows, 0, self::MAX_ROWS);
        $this->shown = count($rows);
        // Up to three records per name, for a quick look.
        $first = [];
        foreach ($this->rows as $r) {
            foreach (array_slice($r['item_ids'], 0, 3) as $id) {
                $first[$id] = true;
            }
        }
        $this->slugs = $first ? DB::table('slug')->whereIn('object_id', array_keys($first))->pluck('slug', 'object_id')->all() : [];
        $this->gazetteerCount = \AhgAIPlugin\Services\GazetteerService::count();
        $this->isAdmin = $this->getUser()->isAdministrator();
        $this->gpuHours = \AhgAIPlugin\Services\PageClassifier::gpuHours();
        $this->decisionLabels = ['confirmed' => __('Correct place name'), 'corrected' => __('Misspelt: correct form'), 'not_a_place' => __('Not a place'), 'unsure' => __('Unsure')];
        $this->getResponse()->setTitle(__('Place names to review'));
    }

    /** POST: record a decision on a printed place name. */
    public function executeDecide($request)
    {
        $this->prepare();
        $io = $this->ancestor($request);
        if ($request->isMethod('post')) {
            try {
                \AhgAIPlugin\Services\GazetteerService::decide(
                    (string) $request->getParameter('name'),
                    (string) $request->getParameter('decision'),
                    (string) $request->getParameter('correct_form'),
                    (string) $request->getParameter('gazetteer_name'),
                    $this->userId()
                );
                $this->getUser()->setFlash('notice', __('Decision saved.'));
            } catch (\InvalidArgumentException $e) {
                $this->getUser()->setFlash('error', $e->getMessage());
            }
        }
        $this->back($io, (string) $request->getParameter('filter'));
    }

    /** POST (administrators): load an uploaded GeoNames country file (.txt or .zip). */
    public function executeGazetteer($request)
    {
        $this->prepare();
        $io = $this->ancestor($request);
        if (!$this->getUser()->isAdministrator()) {
            \AtomExtensions\Services\AclService::forwardUnauthorized();
        }
        $file = $request->getFiles('gazetteer');
        if ($request->isMethod('post') && is_array($file) && UPLOAD_ERR_OK === ($file['error'] ?? -1) && is_uploaded_file($file['tmp_name'])) {
            $name = (string) $file['name'];
            if (!preg_match('/\.(txt|zip)$/i', $name)) {
                $this->getUser()->setFlash('error', __('Upload a GeoNames .txt or .zip file.'));
            } else {
                @set_time_limit(900);

                try {
                    $n = (new \AhgAIPlugin\Services\GazetteerService())->load($file['tmp_name'], 'geonames', $name);
                    $this->getUser()->setFlash('notice', __('%1%: %2% spelling(s) added.', ['%1%' => $name, '%2%' => $n]));
                } catch (\Throwable $e) {
                    $this->getUser()->setFlash('error', __('The file could not be read.'));
                }
            }
        } else {
            $this->getUser()->setFlash('error', __('Choose a file to upload.'));
        }
        $this->back($io);
    }

    /** POST: find names in the collection's text, in the background (by day only). */
    public function executeExtract($request)
    {
        $this->prepare();
        $io = $this->ancestor($request);
        if ($request->isMethod('post') && $io) {
            if (!\AhgAIPlugin\Services\PageClassifier::gpuHours()) {
                $this->getUser()->setFlash('error', __('The GPUs are off between 18:00 and 06:00: start this by day.'));
            } elseif (!\AtomFramework\Services\AI\AiGatewayClient::fromSettings()->isConfigured()) {
                $this->getUser()->setFlash('error', __('No AI gateway key is set.'));
            } else {
                $root = $this->config('sf_root_dir');
                $php = is_executable(PHP_BINDIR . '/php') ? PHP_BINDIR . '/php' : 'php';
                exec(sprintf(
                    'cd %s && nohup %s symfony ai:grounded-entities --ancestor=%d --skip-done >> %s 2>&1 &',
                    escapeshellarg($root),
                    escapeshellarg($php),
                    (int) $io->id,
                    escapeshellarg($root . '/log/ai-grounded-entities.log')
                ));
                $this->getUser()->setFlash('notice', __('Started: each record\'s text is read for names. Refresh this page in a few minutes; the names also appear in Entity review (AI).'));
            }
        }
        $this->back($io);
    }
}
