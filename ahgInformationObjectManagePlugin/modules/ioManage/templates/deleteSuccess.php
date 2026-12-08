<?php decorate_with('layout_1col.php'); ?>

<?php slot('title'); ?>
  <h1><?php echo __('Are you sure you want to delete %1%?', ['%1%' => esc_specialchars($io['title'] ?: __('Untitled'))]); ?></h1>
<?php end_slot(); ?>

<?php slot('content'); ?>

  <?php if (!empty($errors)) { ?>
    <div class="alert alert-danger">
      <ul class="mb-0">
        <?php foreach ($sf_data->getRaw('errors') as $error) { ?>
          <li><?php echo $error; ?></li>
        <?php } ?>
      </ul>
    </div>
  <?php } ?>

  <?php if ($hasChildren) { ?>
    <div class="alert alert-warning">
      <?php echo __('This description has child records. You must delete or move all children before you can delete this description.'); ?>
    </div>
  <?php } ?>

  <?php $loans = $sf_data->getRaw('loans') ?: []; ?>
  <?php if ($loans) { ?>
    <div class="alert alert-warning" role="alert">
      <p class="mb-2"><strong><?php echo __('This record is on %1% loan(s):', ['%1%' => count($loans)]); ?></strong></p>
      <ul class="mb-2">
        <?php foreach ($loans as $loan) { ?>
          <li>
            <a href="<?php echo url_for(['module' => 'loan', 'action' => 'show', 'id' => (int) $loan['id']]); ?>"><?php echo esc_specialchars($loan['loan_number'] ?: '#'.$loan['id']); ?></a>
            - <?php echo 'in' === $loan['loan_type'] ? __('Loan in') : __('Loan out'); ?>,
            <?php echo esc_specialchars(ucfirst(str_replace('_', ' ', (string) $loan['status']))); ?>
            <?php if ($loan['title']) { ?> - <?php echo esc_specialchars($loan['title']); ?><?php } ?>
          </li>
        <?php } ?>
      </ul>
      <p class="mb-0"><?php echo __('Deleting the record keeps these loans and their history; they will show the record as deleted. Return or close an open loan first.'); ?></p>
    </div>
  <?php } ?>

  <?php echo $form->renderGlobalErrors(); ?>

  <form method="post" action="<?php echo url_for('@io_delete_override?slug=' . $io['slug']); ?>">

    <?php echo $form->renderHiddenFields(); ?>
    <input type="hidden" name="sf_method" value="delete">

    <ul class="actions mb-3 nav gap-2">
      <li><?php echo link_to(__('Cancel'), '/' . $io['slug'], ['class' => 'btn atom-btn-outline-light', 'role' => 'button']); ?></li>
      <?php if (!$hasChildren) { ?>
        <li><input class="btn atom-btn-outline-danger" type="submit" value="<?php echo __('Delete'); ?>"></li>
      <?php } ?>
    </ul>

  </form>

<?php end_slot(); ?>
