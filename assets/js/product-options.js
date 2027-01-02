// The product form's language tabs, and its options (e.g. size and colour)
// with one row of stock, SKU and image per combination of their values.
//
// Everything is kept in `groups` and `entries` and written into the hidden
// field options_json on submit; its format is described in
// src/Services/ProductOptions.php. Every value has a key of its own, so that
// what belongs to a combination stays with it, whatever is typed meanwhile.
//
// How it works: the variables below are the truth, the page only shows them.
// A change first goes into `groups` or `entries`, then draw() builds the fields
// again from them. That is simpler than changing single elements, and it is the
// idea behind libraries like React.
/**
 * The shapes of the objects in this file, so that an editor knows them.
 *
 * @typedef {{key: string, id: number|null, value: string, surcharge: number|string, translations: Object<string, string>}} Value One value of an option, e.g. "Red"
 * @typedef {{id: number|null, name: string, image: number|string|null, translations: Object<string, string>, values: Value[]}} Group One option, e.g. "Color"
 * @typedef {{group: Group, values: Value[]}} Used An option and those of its values that are filled in
 * @typedef {{stock: number|string, was: number|null, sku: string, image: number|string|null}} Entry What belongs to a combination
 */
(function () {
  var box = document.getElementById('productOptions');
  if (!box) return;
  var languages = JSON.parse(box.dataset.languages);
  var standard = box.dataset.defaultLanguage;
  var texts = JSON.parse(box.dataset.texts);
  var images = JSON.parse(box.dataset.images);
  var field = box.querySelector('[name="options_json"]');
  var groupBox = box.querySelector('[data-groups]');
  var variantBox = box.querySelector('[data-variants]');
  var stockField = document.getElementById('stock_quantity');
  var language = standard;
  var keys = 0;
  var groups = [];
  // "value keys, joined by a comma" -> {stock, was, sku, image}. Combinations
  // that disappear stay in here, in case their value comes back.
  var entries = {};
  var savedStock = {};

  /**
   * Creates an element: make('p', { className: 'x' }, [children]). Texts go in
   * as textContent, never as HTML, so nothing that somebody typed can run as code.
   *
   * @param {string} tag Name of the element, e.g. "div"
   * @param {Object<string, *>} [properties] Its properties; names with a dash become attributes
   * @param {Array<Node|string|null>} [children] What goes into it
   * @returns {HTMLElement}
   */
  function make(tag, properties, children) {
    var element = document.createElement(tag);
    Object.keys(properties || {}).forEach(function (name) {
      if (name in element) element[name] = properties[name]; else element.setAttribute(name, properties[name]);
    });
    (children || []).forEach(function (child) { if (child) element.append(child); });
    return element;
  }

  // The field "Images" of this form
  var upload = document.getElementById('images');
  /**
   * Files that were just chosen can be linked before they are saved. Their name
   * stays the same when others are added or removed.
   *
   * @returns {string[]} One name per file
   */
  function newFiles() {
    return Array.from(upload.files).map(function (file) { return ['new', file.name, file.size, file.lastModified].join(':'); });
  }

  /**
   * For the form: the id of a saved image, or "new:" and the number of the file
   *
   * @param {number|string|null} image Id of a saved image, or a name from newFiles()
   * @returns {number|string|null}
   */
  function imageValue(image) {
    if (String(image || '').indexOf('new:') !== 0) return image || null;
    var number = newFiles().indexOf(image);
    return number >= 0 ? 'new:' + number : null;
  }

  /**
   * A select box with all images, or null if there are none. `owner` is the
   * option or combination whose image it sets.
   *
   * @param {Group|Entry} owner
   * @param {string} label Name of the field, for screen readers
   * @param {string} none Text for "no image"
   * @returns {HTMLSelectElement|null}
   */
  function imageChoice(owner, label, none) {
    // Images that are already saved, and those just chosen for upload. The latter have no id yet,
    // so newFiles() gives them names.
    var files = Array.from(upload.files);
    if (!images.length && !files.length) return null;
    var names = newFiles();
    var select = make('select', {}, [new Option(none, '')]
      .concat(images.map(function (one) { return new Option(one.label, one.id); }))
      .concat(files.map(function (file, number) { return new Option(file.name, names[number]); })));
    // If the image no longer exists, nothing would be selected. Choose "no image" then.
    select.value = owner.image || '';
    if (select.selectedIndex < 0) select.value = '';
    select.setAttribute('aria-label', label);
    select.addEventListener('change', function () { owner.image = select.value || null; });
    return select;
  }

  /**
   * One value of an option ("Red"), empty or from what is saved
   *
   * @param {Object<string, *>} [saved]
   * @returns {Value}
   */
  function newValue(saved) {
    saved = saved || {};
    return { key: 'v' + (++keys), id: saved.id || null, value: saved.value || '', surcharge: saved.surcharge || '', translations: Object.assign({}, saved.translations) };
  }

  /**
   * One option ("Color") with its values. Object.assign({}, x) makes a copy, so
   * that changes don't reach the original.
   *
   * @param {Object<string, *>} [saved]
   * @returns {Group}
   */
  function newGroup(saved) {
    saved = saved || {};
    return { id: saved.id || null, name: saved.name || '', image: saved.image || null, translations: Object.assign({}, saved.translations), values: (saved.values || [{}]).map(newValue) };
  }

  /**
   * Groups and values with something in them
   *
   * @returns {Used[]}
   */
  function used() {
    return groups.map(function (group) {
      return { group: group, values: group.values.filter(function (value) { return value.value.trim() !== ''; }) };
    }).filter(function (entry) { return entry.values.length; });
  }

  /**
   * Every value of the first option with every value of the second: S/Red, S/Blue,
   * M/Red, M/Blue. reduce() goes through the options and builds on the list so far.
   *
   * @param {Used[]} list
   * @returns {Value[][]}
   */
  function combinations(list) {
    return list.reduce(function (before, entry) {
      var next = [];
      before.forEach(function (start) { entry.values.forEach(function (value) { next.push(start.concat([value])); }); });
      return next;
    }, [[]]).filter(function (values) { return values.length; });
  }

  /**
   * What belongs to a combination. A new one takes over what was there
   * before: with a second option added, its first value gets the stock so
   * far; with an option removed, the stock of its values is added up.
   *
   * @param {Value[]} values The combination
   * @param {Used[]} list The options it is made of
   * @returns {Entry}
   */
  function entryOf(values, list) {
    // The keys of its values, joined by commas, are the name of a combination.
    var own = values.map(function (value) { return value.key; });
    var name = own.join(',');
    if (entries[name]) return entries[name];
    var result = { stock: 0, was: null, sku: '', image: null };
    // Look for combinations that say something about this one.
    Object.keys(entries).forEach(function (other) {
      var parts = other.split(',');
      // The other one has more options: one was removed. Add up the stock.
      if (parts.length > own.length && own.every(function (key) { return parts.indexOf(key) >= 0; })) {
        result.stock += Number(entries[other].stock) || 0;
        result.image = result.image || entries[other].image;
      } else if (parts.length < own.length && parts.every(function (key) { return own.indexOf(key) >= 0; })) {
        // The other one has fewer options: one was added. Only its first value takes over stock and
        // SKU, or they would be counted several times.
        var first = values.every(function (value, i) { return parts.indexOf(value.key) >= 0 || list[i].values[0] === value; });
        if (first) { result.stock = entries[other].stock; result.sku = entries[other].sku; }
        result.image = entries[other].image;
      }
    });
    return entries[name] = result;
  }

  /**
   * The text fields of a name or value, one per language; only the one of the
   * chosen language tab is visible
   *
   * @param {Group|Value} target What the text belongs to
   * @param {string} label Name of the field, for screen readers
   * @param {string} placeholder Example shown in the empty field
   * @param {function(): void} changed Called when the text in the shop's own language changes
   * @returns {HTMLDivElement[]}
   */
  function text(target, label, placeholder, changed) {
    return Object.keys(languages).map(function (code) {
      // The shop's own language is stored with the entry itself, the others in its translations.
      var isStandard = code === standard;
      var column = target.values ? 'name' : 'value';
      var input = make('input', { type: 'text', maxLength: 100, value: isStandard ? target[column] : (target.translations[code] || ''), placeholder: placeholder || '' });
      input.setAttribute('aria-label', label + (isStandard ? '' : ' (' + languages[code] + ')'));
      input.addEventListener('input', function () {
        if (isStandard) target[column] = input.value; else target.translations[code] = input.value;
        if (isStandard) changed();
      });
      // A missing translation shows the original, which customers then see.
      if (!isStandard) input.placeholder = target[column];
      var panel = make('div', {}, [input]);
      panel.dataset.langPanel = code;
      panel.style.display = code === language ? '' : 'none';
      return panel;
    });
  }

  /**
   * Buttons that move a value up and down
   *
   * @param {Group} group The option
   * @param {Value} value One of its values
   * @returns {HTMLSpanElement}
   */
  function mover(group, value) {
    // shopRex.moveButtons() makes the two buttons and calls this function with -1 (up) or 1 (down).
    var place = group.values.indexOf(value);
    var box = shopRex.moveButtons(value.value, function (direction) {
      group.values.splice(place, 1);
      group.values.splice(place + direction, 0, value);
      draw();
      // Everything was built anew. Put the cursor back on the same button, and tell screen readers
      // the new place.
      var buttons = Array.from(groupBox.querySelectorAll('[data-key="' + value.key + '"] .move-buttons button:enabled'));
      (buttons.find(function (button) { return button.classList.contains(direction < 0 ? 'move-up' : 'move-down'); }) || buttons[0]).focus();
      shopRex.announce(shopRex.texts.moved.replace('{n}', place + direction + 1).replace('{all}', group.values.length));
    });
    // The first value can't go up, the last one can't go down.
    box.firstChild.disabled = place === 0;
    box.lastChild.disabled = place === group.values.length - 1;
    return box;
  }

  /**
   * "Image for this option", if there are any images yet
   *
   * @param {Group} group The option
   * @param {string} label Its name, for screen readers
   * @returns {HTMLDivElement|null}
   */
  function optionImage(group, label) {
    var select = imageChoice(group, texts.optionImage + ': ' + label, texts.noOptionImage);
    return select && make('div', { className: 'form-group' }, [make('div', { className: 'label', textContent: texts.optionImage }), select, make('small', { className: 'option-image-hint', textContent: texts.optionImageHint })]);
  }

  /**
   * Builds the options with their values again. `focus` is the key of the value
   * whose field gets the cursor; the old fields are gone after this.
   *
   * @param {string} [focus]
   * @returns {void}
   */
  function drawGroups(focus) {
    // Start with an empty box and build each option from the data. That is simpler than changing
    // single parts, and the page always shows what is stored.
    groupBox.textContent = '';
    groups.forEach(function (group, number) {
      var label = texts.option.replace('{n}', number + 1);
      var list = make('ul', { className: 'option-values' });
      // One line per value: handle, move buttons, text, extra charge, remove button
      group.values.forEach(function (value) {
        var surcharge = make('input', { type: 'number', min: '0', step: '0.01', value: value.surcharge || '', placeholder: '0.00' });
        surcharge.setAttribute('aria-label', texts.surcharge);
        surcharge.addEventListener('input', function () { value.surcharge = surcharge.value; });
        var remove = make('button', { type: 'button', className: 'btn btn-sm btn-secondary', textContent: '×', title: texts.remove });
        remove.setAttribute('aria-label', texts.remove + (value.value ? ': ' + value.value : ''));
        // An option without any value makes no sense, so an empty one takes the place of the last.
        remove.addEventListener('click', function () {
          var place = group.values.indexOf(value);
          group.values.splice(place, 1);
          if (!group.values.length) group.values.push(newValue());
          draw((group.values[place] || group.values[place - 1]).key);
        });
        var row = make('li', {}, [
          make('span', { className: 'drag-handle', textContent: '✥', 'aria-hidden': 'true' }), mover(group, value),
          make('div', { className: 'option-value' }, text(value, texts.value, '', drawVariants)),
          surcharge, remove
        ]);
        row.dataset.key = value.key;
        row.addEventListener('keydown', function (event) {
          if (event.key !== 'Enter' || event.target.tagName !== 'INPUT') return;
          event.preventDefault(); // the next value, not "save"
          var next = newValue();
          group.values.splice(group.values.indexOf(value) + 1, 0, next);
          draw(next.key);
        });
        list.append(row);
      });
      // Dragging with the mouse, if the library is loaded. It moves the lines; the data then
      // follows their order.
      if (window.Sortable) {
        Sortable.create(list, { handle: '.drag-handle', animation: 150, onEnd: function () {
          var order = Array.from(list.children).map(function (row) { return row.dataset.key; });
          group.values.sort(function (a, b) { return order.indexOf(a.key) - order.indexOf(b.key); });
          drawVariants();
        } });
      }
      // Below the values: add a value, remove the option
      var add = make('button', { type: 'button', className: 'btn btn-sm btn-secondary', textContent: '+ ' + texts.addValue });
      add.addEventListener('click', function () { var next = newValue(); group.values.push(next); draw(next.key); });
      var removeGroup = make('button', { type: 'button', className: 'btn btn-sm btn-secondary', textContent: texts.removeOption });
      removeGroup.addEventListener('click', function () { groups.splice(number, 1); draw(); groupBox.querySelector('.option-group input, button').focus(); });
      // Put it all together.
      groupBox.append(make('div', { className: 'option-group', role: 'group', 'aria-label': label }, [
        make('div', { className: 'form-group' }, [make('div', { className: 'label', textContent: label })].concat(text(group, label, texts.placeholder, drawVariants))),
        optionImage(group, label),
        make('div', { className: 'option-values-head' }, [make('span', { textContent: texts.value }), make('span', { textContent: texts.surcharge })]),
        list, make('div', { className: 'option-buttons' }, [add, removeGroup])
      ]));
    });
    if (groups.length < Number(box.dataset.maxGroups)) {
      var addGroup = make('button', { type: 'button', className: 'btn btn-sm btn-secondary', textContent: '+ ' + texts.addOption });
      addGroup.addEventListener('click', function () {
        groups.push(newGroup());
        draw();
        groupBox.querySelectorAll('.option-group')[groups.length - 1].querySelector('input').focus();
      });
      groupBox.append(addGroup);
    }
    // At last, put the cursor into the field that was asked for.
    var target = focus && groupBox.querySelector('[data-key="' + focus + '"] [data-lang-panel="' + language + '"] input');
    if (target) target.focus();
  }

  /**
   * Builds the table with one row per combination again
   *
   * @returns {void}
   */
  function drawVariants() {
    // Without options there is no table, and the stock is entered in the normal field.
    var list = used();
    variantBox.textContent = '';
    stockField.readOnly = list.length > 0;
    document.getElementById('stockPerVariant').hidden = !list.length;
    if (!list.length) return;
    // Too many combinations would make page and database slow.
    var all = combinations(list);
    if (all.length > Number(box.dataset.maxVariants)) {
      variantBox.append(make('p', { className: 'flash flash-error', textContent: texts.tooMany.replace('{n}', box.dataset.maxVariants) }));
      return;
    }
    var body = make('tbody');
    // One row per combination: name, stock, SKU and, if there are any, a choice of images
    all.forEach(function (values, position) {
      var entry = entryOf(values, list);
      var name = values.map(function (value, i) { return (list[i].group.name ? list[i].group.name + ': ' : '') + value.value.trim(); }).join(', ');
      var stock = make('input', { type: 'number', min: '0', step: '1', value: entry.stock });
      stock.setAttribute('aria-label', texts.stock + ' ' + name);
      stock.addEventListener('input', function () { entry.stock = stock.value; });
      var sku = make('input', { type: 'text', maxLength: 64, value: entry.sku, placeholder: texts.skuPlaceholder });
      sku.setAttribute('aria-label', texts.sku + ' ' + name);
      sku.addEventListener('input', function () { entry.sku = sku.value; });
      var image = imageChoice(entry, texts.image + ' ' + name, texts.noImage);
      // The first row gets a button that copies its stock to all others.
      var fill = null;
      if (position === 0 && all.length > 1) {
        fill = make('button', { type: 'button', className: 'btn btn-sm btn-secondary', textContent: '↓', title: texts.fillAll });
        fill.setAttribute('aria-label', texts.fillAll);
        fill.addEventListener('click', function () {
          all.forEach(function (values) { entryOf(values, list).stock = entry.stock; });
          drawVariants();
          variantBox.querySelector('.variant-stock button').focus();
        });
      }
      body.append(make('tr', {}, [make('td', { textContent: name }), make('td', {}, [make('div', { className: 'variant-stock' }, [stock, fill])]), make('td', {}, [sku]), image && make('td', {}, [image])]));
    });
    // The table with its headings
    variantBox.append(make('div', { className: 'table-scroll' }, [make('table', { className: 'data-table variant-table', 'aria-label': texts.combination }, [
      make('thead', {}, [make('tr', {}, [texts.combination, texts.stock, texts.sku].concat(images.length || upload.files.length ? [texts.image] : []).map(function (title) { return make('th', { textContent: title, scope: 'col' }); }))]), body
    ])]));
  }

  /**
   * Builds options and combinations again.
   *
   * @param {string} [focus] Key of the value whose field gets the cursor
   * @returns {void}
   */
  function draw(focus) {
    drawGroups(focus);
    drawVariants();
  }

  // What is saved (or was entered, after an error)
  var saved = JSON.parse(field.value);
  groups = saved.groups.map(newGroup);
  saved.variants.forEach(function (variant) {
    var values = variant.values.map(function (place, i) { return groups[i] && groups[i].values[place]; });
    if (!values.length || values.indexOf(undefined) >= 0) return;
    var name = values.map(function (value) { return value.key; }).join(',');
    entries[name] = { stock: variant.stock, was: variant.was, sku: variant.sku, image: variant.image };
    savedStock[name] = variant.was || 0;
  });
  draw();
  // After assets/js/file-choice.js has put the files together
  upload.addEventListener('change', function () { setTimeout(draw, 0); });

  // Before the form is sent: everything goes as JSON into the hidden field,
  // where ProductOptions::read() takes it apart
  field.form.addEventListener('submit', function (event) {
    // Empty rows at the end are just unused ones
    var filled = groups.filter(function (group) {
      return group.name.trim() !== '' || group.values.some(function (value) { return value.value.trim() !== ''; });
    }).map(function (group) {
      return { group: group, values: group.values.filter(function (value) { return value.value.trim() !== '' || value.id || value.surcharge; }) };
    });
    var present = {};
    filled.forEach(function (entry) { entry.values.forEach(function (value) { present[value.key] = true; }); });
    var lost = 0;
    Object.keys(savedStock).forEach(function (name) {
      var gone = name.split(',').filter(function (key) { return !present[key]; });
      var groupStays = gone.some(function (key) { return groups.some(function (group) { return group.hadKeys && group.hadKeys.indexOf(key) >= 0; }); });
      if (groupStays) lost += savedStock[name];
    });
    if (!filled.length) lost = Object.values(savedStock).reduce(function (sum, stock) { return sum + stock; }, 0);
    if (lost && !confirm(texts.stockLost.replace('{n}', lost))) {
      event.preventDefault();
      return;
    }
    field.value = JSON.stringify({
      groups: filled.map(function (entry) {
        return { id: entry.group.id, name: entry.group.name, image: imageValue(entry.group.image), translations: entry.group.translations, values: entry.values.map(function (value) {
          return { id: value.id, value: value.value, surcharge: value.surcharge, translations: value.translations };
        }) };
      }),
      variants: combinations(filled).map(function (values) {
        var entry = entryOf(values, filled);
        return { values: values.map(function (value, i) { return filled[i].values.indexOf(value); }), stock: entry.stock, was: entry.was, sku: entry.sku, image: imageValue(entry.image) };
      })
    });
  });
  groups.forEach(function (group) { group.hadKeys = group.values.map(function (value) { return value.key; }); });

  document.querySelectorAll('.lang-tab-btn').forEach(function (button) {
    button.addEventListener('click', function () {
      language = button.dataset.langTab;
      document.querySelectorAll('.lang-tab-btn').forEach(function (other) {
        other.classList.toggle('btn-secondary', other !== button);
        other.setAttribute('aria-pressed', other === button ? 'true' : 'false');
      });
      drawGroups(); // placeholders show the current text of the shop's language
      document.querySelectorAll('[data-lang-panel]').forEach(function (panel) { panel.style.display = panel.dataset.langPanel === language ? '' : 'none'; });
    });
  });
})();
