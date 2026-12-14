<?php decorate_with('layout_1col'); ?>

<?php slot('title'); ?>
  <h1>Site name settings</h1>
<?php end_slot(); ?>

<?php if ('1' === (string) $saved) { ?>
  <div class="alert alert-success" role="status">Settings saved.</div>
<?php } elseif ('0' === (string) $saved) { ?>
  <div class="alert alert-danger" role="alert">The settings could not be saved.</div>
<?php } ?>

<form method="post" action="<?php echo url_for('@site_record_settings'); ?>">
  <?php // The CSRF token is added by ahgCorePlugin; see editSuccess.php. ?>

  <div class="form-check mb-3">
    <input class="form-check-input" type="checkbox" id="restricted" name="restricted" value="1"
           aria-describedby="restricted-help" <?php echo $restricted ? 'checked' : ''; ?>>
    <label class="form-check-label" for="restricted"><strong>Show site codes instead of site names</strong></label>
    <div class="form-text" id="restricted-help">
      When ticked, only editors and administrators see site names. Everyone else sees the site code on
      pages, in web addresses, searches and exports. Untick to show the names to everyone again.
    </div>
  </div>

  <div class="mb-3">
    <label class="form-label" for="names_public">Names that stay visible to everyone</label>
    <textarea class="form-control" id="names_public" name="names_public" rows="5"
              aria-describedby="names-help"><?php echo esc_specialchars($sf_data->getRaw('namesPublic')); ?></textarea>
    <div class="form-text" id="names-help">One name on each line, for example a town that also has a site record.</div>
  </div>

  <button type="submit" class="btn btn-primary">Save</button>
  <a class="btn btn-outline-secondary" href="<?php echo url_for('@site_record_browse'); ?>">Site records</a>
</form>

<h2 class="h5 mt-4">Sites</h2>
<p>
  <?php echo number_format($siteCount); ?> authority records are protected: those with the entity type Site,
  and those with a site record. A new site is protected as soon as you save it with that type.
</p>
<?php if (count($uncoded)) { ?>
  <p>These have no code, so visitors see &quot;Site name withheld&quot;. To show a code, enter it under
    Identifiers for corporate bodies on the authority record.</p>
  <ul>
    <?php foreach ($sf_data->getRaw('uncoded') as $name) { ?>
      <li><?php echo esc_specialchars($name); ?></li>
    <?php } ?>
  </ul>
<?php } ?>
