// The back office's own JavaScript, without a framework. Every block waits for
// "DOMContentLoaded", the moment when the browser has read the whole page; before
// that, the elements it looks for might not exist yet.
//
// HTML and JavaScript are connected through data-... attributes: a view writes
// data-sort-url="...", and the script finds the element with
// querySelectorAll('[data-sort-url]') and reads the value as dataset.sortUrl.
// Each block only does something if its attribute is on the page, so this one
// file serves them all.

// <form data-confirm="Really delete?">: asks before the form is sent. On a button: only for that one.
// preventDefault() stops what the browser would do next, here sending it.
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('[data-confirm]').forEach(function (el) {
    el.addEventListener(el.tagName === 'FORM' ? 'submit' : 'click', function (e) {
      if (!confirm(el.getAttribute('data-confirm'))) {
        e.preventDefault();
      }
    });
  });
});

// Lists that can be sorted, by dragging (needs assets/vendor/sortablejs/) or
// with two buttons per entry. The new order is saved right away; if that
// fails, the page is loaded again so that it doesn't show an order nobody saved.
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('[data-sort-url]').forEach(function (list) {
    /**
     * Sends the new order in the background (fetch), without loading the page again
     *
     * @returns {void}
     */
    function save() {
      limits();
      var body = new URLSearchParams(JSON.parse(list.dataset.sortFields));
      Array.from(list.children).forEach(function (item) { body.append('ids[]', item.dataset.id); });
      fetch(list.dataset.sortUrl, { method: 'POST', body: body, credentials: 'same-origin' })
        .then(function (response) { if (!response.ok) throw response; })
        .catch(function () { location.reload(); });
    }
    /**
     * Not one of a list inside the item
     *
     * @param {HTMLElement} item Entry of the list
     * @param {string} direction "up" or "down"
     * @returns {HTMLButtonElement}
     */
    function button(item, direction) {
      return item.querySelector('.drag-handle + .move-buttons .move-' + direction);
    }
    /**
     * Nothing above the first and below the last one
     *
     * @returns {void}
     */
    function limits() {
      Array.from(list.children).forEach(function (item, i, all) {
        button(item, 'up').disabled = i === 0;
        button(item, 'down').disabled = i === all.length - 1;
      });
    }
    Array.from(list.children).forEach(function (item) {
      item.querySelector('.drag-handle').after(shopRex.moveButtons(item.dataset.name, function (direction, clicked) {
        if (direction < 0) item.previousElementSibling.before(item); else item.nextElementSibling.after(item);
        save();
        (clicked.disabled ? button(item, direction < 0 ? 'down' : 'up') : clicked).focus();
        shopRex.announce(shopRex.texts.moved.replace('{n}', Array.from(list.children).indexOf(item) + 1).replace('{all}', list.children.length));
      }));
    });
    limits();
    Sortable.create(list, { handle: '.drag-handle', draggable: 'li', animation: 150, onUpdate: save });
  });
});

/**
 * Puts the cursor into the last row of a list, after adding one with this button.
 *
 * @param {HTMLButtonElement} button The button below the list
 * @returns {void}
 */
function focusLastRow(button) {
  var rows = button.previousElementSibling.querySelectorAll('.form-grid');
  rows[rows.length - 1].querySelector('select, input:not([type="hidden"])').focus();
}

/**
 * Removes the row that the clicked button is in. closest() goes up from an
 * element until something fits. The focus goes on to the row next to it, or else
 * the keyboard would start at the top of the page again.
 *
 * @param {HTMLButtonElement} button The button in the row
 * @returns {void}
 */
function removeRow(button) {
  var row = button.closest('.form-grid');
  var next = row.nextElementSibling || row.previousElementSibling;
  var target = (next && next.querySelector('select, input:not([type="hidden"])')) || row.parentElement.parentElement.querySelector('button[onclick^="add"]');
  row.remove();
  if (target) target.focus();
}

