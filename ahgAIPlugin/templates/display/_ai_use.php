<?php
/*
 * "AI use" box on the record page (catalogue#334): whether AI tools may use this record,
 * with a link to change it. Shown only to people who may edit the record; renders
 * nothing for anyone else. A panel rather than a record action, because declared
 * record actions are not drawn on the record page.
 */
if (!isset($resource) || empty($resource->id)) {
    return;
}
try {
    if (!sfContext::getInstance()->getUser()->isAuthenticated() || !\QubitAcl::check($resource, 'update')) {
        return;
    }
    $why = \AtomFramework\Services\AI\AiExclusionService::explain((int) $resource->id);
} catch (\Throwable $e) {
    return;
}
?>
<section class="ahg-ai-use border rounded p-2 mb-3 d-flex flex-wrap align-items-center gap-2" aria-label="<?php echo __('AI use') ?>">
  <i class="fas fa-robot" aria-hidden="true"></i>
  <span class="small"><?php echo $why['excluded'] ? __('Excluded from AI processing') : __('AI tools may use this record') ?></span>
  <a class="btn btn-sm btn-outline-secondary ms-auto" href="<?php echo url_for(['module' => 'ai', 'action' => 'aiUse', 'id' => (int) $resource->id]) ?>"><?php echo __('AI use') ?></a>
</section>
