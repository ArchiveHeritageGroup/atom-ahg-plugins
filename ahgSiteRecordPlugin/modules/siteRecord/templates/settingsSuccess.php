<?php decorate_with('layout_1col'); ?>

<?php slot('title'); ?>
  <h1>Site name settings</h1>
<?php end_slot(); ?>

<?php if ('1' === (string) $saved) { ?>
  <div class="alert alert-success" role="status">Settings saved.</div>
<?php } elseif ('0' === (string) $saved) { ?>
  <div class="alert alert-danger" role="alert">The settings could not be saved.</div>
<?php } ?>

<?php if ('' !== $sf_data->getRaw('missing')) { ?>
  <div class="alert alert-warning" role="alert">No account was found for: <?php echo esc_specialchars($sf_data->getRaw('missing')); ?>. The rest was saved.</div>
<?php } ?>

<form method="post" action="<?php echo url_for('@site_record_settings'); ?>">
  <?php // The CSRF token is added by ahgCorePlugin; see editSuccess.php. ?>

  <div class="form-check mb-3">
    <input class="form-check-input" type="checkbox" id="restricted" name="restricted" value="1"
           aria-describedby="restricted-help" <?php echo $restricted ? 'checked' : ''; ?>>
    <label class="form-check-label" for="restricted"><strong>Show site codes instead of site names</strong></label>
    <div class="form-text" id="restricted-help">
      When ticked, only editors, administrators and the approved people below see site names. Everyone else sees the site code on
      pages, in web addresses, searches and exports. Untick to show the names to everyone again.
    </div>
  </div>

  <div class="mb-3">
    <label class="form-label" for="names_public">Names that stay visible to everyone</label>
    <textarea class="form-control" id="names_public" name="names_public" rows="5"
              aria-describedby="names-help"><?php echo esc_specialchars($sf_data->getRaw('namesPublic')); ?></textarea>
    <div class="form-text" id="names-help">One name on each line, for example a town that also has a site record.</div>
  </div>

  <div class="form-check mb-3">
    <input class="form-check-input" type="checkbox" id="searchable" name="searchable" value="1"
           aria-describedby="searchable-help" <?php echo $searchable ? 'checked' : ''; ?>>
    <label class="form-check-label" for="searchable"><strong>Let people search by a site name they already know</strong></label>
    <div class="form-text" id="searchable-help">
      The results show the code, not the name. Anyone can then find out which code belongs to a name they type.
    </div>
  </div>

  <div class="form-check mb-3">
    <input class="form-check-input" type="checkbox" id="places_restricted" name="places_restricted" value="1"
           aria-describedby="places-help" <?php echo $placesRestricted ? 'checked' : ''; ?>>
    <label class="form-check-label" for="places_restricted"><strong>Show only the places listed here</strong></label>
    <div class="form-text" id="places-help">
      All other places, such as districts, towns and farms, are hidden, and so is every new place you add.
      Works only when site codes are shown instead of names.
    </div>
  </div>

  <div class="mb-3">
    <label class="form-label" for="places_public">Places that stay visible</label>
    <textarea class="form-control" id="places_public" name="places_public" rows="10"
              aria-describedby="places-list-help"><?php echo esc_specialchars($sf_data->getRaw('placesPublic')); ?></textarea>
    <div class="form-text" id="places-list-help">
      One place on each line. The first time, this lists the two top levels of your places, usually countries
      and provinces. Please check it. Empty the box and save to get that list back.
    </div>
  </div>

  <div class="form-check mb-3">
    <input class="form-check-input" type="checkbox" id="directions_hidden" name="directions_hidden" value="1"
           aria-describedby="directions-help" <?php echo $directionsHidden ? 'checked' : ''; ?>>
    <label class="form-check-label" for="directions_hidden"><strong>Hide the directions to a site</strong></label>
    <div class="form-text" id="directions-help">
      Tick this if your authority records keep directions or map references in the field "Internal
      structures/genealogy". Visitors then see "Withheld" there, on every authority record.
    </div>
  </div>

  <div class="mb-3">
    <label class="form-label" for="readers">People approved to see site names and locations</label>
    <textarea class="form-control" id="readers" name="readers" rows="4"
              aria-describedby="readers-help"><?php echo esc_specialchars($sf_data->getRaw('readers')); ?></textarea>
    <div class="form-text" id="readers-help">
      The email address of one account on each line. Approved people see all names and exact positions. They cannot
      edit anything because of this. Remove the line to end the access.
    </div>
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
