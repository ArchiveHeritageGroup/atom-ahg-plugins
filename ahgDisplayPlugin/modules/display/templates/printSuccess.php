<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <title>GLAM Browse - Print Preview</title>
  <style <?php $n = sfConfig::get('csp_nonce', ''); echo $n ? preg_replace('/^nonce=/', 'nonce="', $n).'"' : ''; ?>>
    body { font-family: Arial, sans-serif; font-size: 12px; line-height: 1.4; margin: 20px; }
    h1 { font-size: 18px; border-bottom: 2px solid #1d6a52; padding-bottom: 10px; color: #1d6a52; }
    .meta { color: #666; margin-bottom: 20px; }
    table { width: 100%; border-collapse: collapse; margin-top: 20px; }
    th, td { border: 1px solid #ddd; padding: 8px; text-align: left; vertical-align: top; }
    th { background-color: #1d6a52; color: white; font-weight: bold; }
    tr:nth-child(even) { background-color: #f9f9f9; }
    .type-archive { color: #198754; }
    .type-museum { color: #ffc107; }
    .type-gallery { color: #0dcaf0; }
    .type-library { color: #0d6efd; }
    .type-dam { color: #dc3545; }
    .scope { font-size: 11px; color: #666; max-width: 300px; }
    @media print {
      body { margin: 0; }
      h1 { page-break-after: avoid; }
      tr { page-break-inside: avoid; }
      .no-print { display: none; }
    }
    .print-btn { background: #1d6a52; color: white; border: none; padding: 10px 20px; cursor: pointer; margin-right: 10px; margin-bottom: 20px; }
    .print-btn:hover { background: #155a42; }
  </style>
</head>
<body>
  <div class="no-print">
    <?php // Handlers bound below rather than inline: an enforcing CSP blocks
          // , and a nonce cannot apply to an attribute. ?>
    <button class="print-btn" id="print-page">Print this page</button>
    <button class="print-btn" id="close-window">Close</button>
  </div>

  <script <?php $n = sfConfig::get('csp_nonce', ''); echo $n ? preg_replace('/^nonce=/', 'nonce="', $n).'"' : ''; ?>>
    document.getElementById('print-page').addEventListener('click', function () {
      window.print();
    });
    document.getElementById('close-window').addEventListener('click', function () {
      window.close();
    });
  </script>

  <?php
  // Raw values: the output escaper already escapes, so esc_entities() on escaped
  // values showed literal &amp; and &#039;. Escape once, here, with esc_entities().
  $parent = isset($parent) ? $sf_data->getRaw('parent') : null;
  $objects = $sf_data->getRaw('objects') ?: [];
  ?>
  <h1>
    <?php if ($parent): ?>
      <?php echo esc_entities($parent->title) ?> - Contents
    <?php else: ?>
      GLAM Browse Results
    <?php endif ?>
  </h1>
  
  <div class="meta">
    <strong>Total:</strong> <?php echo $total ?> records |
    <strong>Generated:</strong> <?php echo date('Y-m-d H:i:s') ?>
    <?php if ($typeFilter): ?> | <strong>Type:</strong> <?php echo ucfirst($typeFilter) ?><?php endif ?>
  </div>

  <table>
    <thead>
      <tr>
        <th data-ahg-style="width:120px">Identifier</th>
        <th>Title</th>
        <th data-ahg-style="width:100px">Level</th>
        <th data-ahg-style="width:80px">Type</th>
        <th data-ahg-style="width:250px">Scope and Content</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($objects as $obj): ?>
        <tr>
          <td><?php echo esc_entities($obj->identifier ?: '-') ?></td>
          <td><strong><?php echo esc_entities($obj->title ?: '[Untitled]') ?></strong></td>
          <td><?php echo esc_entities($obj->level_name ?: '-') ?></td>
          <td class="type-<?php echo esc_entities((string) $obj->object_type) ?>"><?php echo esc_entities(ucfirst($obj->object_type ?: '-')) ?></td>
          <td class="scope"><?php echo esc_entities(mb_substr($obj->scope_and_content ?? '', 0, 200)) ?><?php if (strlen($obj->scope_and_content ?? '') > 200): ?>...<?php endif ?></td>
        </tr>
      <?php endforeach ?>
    </tbody>
  </table>

  <div class="meta" data-ahg-style="margin-top: 20px;">
    <em>Printed from GLAM Display System</em>
  </div>
</body>
</html>
