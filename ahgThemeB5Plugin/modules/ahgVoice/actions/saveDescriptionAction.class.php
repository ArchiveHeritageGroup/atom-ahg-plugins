<?php
/**
 * AHG Voice - Save AI-generated description to record.
 *
 * POST /ahgVoice/saveDescription
 * Params: information_object_id, description, save_target, save_mode
 * Returns: JSON {success, message}
 *
 * @author Johan Pieterse <johan@theahg.co.za>
 */

use Illuminate\Database\Capsule\Manager as DB;

class ahgVoiceSaveDescriptionAction extends sfAction
{
    public function execute($request)
    {
        $this->getResponse()->setContentType('application/json');

        // Initialize Laravel DB
        require_once sfConfig::get('sf_plugins_dir') . '/ahgCorePlugin/lib/Core/AhgDb.php';
        \AhgCore\Core\AhgDb::init();

        // Auth check
        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderJson(['success' => false, 'error' => 'Authentication required'], 401);
        }

        if (!$request->isMethod('POST')) {
            return $this->renderJson(['success' => false, 'error' => 'POST required'], 405);
        }

        $ioId = (int) $request->getParameter('information_object_id');
        $description = trim($request->getParameter('description', ''));
        $saveTarget = $request->getParameter('save_target', 'description'); // description | alt_text | both | extent_and_medium | auto
        $saveMode = $request->getParameter('save_mode', 'replace'); // append | replace

        if ($ioId <= 0) {
            return $this->renderJson(['success' => false, 'error' => 'Invalid information object ID']);
        }
        if (empty($description)) {
            return $this->renderJson(['success' => false, 'error' => 'No description provided']);
        }

        // Verify the information object exists
        $io = DB::table('information_object')->where('id', $ioId)->first();
        if (!$io) {
            return $this->renderJson(['success' => false, 'error' => 'Information object not found']);
        }

        // Being signed in is not enough: a researcher can register an account.
        $resource = QubitInformationObject::getById($ioId);
        if (!$resource || QubitInformationObject::ROOT_ID == $ioId || !QubitAcl::check($resource, 'update')) {
            return $this->renderJson(['success' => false, 'error' => 'You do not have permission to edit this record'], 403);
        }

        $culture = sfConfig::get('sf_default_culture', 'en');
        $saved = [];

        // "auto" target: always save to extent_and_medium
        //  - Empty field: replace with AI-tagged content
        //  - Has [AI-described] tag: replace (re-describe)
        //  - Has human content (no AI tag): append after newline
        $autoAppend = false;
        if ($saveTarget === 'auto') {
            $i18n = DB::table('information_object_i18n')
                ->where('id', $ioId)
                ->where('culture', $culture)
                ->first();
            $extentVal = $i18n->extent_and_medium ?? '';
            $saveTarget = 'extent_and_medium';
            if (!empty(trim($extentVal)) && stripos($extentVal, '[AI-described]') === false) {
                $autoAppend = true;
            }
        }

        // Save to scope_and_content (description)
        if ($saveTarget === 'description' || $saveTarget === 'both') {
            $this->saveToI18n($ioId, 'scope_and_content', $description, $saveMode, $culture);
            $saved[] = 'description';
        }

        // Save to extent_and_medium (with AI tag prefix)
        if ($saveTarget === 'extent_and_medium') {
            $taggedDescription = '[AI-described] ' . $description;
            if ($autoAppend) {
                // Human content exists - append AI description after newline
                $this->saveToI18n($ioId, 'extent_and_medium', $taggedDescription, 'append', $culture);
                $saved[] = 'extent and medium (appended)';
            } else {
                // Empty or has existing AI tag - replace
                $this->saveToI18n($ioId, 'extent_and_medium', $taggedDescription, 'replace', $culture);
                $saved[] = 'extent and medium';
            }
        }

