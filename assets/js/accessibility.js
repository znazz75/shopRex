// For people who use a screen reader, only the keyboard or a large font.
// Loaded right after <body> by the shop, the back office and the installer, so
// that all other scripts can use shopRex; the texts come from <body data-texts>.
(function () {
  var texts = JSON.parse(document.body.dataset.texts || '{}');

  window.shopRex = {
    texts: texts,

    /**
     * Has a screen reader say something that changed on the page. It reads out
     * every new text in an element with aria-live; emptying it first and waiting a
     * moment makes it read the same text twice if needed.
     *
     * @param {string} text What to say
     * @returns {void}
     */
    announce: function (text) {
      var box = document.getElementById('announcer');
      if (!box) return;
      box.textContent = '';
      setTimeout(function () { box.textContent = text; }, 50);
    },

    /**
     * Two buttons that move a list item up and down: dragging needs a mouse.
     *
     * @param {string} name Name of the item, for screen readers
     * @param {function(number, HTMLButtonElement): void} moved Called after a click, with -1 for up or 1 for down and the button
     * @returns {HTMLSpanElement}
     */
    moveButtons: function (name, moved) {
      var box = document.createElement('span');
      box.className = 'move-buttons';
      [['up', -1, '▲'], ['down', 1, '▼']].forEach(function (one) {
        var button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-sm btn-secondary move-' + one[0];
        button.textContent = one[2];
        button.title = texts[one[0]];
        button.setAttribute('aria-label', texts[one[0]] + (name ? ': ' + name : ''));
        button.addEventListener('click', function () { moved(one[1], button); });
        box.append(button);
      });
      return box;
    }
  };

  document.addEventListener('DOMContentLoaded', function () {
    // Errors above a form that link to a field (errorList() in
    // src/view-helpers.php): mark the field, and have the error read out with it.
    document.querySelectorAll('.form-errors a[href^="#"]').forEach(function (link, number) {
      var field = document.getElementById(link.getAttribute('href').slice(1));
      if (!field) return;
      link.id = link.id || 'form-error-' + number;
      field.setAttribute('aria-invalid', 'true');
      field.setAttribute('aria-describedby', ((field.getAttribute('aria-describedby') || '') + ' ' + link.id).trim());
      link.addEventListener('click', function (event) {
        event.preventDefault();
        field.focus();
      });
    });
    if (document.querySelector('.form-errors') && texts.error) document.title = texts.error + ': ' + document.title;

    /**
     * Tables wider than the page: reachable with the keyboard, to scroll them
     *
     * @returns {void}
     */
    function scrollable() {
      document.querySelectorAll('.table-scroll, .table-responsive').forEach(function (box) {
        var table = box.querySelector('table');
        if (box.scrollWidth > box.clientWidth + 1) {
          box.tabIndex = 0;
          box.setAttribute('role', 'region');
          box.setAttribute('aria-label', (table && table.getAttribute('aria-label')) || document.title);
        } else {
          ['tabindex', 'role', 'aria-label'].forEach(function (name) { box.removeAttribute(name); });
        }
      });
    }
    scrollable();
    window.addEventListener('resize', scrollable);
  });
})();
