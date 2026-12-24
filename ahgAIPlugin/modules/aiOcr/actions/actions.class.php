<?php

use AtomFramework\Http\Controllers\AhgController;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * OCR engine choice and the strips the vision engine flagged
 * (atom-ahg-plugins#194, twin of heratio#1522). A flagged strip is never
 * silently accepted: it stays listed here until a person marks it checked.
 */
class aiOcrActions extends AhgController
{
    private const SETTING_KEYS = ['engine', 'vision_model', 'vision_fallback_model', 'vision_timeout', 'tesseract_lang'];

    private function service(): \AhgAIPlugin\Services\VisionOcrService
    {
        require_once dirname(__DIR__, 3) . '/lib/Services/PageClassifier.php';
        require_once dirname(__DIR__, 3) . '/lib/Services/VisionOcrService.php';

        return new \AhgAIPlugin\Services\VisionOcrService();
    }

    private function requireStaff(): void
    {
        $this->getContext()->getConfiguration()->loadHelpers(['I18N']);
        $u = $this->getUser();
        if (!$u->isAuthenticated() || !($u->isAdministrator() || $u->hasCredential('editor'))) {
            \AtomExtensions\Services\AclService::forwardUnauthorized();
        }
    }

    /** GET: settings and open flagged strips. POST (administrators): save the settings. */
    public function executeIndex($request)
    {
        $this->requireStaff();
        $svc = $this->service();
        $this->isAdmin = $this->getUser()->isAdministrator();

        if ($request->isMethod('post')) {
            if (!$this->isAdmin) {
                \AtomExtensions\Services\AclService::forwardUnauthorized();
            }
            $model = fn ($v, $d) => preg_match('/^[A-Za-z0-9._:\/-]{1,100}$/', trim((string) $v)) ? trim((string) $v) : $d;
            $values = [
                'engine' => 'vision' === $request->getParameter('engine') ? 'vision' : 'tesseract',
                'vision_model' => $model($request->getParameter('vision_model'), $svc::DEFAULT_MODEL),
                'vision_fallback_model' => $model($request->getParameter('vision_fallback_model'), $svc::DEFAULT_FALLBACK_MODEL),
                'vision_timeout' => (string) max(30, min(1800, (int) $request->getParameter('vision_timeout') ?: $svc::DEFAULT_TIMEOUT)),
                'tesseract_lang' => preg_replace('/[^A-Za-z0-9_+]/', '', (string) $request->getParameter('tesseract_lang')),
            ];
            foreach ($values as $k => $v) {
                DB::table('ahg_ai_settings')->updateOrInsert(['feature' => 'ocr', 'setting_key' => $k], ['setting_value' => $v]);
            }
            $this->getUser()->setFlash('notice', __('OCR settings saved.'));
            $this->redirect('@ahg_ai_ocr');
        }

        $this->settings = [
            'engine' => $svc->engine(),
            'vision_model' => $svc->setting('vision_model', $svc::DEFAULT_MODEL),
            'vision_fallback_model' => $svc->setting('vision_fallback_model', $svc::DEFAULT_FALLBACK_MODEL),
            'vision_timeout' => $svc->setting('vision_timeout', (string) $svc::DEFAULT_TIMEOUT),
            'tesseract_lang' => $svc->setting('tesseract_lang'),
        ];
        $this->gatewayReady = $svc->available();
        $this->gpuHours = \AhgAIPlugin\Services\PageClassifier::gpuHours();

        $this->strips = [];
        $this->counts = ['open' => 0, 'checked' => 0, 'passed' => 0];
        if (DB::schema()->hasTable('ahg_ai_ocr_strip')) {
            foreach (DB::table('ahg_ai_ocr_strip')->select('status', DB::raw('COUNT(*) as n'))->groupBy('status')->get() as $r) {
                $this->counts[$r->status] = (int) $r->n;
            }
            $this->strips = DB::table('ahg_ai_ocr_strip as s')
                ->leftJoin('slug', 'slug.object_id', '=', 's.object_id')
                ->leftJoin('information_object as io', 'io.id', '=', 's.object_id')
                ->leftJoin('information_object_i18n as i', fn ($j) => $j->on('i.id', '=', 's.object_id')->on('i.culture', '=', 'io.source_culture'))
                ->where('s.status', 'open')->orderBy('s.id')->limit(100)
                ->get(['s.id', 's.object_id', 's.strip_no', 's.y0', 's.y1', 's.model', 's.reasons', 's.vision_text', 's.tesseract_text', 's.created_at', 'slug.slug', 'i.title'])
                ->all();
        }
        $this->getResponse()->setTitle(__('OCR engine and flagged strips'));
    }

    /** POST: mark a flagged strip checked. */
    public function executeCheck($request)
    {
        $this->requireStaff();
        if ($request->isMethod('post')) {
            $n = DB::table('ahg_ai_ocr_strip')->where('id', (int) $request->getParameter('id'))->where('status', 'open')
                ->update(['status' => 'checked', 'reviewed_by' => $this->userId(), 'reviewed_at' => date('Y-m-d H:i:s')]);
            $this->getUser()->setFlash($n ? 'notice' : 'error', $n ? __('Strip marked checked.') : __('That strip is not open.'));
        }
        $this->redirect('@ahg_ai_ocr');
    }
}