        // Save to digital object alt text
        if ($saveTarget === 'alt_text' || $saveTarget === 'both') {
            if ($this->saveAltText($ioId, $description, $saveMode, $culture)) {
                $saved[] = 'alt text';
            } elseif ($saveTarget === 'alt_text') {
                return $this->renderJson(['success' => false, 'error' => 'Alt text could not be saved: the record has no digital object, or the accessibility plugin (image_alt_text table) is not installed'], 422);
            }
        }

        // Audit log
        $this->logAudit($ioId, $saveTarget, $saveMode);

        return $this->renderJson([
            'success' => true,
            'message' => 'Saved to ' . implode(' and ', $saved),
        ]);
    }

    /**
     * Save text to information_object_i18n field.
     */
    protected function saveToI18n($ioId, $field, $text, $mode, $culture)
    {
        $existing = DB::table('information_object_i18n')
            ->where('id', $ioId)
            ->where('culture', $culture)
            ->first();

        if ($existing) {
            $currentVal = $existing->$field ?? '';
            $newVal = ($mode === 'append' && !empty($currentVal))
                ? $currentVal . "\n\n" . $text
                : $text;

            DB::table('information_object_i18n')
                ->where('id', $ioId)
                ->where('culture', $culture)
                ->update([$field => $newVal]);
        } else {
            DB::table('information_object_i18n')->insert([
                'id'      => $ioId,
                'culture' => $culture,
                $field    => $text,
            ]);
        }
    }

    /**
     * Save alt text for the record's master digital object.
     *
     * Alt text lives in ahgAccessibilityPlugin's image_alt_text table (one row
     * per digital object and language) - AtoM has no alt text column and no
     * digital_object_i18n table, which this used to write to, so nothing was
     * ever saved. Plugins may not call each other's classes, so this writes
     * the same table directly, guarded by hasTable.
     *
     * @return bool true when a row was written
     */
    protected function saveAltText($ioId, $text, $mode, $culture)
    {
        $text = trim((string) $text);
        if ($text === '') {
            return false;
        }

        $do = DB::table('digital_object')
            ->where('object_id', $ioId)
            ->first();

        if (!$do) {
            return false;
        }

        try {
            if (!DB::getSchemaBuilder()->hasTable('image_alt_text')) {
                return false;
            }

            $lang = $culture ?: 'en';
            $userId = $this->getUser()->getAttribute('user_id');
            $userId = $userId ? (int) $userId : null;
            $now = date('Y-m-d H:i:s');

            $existing = DB::table('image_alt_text')
                ->where('digital_object_id', $do->id)
                ->where('lang', $lang)
                ->first();

            if ($existing) {
                $currentAlt = trim((string) ($existing->alt_text ?? ''));
                $newAlt = ($mode === 'append' && $currentAlt !== '')
                    ? $currentAlt . ' ' . $text
                    : $text;

                DB::table('image_alt_text')
                    ->where('id', $existing->id)
                    ->update([
                        'alt_text' => $newAlt,
                        'updated_by' => $userId,
                        'updated_at' => $now,
                    ]);
            } else {
                DB::table('image_alt_text')->insert([
                    'digital_object_id' => $do->id,
                    'lang' => $lang,
                    'alt_text' => $text,
                    'contributed_by' => $userId,
                    'updated_by' => $userId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            return true;
        } catch (\Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);

            return false;
        }
    }

    /**
     * Log the save action.
     */
    protected function logAudit($ioId, $target, $mode)
    {
        try {
            if (!DB::getSchemaBuilder()->hasTable('audit_log')) {
                return;
            }
            DB::table('audit_log')->insert([
                'table_name' => 'information_object',
                'record_id' => $ioId,
                'action' => 'voice_ai_save_description',
                'action_description' => 'AI description saved to the record',
                'module' => 'ahgVoice',
                'user_id' => $this->getUser()->getAttribute('user_id'),
                'new_record' => json_encode([
                    'target' => $target,
                    'mode' => $mode,
                ]),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            // Silent
        }
    }

    /**
     * Render JSON response.
     */
    protected function renderJson($data, $statusCode = 200)
    {
        $response = $this->getResponse();
        $response->setStatusCode($statusCode);
        $response->setContent(json_encode($data));

        return sfView::NONE;
    }
}
