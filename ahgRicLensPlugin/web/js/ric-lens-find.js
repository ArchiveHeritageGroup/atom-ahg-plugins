/* Contextual lenses: find a starting point by name and add its address to the
   list. Without script the list is typed by hand; this only helps. */
(function () {
  'use strict';
  var box = document.querySelector('.ric-lens-find');
  var seeds = document.getElementById('ric-lens-seeds');
  if (!box || !seeds || !window.fetch) {
    return;
  }
  box.hidden = false;
  var q = document.getElementById('ric-lens-find-q');
  var go = document.getElementById('ric-lens-find-go');
  var status = document.getElementById('ric-lens-find-status');
  var list = document.getElementById('ric-lens-find-results');

  function add(iri) {
    var lines = seeds.value.split(/\r?\n/).map(function (l) { return l.trim(); }).filter(Boolean);
    if (lines.indexOf(iri) === -1) {
      lines.push(iri);
    }
    seeds.value = lines.join('\n');
    status.textContent = 'Added to the starting points.';
  }

  function find() {
    var term = q.value.trim();
    if (term.length < 2) {
      status.textContent = 'Type at least two letters.';
      return;
    }
    status.textContent = 'Finding...';
    fetch(box.getAttribute('data-find-url') + '?q=' + encodeURIComponent(term), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        list.textContent = '';
        var results = (data && data.results) || [];
        status.textContent = results.length ? results.length + ' found. Choose Add to use one.' : 'Nothing you may read has that name.';
        results.forEach(function (item) {
          var li = document.createElement('li');
          li.className = 'mb-1';
          var button = document.createElement('button');
          button.type = 'button';
          button.className = 'btn btn-sm btn-outline-primary me-2';
          button.textContent = 'Add';
          button.setAttribute('aria-label', 'Add ' + item.label + ' (' + item.type + ')');
          button.addEventListener('click', function () { add(item.iri); });
          li.appendChild(button);
          li.appendChild(document.createTextNode(item.label + ' (' + item.type + ')'));
          list.appendChild(li);
        });
      })
      .catch(function () { status.textContent = 'Finding failed. Type the address instead.'; });
  }

  go.addEventListener('click', find);
  q.addEventListener('keydown', function (e) {
    if (e.key === 'Enter') {
      e.preventDefault();
      find();
    }
  });
}());
