/*
 * Archival tree: drag a unit onto a new parent (#290).
 *
 * Base AtoM's tree only reorders siblings. This adds a move to a new parent,
 * always behind a confirmation dialog, through POST <unit>/treeViewMoveParent,
 * which runs the same move job as the Move form. The Move form stays the way
 * to do this without dragging (WCAG 2.2 SC 2.5.7).
 *
 * Sidebar tree: each unit gets a grip; drag the grip onto another unit.
 * Full-width tree: drop a unit onto another unit (jstree "inside" position).
 */
(function () {
  'use strict';

  var dialog = document.getElementById('ahg-tv-move-dialog');
  if (!dialog || typeof dialog.showModal !== 'function') {
    return;
  }

  var textEl = document.getElementById('ahg-tv-move-text');
  var statusEl = document.getElementById('ahg-tv-move-status');
  var confirmBtn = document.getElementById('ahg-tv-move-confirm');
  var cancelBtn = document.getElementById('ahg-tv-move-cancel');
  var pending = null;
  var moved = false;

  function ask(moveUrl, parentPath, nodeTitle, parentTitle) {
    pending = { url: moveUrl, parent: parentPath };
    moved = false;
    textEl.textContent = dialog.dataset.question.replace('%1%', nodeTitle).replace('%2%', parentTitle);
    statusEl.textContent = '';
    confirmBtn.hidden = false;
    confirmBtn.disabled = false;
    dialog.showModal();
    cancelBtn.focus();
  }

  cancelBtn.addEventListener('click', function () { dialog.close(); });
  dialog.addEventListener('close', function () {
    pending = null;
    if (moved) {
      window.location.reload();
    }
  });

  confirmBtn.addEventListener('click', function () {
    if (!pending) {
      return;
    }
    confirmBtn.disabled = true;
    statusEl.textContent = dialog.dataset.working;
    var body = new URLSearchParams();
    body.append('parent', pending.parent);
    fetch(pending.url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'X-CSRF-TOKEN': dialog.dataset.csrf, 'X-Requested-With': 'XMLHttpRequest' },
      body: body
    }).then(function (r) {
      return r.json().catch(function () { return {}; });
    }).then(function (data) {
      statusEl.textContent = '';
      if (data.success) {
        moved = true;
        confirmBtn.hidden = true;
        statusEl.appendChild(document.createTextNode(data.success + ' '));
        var a = document.createElement('a');
        a.href = data.jobsUrl;
        a.textContent = dialog.dataset.jobsLabel;
        statusEl.appendChild(a);
      } else {
        statusEl.textContent = data.error || dialog.dataset.failed;
      }
    }).catch(function () {
      statusEl.textContent = dialog.dataset.failed;
    }).then(function () {
      confirmBtn.disabled = false;
      cancelBtn.focus();
    });
  });

  function nodeTitle(li) {
    var a = li.querySelector('a');
    return (a ? a.textContent : li.textContent).replace(/\s+/g, ' ').trim();
  }

  // ---- Sidebar tree -------------------------------------------------------
  var sidebar = document.querySelector('#treeview[data-move-parent="true"]');
  if (sidebar) {
    var dragged = null;
    var unitSelector = 'li[data-xhr-location]:not(.more)';

    var addGrips = function () {
      sidebar.querySelectorAll(unitSelector).forEach(function (li) {
        if (li.querySelector(':scope > .ahg-tv-grip')) {
          return;
        }
        var grip = document.createElement('span');
        grip.className = 'ahg-tv-grip text-muted me-1';
        grip.setAttribute('draggable', 'true');
        grip.setAttribute('aria-hidden', 'true');
        grip.title = dialog.dataset.gripLabel;
        grip.style.cursor = 'grab';
        grip.innerHTML = '<i class="fas fa-grip-vertical"></i>';
        li.insertBefore(grip, li.firstChild);
      });
    };
    addGrips();
    new MutationObserver(addGrips).observe(sidebar, { childList: true, subtree: true });

    // The sidebar may also be a sibling-reorder list (jQuery UI sortable): keep it off the grip.
    window.addEventListener('load', function () {
      var $ = window.jQuery;
      var $list = $ && $(sidebar).find('.list-group');
      if ($list && $list.length && $list.sortable && $list.sortable('instance')) {
        $list.sortable('option', 'cancel', ($list.sortable('option', 'cancel') || '') + ',.ahg-tv-grip');
      }
    });

    sidebar.addEventListener('click', function (e) {
      if (e.target.closest('.ahg-tv-grip')) {
        e.preventDefault();
        e.stopPropagation();
      }
    }, true);

    sidebar.addEventListener('dragstart', function (e) {
      var grip = e.target.closest && e.target.closest('.ahg-tv-grip');
      if (!grip) {
        return;
      }
      dragged = grip.parentNode;
      e.dataTransfer.effectAllowed = 'move';
      e.dataTransfer.setData('text/plain', nodeTitle(dragged));
    });

    var targetOf = function (e) {
      var li = e.target.closest && e.target.closest(unitSelector);

      return dragged && li && li !== dragged ? li : null;
    };
    var clearMarks = function () {
      sidebar.querySelectorAll('.ahg-tv-drop').forEach(function (el) { el.classList.remove('ahg-tv-drop', 'bg-success-subtle'); });
    };

    sidebar.addEventListener('dragover', function (e) {
      var li = targetOf(e);
      if (li) {
        e.preventDefault();
        e.dataTransfer.dropEffect = 'move';
        clearMarks();
        li.classList.add('ahg-tv-drop', 'bg-success-subtle');
      }
    });
    sidebar.addEventListener('dragleave', function (e) {
      if (!sidebar.contains(e.relatedTarget)) {
        clearMarks();
      }
    });
    sidebar.addEventListener('drop', function (e) {
      var li = targetOf(e);
      clearMarks();
      if (!li) {
        return;
      }
      e.preventDefault();
      var from = dragged.getAttribute('data-xhr-location');
      ask(from.replace(/treeView$/, 'treeViewMoveParent'), li.getAttribute('data-xhr-location'), nodeTitle(dragged), nodeTitle(li));
    });
    sidebar.addEventListener('dragend', function () { dragged = null; clearMarks(); });
  }

  // ---- Full-width tree (jstree) -------------------------------------------
  // The theme's tree allows only same-parent drops. Wrap its check so a drop
  // "inside" another unit is offered, then stopped before jstree moves the node
  // and handed to the confirmation dialog instead.
  document.addEventListener('DOMContentLoaded', function () {
  if (document.querySelector('#fullwidth-treeview-configuration[data-move-parent="true"]') && window.jQuery) {
    var $ = window.jQuery;
    var wrap = function (el) {
      var inst = $.jstree && $.jstree.reference(el);
      if (!inst || inst.ahgMoveWrapped) {
        return;
      }
      inst.ahgMoveWrapped = true;
      var original = inst.settings.core.check_callback;
      inst.settings.core.check_callback = function (op, node, parent, pos, more) {
        if (op === 'move_node' && parent && node.parent !== parent.id && parent.id !== '#') {
          var intoOwn = (parent.parents || []).indexOf(node.id) !== -1 || parent.id === node.id;
          if (more && more.dnd) {
            return more.pos === 'i' && !intoOwn;
          }
          if (more && more.core && !intoOwn && node.a_attr && parent.a_attr) {
            var n = node, p = parent;
            setTimeout(function () {
              ask(n.a_attr.href + '/treeViewMoveParent', p.a_attr.href, $('<div>').html(n.text).text(), $('<div>').html(p.text).text());
            }, 0);

            return false;
          }
        }

        return typeof original === 'function' ? original.apply(this, arguments) : original;
      };
    };
    $(document).on('ready.jstree', function (e) {
      if (e.target.id === 'fullwidth-treeview') {
        wrap(e.target);
      }
    });
    $(function () {
      var el = document.getElementById('fullwidth-treeview');
      if (el) {
        wrap(el);
      }
    });
  }
  });
})();
