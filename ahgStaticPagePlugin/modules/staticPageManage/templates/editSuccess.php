<?php decorate_with('layout_1col.php'); ?>

<?php slot('title'); ?>
  <div class="multiline-header d-flex flex-column mb-3">
    <h1 class="mb-0" aria-describedby="heading-label">
      <?php echo $isNew ? __('Add static page') : __('Edit static page'); ?>
    </h1>
    <?php if (!$isNew) { ?>
      <span class="small" id="heading-label">
        <?php echo esc_specialchars($pageRecord['title']); ?>
      </span>
    <?php } ?>
  </div>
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

  <?php
    $rawRecord = $sf_data->getRaw('pageRecord');
    $rawIsProtected = $sf_data->getRaw('isProtected');
  ?>

  <form method="post" action="<?php echo $isNew ? url_for('@staticpage_add') : url_for('@staticpage_edit?id=' . $rawRecord['id']); ?>" id="editForm">

    <?php echo $form->renderHiddenFields(); ?>

    <div class="accordion mb-3">
      <div class="accordion-item">
        <h2 class="accordion-header" id="pageInfo-heading">
          <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#pageInfo-collapse" aria-expanded="true" aria-controls="pageInfo-collapse">
            <?php echo __('Page content'); ?>
          </button>
        </h2>
        <div id="pageInfo-collapse" class="accordion-collapse collapse show" aria-labelledby="pageInfo-heading">
          <div class="accordion-body">

            <div class="mb-3">
              <label for="title" class="form-label">
                <?php echo __('Title'); ?>
                <span class="form-required" title="<?php echo __('This is a mandatory field.'); ?>">*</span>
              </label>
              <input type="text" class="form-control" id="title" name="title"
                     value="<?php echo esc_specialchars($rawRecord['title'] ?? ''); ?>" required>
            </div>

            <div class="mb-3">
              <label for="slug" class="form-label"><?php echo __('Slug'); ?></label>
              <?php if ($rawIsProtected) { ?>
                <input type="text" class="form-control" id="slug" name="slug"
                       value="<?php echo esc_specialchars($rawRecord['slug'] ?? ''); ?>" readonly>
                <div class="form-text"><?php echo __('This slug is protected and cannot be changed.'); ?></div>
              <?php } else { ?>
                <input type="text" class="form-control" id="slug" name="slug"
                       value="<?php echo esc_specialchars($rawRecord['slug'] ?? ''); ?>">
                <div class="form-text"><?php echo __('URL-friendly identifier. Leave blank to auto-generate from title.'); ?></div>
              <?php } ?>
            </div>

            <div class="mb-3">
              <label for="content" class="form-label"><?php echo __('Content'); ?></label>
              <?php // Content Security Policy note, as upstream AtoM 2.11 adds it (artefactual/atom#2330, catalog #317).
                    // Shown only when this request carries a CSP nonce, i.e. the site enforces the policy. ?>
              <?php $cspOn = '' !== (string) sfConfig::get('csp_nonce', ''); ?>
              <textarea class="form-control" id="content" name="content" rows="20" aria-describedby="content-help"><?php echo esc_specialchars($rawRecord['content'] ?? ''); ?></textarea>
              <div class="form-text" id="content-help">
                <?php echo __('HTML content is allowed.'); ?>
                <?php if ($cspOn) { ?>
                  <?php echo esc_specialchars(__('This site has a Content Security Policy, so <script> and <style> elements and style="..." attributes in the content are saved but do not take effect.')); ?>
                  <?php echo esc_specialchars(__('Style the page with Bootstrap 5 classes instead (for example class="lead" or class="text-center"), or with classes added to the site theme.')); ?>
                  <a href="https://accesstomemory.org/en/docs/2.10/user-manual/administer/static-pages/#styling-static-pages" target="_blank" rel="noopener"><?php echo __('Styling static pages'); ?></a>
                <?php } ?>
              </div>
            </div>

          </div>
        </div>
      </div>
    </div>

    <ul class="actions mb-3 nav gap-2">
      <li><?php echo link_to(__('Cancel'), '@staticpage_list', ['class' => 'btn atom-btn-outline-light', 'role' => 'button']); ?></li>
      <li><input class="btn atom-btn-outline-success" type="submit" value="<?php echo $isNew ? __('Create') : __('Save'); ?>"></li>
    </ul>

  </form>

  <?php
    // Page images (catalog #317, port of artefactual/atom#2433). Separate forms,
    // because forms cannot nest inside the page form. With JavaScript the upload
    // and delete happen in place and "Insert" puts an <img> at the cursor in the
    // Content box; without it they post and come back to this page.
    $rawImages = $sf_data->getRaw('images');
    $rawCsrf = $sf_data->getRaw('imageCsrf');
    $pageIdValue = (int) ($rawRecord['id'] ?? 0);
    $csrfFields = '';
    foreach ($rawCsrf as $csrfName => $csrfValue) {
        $csrfFields .= '<input type="hidden" name="'.esc_specialchars($csrfName).'" value="'.esc_specialchars($csrfValue).'">';
    }
    $nonce = sfConfig::get('csp_nonce', '');
    $nonceAttr = $nonce ? preg_replace('/^nonce=/', 'nonce="', $nonce).'"' : '';
  ?>

  <div class="accordion mb-3" id="sp-images">
    <div class="accordion-item">
      <h2 class="accordion-header" id="spImages-heading">
        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#spImages-collapse" aria-expanded="false" aria-controls="spImages-collapse">
          <?php echo __('Page images'); ?>
        </button>
      </h2>
      <div id="spImages-collapse" class="accordion-collapse collapse" aria-labelledby="spImages-heading">
        <div class="accordion-body">

          <p class="form-text mt-0">
            <?php echo __('PNG, JPEG, GIF or WebP, up to %1% MB. SVG is not accepted. Images are stored under a new random name and can be used on any static page.', ['%1%' => (int) ($sf_data->getRaw('maxImageBytes') / 1048576)]); ?>
          </p>

          <form method="post" enctype="multipart/form-data" action="<?php echo url_for('@staticpage_image_upload'); ?>" id="sp-image-upload" class="d-flex flex-wrap gap-2 align-items-end mb-3">
            <?php echo $csrfFields; ?>
            <input type="hidden" name="page_id" value="<?php echo $pageIdValue; ?>">
            <div>
              <label for="sp-image-file" class="form-label"><?php echo __('Upload an image'); ?></label>
              <input type="file" class="form-control" id="sp-image-file" name="image" accept="image/png,image/jpeg,image/gif,image/webp" required>
            </div>
            <button type="submit" class="btn atom-btn-outline-light"><?php echo __('Upload'); ?></button>
          </form>

          <div id="sp-image-status" class="small mb-2" role="status" aria-live="polite"></div>

          <ul class="list-group" id="sp-image-list">
            <?php foreach ($rawImages as $image) { ?>
              <?php $imageUrl = \AhgStaticPage\Services\StaticPageImageService::url($image['name']); ?>
              <li class="list-group-item d-flex flex-wrap gap-2 align-items-center" data-url="<?php echo esc_specialchars($imageUrl); ?>">
                <img src="<?php echo esc_specialchars($imageUrl); ?>" alt="" width="64" height="64" class="object-fit-contain" loading="lazy">
                <code class="flex-grow-1 text-break"><?php echo esc_specialchars($imageUrl); ?></code>
                <button type="button" class="btn btn-sm atom-btn-outline-light sp-image-insert"><?php echo __('Insert'); ?></button>
                <form method="post" action="<?php echo url_for('@staticpage_image_delete'); ?>" class="sp-image-delete m-0">
                  <?php echo $csrfFields; ?>
                  <input type="hidden" name="page_id" value="<?php echo $pageIdValue; ?>">
                  <input type="hidden" name="name" value="<?php echo esc_specialchars($image['name']); ?>">
                  <button type="submit" class="btn btn-sm atom-btn-outline-danger"><?php echo __('Delete'); ?></button>
                </form>
              </li>
            <?php } ?>
          </ul>
          <?php if (empty($rawImages)) { ?>
            <p class="form-text" id="sp-image-empty"><?php echo __('No images uploaded yet.'); ?></p>
          <?php } ?>

        </div>
      </div>
    </div>
  </div>

  <script <?php echo $nonceAttr; ?>>
  (function () {
    var box = document.getElementById('content');
    var list = document.getElementById('sp-image-list');
    var status = document.getElementById('sp-image-status');
    var uploadForm = document.getElementById('sp-image-upload');
    var deleteUrl = <?php echo json_encode(url_for('@staticpage_image_delete'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    var csrf = <?php echo json_encode($rawCsrf, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_FORCE_OBJECT); ?>;
    var pageId = <?php echo $pageIdValue; ?>;
    var txt = {
      altPrompt: <?php echo json_encode(__('Describe the image for people who cannot see it (leave empty if it is decorative):'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
      confirmDelete: <?php echo json_encode(__('Delete this image? Pages that show it will show a broken image.'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
      uploaded: <?php echo json_encode(__('Image uploaded.'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
      deleted: <?php echo json_encode(__('Image deleted.'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
      failed: <?php echo json_encode(__('The request failed.'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
      insert: <?php echo json_encode(__('Insert'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
      del: <?php echo json_encode(__('Delete'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
    };
    if (!box || !list || !uploadForm || !window.fetch) { return; }

    function say(message, isError) {
      status.textContent = message;
      status.className = 'small mb-2 ' + (isError ? 'text-danger' : 'text-success');
    }

    function attr(value) {
      return String(value).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    function insertImage(url) {
      var alt = window.prompt(txt.altPrompt, '');
      if (null === alt) { return; }
      var tag = '<img src="' + attr(url) + '" alt="' + attr(alt) + '" class="img-fluid">';
      var start = box.selectionStart || 0;
      var end = box.selectionEnd || start;
      box.value = box.value.slice(0, start) + tag + box.value.slice(end);
      box.focus();
      box.selectionStart = box.selectionEnd = start + tag.length;
    }

    function send(form) {
      return fetch(form.action, {
        method: 'POST',
        body: new FormData(form),
        credentials: 'same-origin',
        headers: { 'Accept': 'application/json' }
      }).then(function (r) {
        return r.json().catch(function () { return { ok: false, error: txt.failed }; });
      });
    }

    function deleteForm(name) {
      var form = document.createElement('form');
      form.method = 'post';
      form.action = deleteUrl;
      form.className = 'sp-image-delete m-0';
      var fields = Object.assign({}, csrf, { page_id: pageId, name: name });
      Object.keys(fields).forEach(function (k) {
        var input = document.createElement('input');
        input.type = 'hidden';
        input.name = k;
        input.value = fields[k];
        form.appendChild(input);
      });
      var button = document.createElement('button');
      button.type = 'submit';
      button.className = 'btn btn-sm atom-btn-outline-danger';
      button.textContent = txt.del;
      form.appendChild(button);
      return form;
    }

    function addRow(url, name) {
      var li = document.createElement('li');
      li.className = 'list-group-item d-flex flex-wrap gap-2 align-items-center';
      li.dataset.url = url;
      var img = document.createElement('img');
      img.src = url; img.alt = ''; img.width = 64; img.height = 64;
      img.className = 'object-fit-contain';
      var code = document.createElement('code');
      code.className = 'flex-grow-1 text-break';
      code.textContent = url;
      var ins = document.createElement('button');
      ins.type = 'button';
      ins.className = 'btn btn-sm atom-btn-outline-light sp-image-insert';
      ins.textContent = txt.insert;
      li.appendChild(img); li.appendChild(code); li.appendChild(ins); li.appendChild(deleteForm(name));
      list.insertBefore(li, list.firstChild);
      var empty = document.getElementById('sp-image-empty');
      if (empty) { empty.remove(); }
    }

    uploadForm.addEventListener('submit', function (e) {
      e.preventDefault();
      send(uploadForm).then(function (data) {
        if (!data.ok) { say(data.error || txt.failed, true); return; }
        addRow(data.url, data.name);
        uploadForm.reset();
        say(txt.uploaded, false);
      }).catch(function () { say(txt.failed, true); });
    });

    list.addEventListener('click', function (e) {
      var button = e.target.closest('.sp-image-insert');
      if (button) { insertImage(button.closest('li').dataset.url); }
    });

    list.addEventListener('submit', function (e) {
      var form = e.target.closest('.sp-image-delete');
      if (!form) { return; }
      e.preventDefault();
      if (!window.confirm(txt.confirmDelete)) { return; }
      send(form).then(function (data) {
        if (!data.ok) { say(data.error || txt.failed, true); return; }
        form.closest('li').remove();
        say(txt.deleted, false);
      }).catch(function () { say(txt.failed, true); });
    });
  })();
  </script>

<?php end_slot(); ?>