// Files chosen for upload: say so before sending more than the server takes,
// because it would throw away the whole form.
document.addEventListener('DOMContentLoaded', function () {
  var limited = 'input[type="file"][data-max-file]';
  /**
   * setCustomValidity() marks a field as wrong, and the browser then refuses to
   * send the form; an empty text means that all is well. A bit less than the
   * limit is allowed (98 %), because the other fields need some room too.
   *
   * @param {HTMLInputElement} field The file field that was changed
   * @returns {void}
   */
  function check(field) {
    var fields = Array.from(field.form.querySelectorAll(limited)).filter(function (one) { return !one.disabled; });
    var files = fields.flatMap(function (one) { return Array.from(one.files); });
    var all = files.reduce(function (sum, file) { return sum + file.size; }, 0);
    fields.forEach(function (one) {
      var own = Array.from(one.files);
      var tooLarge = own.length && (files.length > one.dataset.maxCount || all > one.dataset.maxAll * 0.98 || own.some(function (file) { return file.size > one.dataset.maxFile; }));
      one.setCustomValidity(tooLarge ? one.dataset.tooLarge : '');
    });
    field.reportValidity();
  }
  document.querySelectorAll(limited).forEach(function (field) {
    field.addEventListener('change', function () { check(field); });
  });

  // "Digital product" in the product form shows the choice of its files
  var digital = document.getElementById('is_digital');
  if (!digital) return;
  var box = document.getElementById('digitalFiles');
  /**
   * Disabled fields are not sent
   *
   * @returns {void}
   */
  function toggle() {
    box.hidden = !digital.checked;
    box.querySelectorAll('input, select, textarea').forEach(function (field) { field.disabled = !digital.checked; });
    check(document.getElementById('files'));
  }
  digital.addEventListener('change', toggle);
  toggle();
});

// Rich text: <textarea data-editor="de"> (needs assets/vendor/suneditor/).
// The textarea stays the form field. It is only written to after a change, so
// saving a text nobody edited leaves its HTML exactly as it was.
document.addEventListener('DOMContentLoaded', function () {
  // Only what the toolbar offers. The editor's other plugins include e.g.
  // videos, which would load content from other servers.
  var plugins = {};
  ['blockStyle', 'fontColor', 'align', 'list', 'hr', 'link', 'image', 'table'].forEach(function (name) {
    if (window.SUNEDITOR) plugins[name] = SUNEDITOR.plugins[name];
  });
  document.querySelectorAll('textarea[data-editor]').forEach(function (field) {
    var holder = document.createElement('div');
    field.before(holder);
    field.style.display = 'none';
    var before = null;
    var editor = SUNEDITOR.create(holder, {
      value: field.value,
      lang: window.SUNEDITOR_LANG && window.SUNEDITOR_LANG[field.dataset.editor],
      plugins: plugins,
      width: '100%',
      minHeight: '280px',
      height: 'auto',
      tabDisable: true, // the Tab key has to lead out of the editor again
      // Keep HTML as it is, e.g. legal texts from a generator. Whoever gets
      // here may use any HTML anyway.
      strictMode: { tagFilter: false, formatFilter: false, classFilter: false, textStyleTagFilter: false, attrFilter: false, styleFilter: false },
      buttonList: [['undo', 'redo'], ['blockStyle'], ['bold', 'italic', 'underline', 'strike', 'removeFormat'], ['fontColor', 'align', 'list', 'hr'], ['link', 'image', 'table'], ['codeView', 'fullScreen']],
      image: { createFileInput: false, createUrlInput: true },
      events: { onload: function (loaded) {
        before = loaded.$.html.get();
        var area = field.parentElement.querySelector('.sun-editor-editable');
        var label = field.labels[0];
        if (!area || !label) return;
        area.setAttribute('aria-label', label.textContent.trim());
        label.addEventListener('click', function () { area.focus(); });
      } }
    });
    field.form.addEventListener('submit', function () {
      if (before === null) return;
      if (editor.$.frameContext.get('isCodeView')) editor.$.viewer.codeView(false); // takes over what was typed there
      var after = editor.$.html.get();
      if (after !== before) field.value = after;
    });
  });
});

// Phones: open and close the menu. aria-expanded tells screen readers which of
// both it is. "(function () { ... })()" runs at once and keeps its variables to
// itself, so that other scripts can use the same names.
(function () {
  var button = document.querySelector('.admin-menu-button');
  if (!button) return;
  button.addEventListener('click', function () {
    var open = document.getElementById('adminMenu').classList.toggle('open');
    button.setAttribute('aria-expanded', open ? 'true' : 'false');
  });
})();

// A second click on the same button while the answer is still on its way: the
// form is sent once. (The server recognizes it too, see src/Core/FormOnce.php.)
document.addEventListener('submit', function (e) {
  var form = e.target;
  if (e.defaultPrevented || form.method !== 'post' || form.target === '_blank') return;
  if (form.dataset.sent) {
    e.preventDefault();
    return;
  }
  form.dataset.sent = '1';
  setTimeout(function () { delete form.dataset.sent; }, 3000);
});
// "Back" may show the page exactly as it was left: allow sending again
window.addEventListener('pageshow', function () {
  document.querySelectorAll('form[data-sent]').forEach(function (form) { delete form.dataset.sent; });
});
