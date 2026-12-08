<?php decorate_with('layout_1col.php'); ?>
<?php
// Base AtoM's record delete page, with the loans that hold the record listed first.
// The base delete action is unchanged; only this template is the theme's.
$loans = [];
if ($sf_context->getConfiguration()->isPluginEnabled('ahgLoanPlugin')) {
    try {
        $db = \Illuminate\Database\Capsule\Manager::connection();
        if ($db->getSchemaBuilder()->hasTable('ahg_loan_object') && $db->getSchemaBuilder()->hasTable('ahg_loan')) {
            $loans = $db->table('ahg_loan_object as lo')
                ->join('ahg_loan as l', 'l.id', '=', 'lo.loan_id')
                ->where('lo.information_object_id', (int) $resource->id)
                ->orderByDesc('l.id')
                ->select('l.id', 'l.loan_number', 'l.loan_type', 'l.status', 'l.title')
                ->get()->all();
        }
    } catch (\Throwable $e) {
        error_log('informationobject delete page, loans: '.$e->getMessage());
    }
}
$title = $resource->getTitle(['cultureFallback' => true]) ?: __('Untitled');
?>

<?php slot('title'); ?>
  <h1><?php echo __('Are you sure you want to delete %1%?', ['%1%' => $title]); ?></h1>
<?php end_slot(); ?>

<?php slot('content'); ?>

  <?php echo $form->renderGlobalErrors(); ?>

  <?php if ($loans) { ?>
    <div class="alert alert-warning" role="alert">
      <p class="mb-2"><strong><?php echo __('This record is on %1% loan(s):', ['%1%' => count($loans)]); ?></strong></p>
      <ul class="mb-2">
        <?php foreach ($loans as $loan) { ?>
          <li>
            <a href="<?php echo url_for(['module' => 'loan', 'action' => 'show', 'id' => (int) $loan->id]); ?>"><?php echo esc_specialchars($loan->loan_number ?: '#'.$loan->id); ?></a>
            - <?php echo 'in' === $loan->loan_type ? __('Loan in') : __('Loan out'); ?>,
            <?php echo esc_specialchars(ucfirst(str_replace('_', ' ', (string) $loan->status))); ?>
            <?php if ($loan->title) { ?> - <?php echo esc_specialchars($loan->title); ?><?php } ?>
          </li>
        <?php } ?>
      </ul>
      <p class="mb-0"><?php echo __('Deleting the record keeps these loans and their history; they will show the record as deleted. Return or close an open loan first.'); ?></p>
    </div>
  <?php } ?>

  <?php echo $form->renderFormTag(url_for(['module' => 'informationobject', 'action' => 'delete', 'slug' => $resource->slug]), ['method' => 'delete']); ?>

    <?php echo $form->renderHiddenFields(); ?>

    <?php if (0 < $count) { ?>
      <div id="content" class="p-3">
        <?php echo __('It has %1% descendants that will also be deleted:', ['%1%' => $count]); ?>
        <ul class="mb-0">
          <?php foreach ($resource->descendants as $index => $item) { ?>
            <li><?php echo link_to($item->getTitle(['cultureFallback' => true]) ?: __('Untitled'), ['module' => 'informationobject', 'slug' => $item->slug]); ?></li>
            <?php if ($index + 1 == $previewSize) { ?>
              <?php break; ?>
            <?php } ?>
          <?php } ?>
        </ul>

        <?php if ($previewIsLimited) { ?>
          <div class="alert alert-warning mt-3 mb-0">
            <?php echo __('Only %1% descriptions were shown.', ['%1%' => $previewSize]); ?>
            <?php echo link_to(
                __('View the full list of descendants.'),
                ['module' => 'informationobject', 'action' => 'browse', 'collection' => $resource->id, 'topLod' => false],
                ['class' => 'alert-link']
            ); ?>
          </div>
        <?php } ?>
      </div>
    <?php } ?>

    <ul class="actions mb-3 nav gap-2">
      <li><?php echo link_to(__('Cancel'), ['module' => 'informationobject', 'slug' => $resource->slug], ['class' => 'btn atom-btn-outline-light', 'role' => 'button']); ?></li>
      <li><input class="btn atom-btn-outline-danger" type="submit" value="<?php echo __('Delete'); ?>"></li>
    </ul>

  </form>

<?php end_slot(); ?>
