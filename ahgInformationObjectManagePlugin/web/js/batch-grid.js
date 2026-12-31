/*
 * Grid editing of descriptions (#289). A plain ARIA grid: one cell is in the
 * tab order (roving tabindex); the arrow keys, Home and End move between
 * cells; Enter or F2 edits; Enter keeps the edit, Escape cancels it; Tab
 * leaves the grid. Only edited cells carry a name, so only they are posted.
 */
(function () {
  'use strict';

  var grid = document.getElementById('bg-grid');
  if (!grid) {
    return;
  }
  var form = document.getElementById('bg-form');
  var status = document.getElementById('bg-status');
  var count = document.getElementById('bg-count');
  var msg = grid.dataset;
  var rows = Array.prototype.slice.call(grid.tBodies[0].rows);
  var matrix = rows.map(function (row) {
    return Array.prototype.slice.call(row.querySelectorAll('[role="rowheader"], [role="gridcell"]'));
  });
  var editing = null; // {cell, input, before}
  var submitting = false;
  var dateRe = /^\d{4}(-?\d{2}(-?\d{2})?)?$/;

  function announce(text) {
    status.textContent = '';
    window.setTimeout(function () { status.textContent = text; }, 50);
  }

  function position(cell) {
    for (var r = 0; r < matrix.length; r++) {
      var c = matrix[r].indexOf(cell);
      if (c !== -1) {
        return [r, c];
      }
    }
    return [0, 0];
  }

  function rove(cell) {
    grid.querySelectorAll('[role="rowheader"][tabindex="0"], [role="gridcell"][tabindex="0"]').forEach(function (el) {
      el.setAttribute('tabindex', '-1');
    });
    cell.setAttribute('tabindex', '0');
  }

  function focusCell(cell) {
    rove(cell);
    cell.focus();
  }

  function inputOf(cell) {
    return cell.querySelector('.bg-input');
  }

  function shownText(input) {
    if (input.tagName === 'SELECT') {
      var opt = input.options[input.selectedIndex];
      return opt ? opt.text : '';
    }
    return input.value;
  }

  function validate(input) {
    var v = input.value.trim();
    if (input.dataset.kind === 'required' && v === '') {
      return msg.msgRequired;
    }
    if (input.dataset.kind === 'date' && v !== '' && !dateRe.test(v)) {
      return msg.msgDate;
    }
    return '';
  }

  function setError(cell, text) {
    var box = cell.querySelector('.bg-error');
    box.textContent = text;
    if (text) {
      cell.setAttribute('aria-invalid', 'true');
      cell.setAttribute('aria-describedby', box.id);
    } else {
      cell.removeAttribute('aria-invalid');
      cell.removeAttribute('aria-describedby');
    }
  }

  function updateCount() {
    count.textContent = String(form.querySelectorAll('[name^="cells["]').length);
  }

  function startEdit(cell) {
    var input = inputOf(cell);
    if (!input) {
      if (cell.getAttribute('aria-readonly') === 'true') {
        announce(msg.msgReadonly);
      }
      return;
    }
    editing = {cell: cell, input: input, before: input.value};
    cell.querySelector('.bg-value').hidden = true;
    input.hidden = false;
    input.focus();
    if (input.select && input.tagName !== 'SELECT') {
      input.select();
    }
    announce(msg.msgEditing);
  }

  // Keep the edit. Returns false (and stays in edit) when the value is not valid.
  function commit(stay) {
    if (!editing) {
      return true;
    }
    var cell = editing.cell;
    var input = editing.input;
    var error = validate(input);
    setError(cell, error);
    if (error) {
      announce(error);
      input.focus();
      return false;
    }
    if (input.tagName !== 'SELECT') {
      input.value = input.value.trim();
    }
    var changed = input.value !== input.dataset.original;
    if (changed) {
      input.setAttribute('name', input.dataset.name);
    } else {
      input.removeAttribute('name');
    }
    cell.classList.toggle('bg-changed', changed);
    var mark = cell.querySelector('.bg-mark');
    if (changed && !mark) {
      mark = document.createElement('span');
      mark.className = 'visually-hidden bg-mark';
      mark.textContent = ' (' + msg.msgEdited + ')';
      cell.querySelector('.bg-value').after(mark);
    } else if (!changed && mark) {
      mark.remove();
    }
    finish(shownText(input), stay);
    updateCount();
    return true;
  }

  function cancel() {
    if (!editing) {
      return;
    }
    editing.input.value = editing.before;
    setError(editing.cell, '');
    finish(null);
  }

  function finish(text, stay) {
    var cell = editing.cell;
    var value = cell.querySelector('.bg-value');
    if (text !== null) {
      value.textContent = text;
    }
    editing.input.hidden = true;
    value.hidden = false;
    editing = null;
    if (stay) {
      rove(cell);
    } else {
      focusCell(cell);
    }
  }

  grid.addEventListener('keydown', function (e) {
    if (editing) {
      if (e.key === 'Escape') {
        e.preventDefault();
        cancel();
      } else if (e.key === 'Enter') {
        e.preventDefault(); // never submit the form from a cell
        commit();
      } else if (e.key === 'Tab') {
        // Keep the edit, then let Tab move on from the cell and out of the grid.
        if (!commit()) {
          e.preventDefault();
        }
      }
      return;
    }
    var cell = e.target.closest('[role="rowheader"], [role="gridcell"]');
    if (!cell) {
      return;
    }
    var pos = position(cell);
    var r = pos[0];
    var c = pos[1];
    var row = matrix[r];
    var next = null;
    switch (e.key) {
      case 'ArrowRight': next = row[c + 1]; break;
      case 'ArrowLeft': next = row[c - 1]; break;
      case 'ArrowDown': next = matrix[r + 1] && matrix[r + 1][c]; break;
      case 'ArrowUp': next = matrix[r - 1] && matrix[r - 1][c]; break;
      case 'Home': next = e.ctrlKey ? matrix[0][0] : row[0]; break;
      case 'End': next = e.ctrlKey ? matrix[matrix.length - 1][row.length - 1] : row[row.length - 1]; break;
      case 'Enter':
      case 'F2':
        e.preventDefault();
        if (cell.getAttribute('role') === 'rowheader') {
          if (e.key === 'Enter') {
            cell.querySelector('a').click();
          }
        } else {
          startEdit(cell);
        }
        return;
      default:
        return;
    }
    e.preventDefault();
    if (next) {
      focusCell(next);
    }
  });

  grid.addEventListener('click', function (e) {
    var cell = e.target.closest('[role="rowheader"], [role="gridcell"]');
    if (cell && !editing && !e.target.closest('a')) {
      focusCell(cell);
    }
  });

  grid.addEventListener('dblclick', function (e) {
    var cell = e.target.closest('[role="gridcell"]');
    if (cell && !editing) {
      startEdit(cell);
    }
  });

  // Clicking away keeps a valid edit (an invalid one stays open with its message).
  grid.addEventListener('focusout', function (e) {
    if (editing && e.target === editing.input && !editing.cell.contains(e.relatedTarget)) {
      var valid = validate(editing.input) === '';
      if (valid) {
        commit(true);
      }
    }
  });

  form.addEventListener('submit', function (e) {
    if (editing && !commit(true)) {
      e.preventDefault();
      return;
    }
    submitting = true;
  });

  window.addEventListener('beforeunload', function (e) {
    if (!submitting && form.querySelector('[name^="cells["]')) {
      e.preventDefault();
      e.returnValue = msg.msgUnsaved;
    }
  });

  if (matrix.length && matrix[0].length) {
    var first = grid.querySelector('[aria-invalid="true"]') || matrix[0][Math.min(1, matrix[0].length - 1)];
    first.setAttribute('tabindex', '0');
  }
})();
