/*
 * Search results: why a result ranks where it does (#292).
 * Asks the server only when someone opens the panel for one result.
 */
(function () {
  'use strict';

  var dialog = document.getElementById('ahg-explain-dialog');
  if (!dialog || typeof dialog.showModal !== 'function') {
    return;
  }
  var body = document.getElementById('ahg-explain-body');
  var record = document.getElementById('ahg-explain-record');
  var closeBtn = document.getElementById('ahg-explain-close');
  var opener = null;

  closeBtn.addEventListener('click', function () { dialog.close(); });
  dialog.addEventListener('close', function () {
    if (opener) {
      opener.focus();
    }
  });

  function render(data) {
    body.textContent = '';
    if (!data || !data.sections) {
      body.textContent = (data && data.error) || dialog.dataset.failed;

      return;
    }
    data.sections.forEach(function (section) {
      var h = document.createElement('h3');
      h.className = 'h6 mt-2 mb-1';
      h.textContent = section.heading;
      var ul = document.createElement('ul');
      ul.className = 'small mb-2';
      section.items.forEach(function (text) {
        var li = document.createElement('li');
        li.textContent = text;
        ul.appendChild(li);
      });
      body.appendChild(h);
      body.appendChild(ul);
    });
  }

  document.addEventListener('click', function (e) {
    var btn = e.target.closest && e.target.closest('.ahg-explain-rank');
    if (!btn) {
      return;
    }
    e.preventDefault();
    opener = btn;
    record.textContent = btn.dataset.title || '';
    body.textContent = dialog.dataset.loading;
    dialog.showModal();
    closeBtn.focus();

    var params = new URLSearchParams({ id: btn.dataset.id, query: dialog.dataset.query, sort: dialog.dataset.sort });
    fetch(dialog.dataset.url + (dialog.dataset.url.indexOf('?') === -1 ? '?' : '&') + params.toString(), {
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }
    }).then(function (r) {
      return r.json().catch(function () { return null; });
    }).then(render).catch(function () {
      body.textContent = dialog.dataset.failed;
    });
  });
})();
