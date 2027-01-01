document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('[data-confirm]').forEach(function (el) {
    el.addEventListener('submit', function (e) {
      if (!confirm(el.getAttribute('data-confirm'))) {
        e.preventDefault();
      }
    });
  });
});

// Lists that can be sorted by dragging (needs assets/vendor/sortablejs/).
// The new order is saved right away; if that fails, the page is loaded again
// so that it doesn't show an order nobody saved.
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('[data-sort-url]').forEach(function (list) {
    Sortable.create(list, {
      handle: '.drag-handle',
      draggable: 'li',
      animation: 150,
      onUpdate: function () {
        var body = new URLSearchParams(JSON.parse(list.dataset.sortFields));
        Array.from(list.children).forEach(function (item) { body.append('ids[]', item.dataset.id); });
        fetch(list.dataset.sortUrl, { method: 'POST', body: body, credentials: 'same-origin' })
          .then(function (response) { if (!response.ok) throw response; })
          .catch(function () { location.reload(); });
      }
    });
  });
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
      // Keep HTML as it is, e.g. legal texts from a generator. Whoever gets
      // here may use any HTML anyway.
      strictMode: { tagFilter: false, formatFilter: false, classFilter: false, textStyleTagFilter: false, attrFilter: false, styleFilter: false },
      buttonList: [['undo', 'redo'], ['blockStyle'], ['bold', 'italic', 'underline', 'strike', 'removeFormat'], ['fontColor', 'align', 'list', 'hr'], ['link', 'image', 'table'], ['codeView', 'fullScreen']],
      image: { createFileInput: false, createUrlInput: true },
      events: { onload: function (loaded) { before = loaded.$.html.get(); } }
    });
    field.form.addEventListener('submit', function () {
      if (before === null) return;
      if (editor.$.frameContext.get('isCodeView')) editor.$.viewer.codeView(false); // takes over what was typed there
      var after = editor.$.html.get();
      if (after !== before) field.value = after;
    });
  });
});

// Phones: open and close the menu
(function () {
  var button = document.querySelector('.admin-menu-button');
  if (!button) return;
  button.addEventListener('click', function () {
    var open = document.getElementById('adminMenu').classList.toggle('open');
    button.setAttribute('aria-expanded', open ? 'true' : 'false');
  });
})();
