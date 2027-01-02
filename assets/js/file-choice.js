// <input type="file" multiple>: choosing again adds to the files instead of
// replacing them, and each one can be taken out again before sending.
// Without JavaScript the browser's own behavior remains.
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('input[type="file"][multiple]').forEach(function (field) {
    var chosen = [];
    var list = document.createElement('ul');
    list.className = 'chosen-files';
    field.after(list);

    /**
     * Is it the same file? The browser doesn't say where it came from.
     *
     * @param {File} one
     * @param {File} other
     * @returns {boolean}
     */
    function same(one, other) {
      return one.name === other.name && one.size === other.size && one.lastModified === other.lastModified;
    }

    /**
     * A file field can't be changed directly, but it accepts the list of a
     * DataTransfer, which was made for drag and drop
     *
     * @returns {void}
     */
    function show() {
      var transfer = new DataTransfer();
      chosen.forEach(function (file) { transfer.items.add(file); });
      field.files = transfer.files;
      // Build the list anew: for each file its name and a button to remove it.
      list.replaceChildren.apply(list, chosen.map(function (file) {
        var item = document.createElement('li');
        var name = document.createElement('span');
        name.textContent = file.name;
        var button = document.createElement('button');
        button.type = 'button';
        button.textContent = '×';
        button.title = shopRex.texts.remove;
        button.setAttribute('aria-label', shopRex.texts.remove + ': ' + file.name);
        button.addEventListener('click', function () {
          var place = chosen.indexOf(file);
          chosen.splice(place, 1);
          show();
          field.dispatchEvent(new Event('change', { bubbles: true })); // for the size check in admin.js
          // The button is gone now, so the cursor moves to the next one. Otherwise people using the
          // keyboard would start at the top of the page.
          (list.querySelectorAll('button')[Math.min(place, chosen.length - 1)] || field).focus();
        });
        item.append(name, button);
        return item;
      }));
    }

    field.addEventListener('change', function () {
      Array.from(field.files).forEach(function (file) {
        if (!chosen.some(function (one) { return same(one, file); })) chosen.push(file);
      });
      show();
    });
    if (field.files.length) field.dispatchEvent(new Event('change')); // kept by the browser after a reload
  });
});
