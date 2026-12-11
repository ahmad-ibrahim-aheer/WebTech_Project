/* CampusOne — form components and page search, in plain JavaScript.
   Every component enhances a native control that stays in the form, so form submission,
   validation and the PHP that reads the values do not change. Without JavaScript the
   native controls are used as they are.

   - Searchable dropdowns for <select>
   - A checklist with search for <select multiple>
   - A calendar for <input type="date">
   - A clock for <input type="time">
   - Page search (Ctrl K) over the navigation */
(function () {
  'use strict';

  var doc = document;
  var uid = 0;
  var nextId = function (prefix) { uid += 1; return 'c1-' + prefix + '-' + uid; };
  var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var narrow = window.matchMedia('(max-width: 560px)');

  var make = function (tag, className, attrs) {
    var node = doc.createElement(tag);
    if (className) node.className = className;
    if (attrs) Object.keys(attrs).forEach(function (key) { node.setAttribute(key, attrs[key]); });
    return node;
  };
  var icon = function (name, extra) {
    var span = make('span', 'icon material-symbols-outlined' + (extra ? ' ' + extra : ''), { 'aria-hidden': 'true' });
    span.textContent = name;
    return span;
  };
  var fire = function (control) {
    control.dispatchEvent(new Event('input', { bubbles: true }));
    control.dispatchEvent(new Event('change', { bubbles: true }));
  };
  var pad = function (n) { return (n < 10 ? '0' : '') + n; };

  /** The visible label of a control: the field label it sits in, or its aria-label. */
  var labelFor = function (control) {
    var field = control.closest('.field');
    var text = field && field.querySelector('.field-label');
    return {
      node: text || null,
      text: text ? text.textContent.trim() : (control.getAttribute('aria-label') || '')
    };
  };

  /** Hides the native control behind the new one; it still holds the value and takes part in validation. */
  var tuckAway = function (control, wrap, trigger) {
    control.classList.add('c1-native');
    control.tabIndex = -1;
    control.setAttribute('aria-hidden', 'true');
    // A browser that checks the form focuses the hidden control: hand focus to what the person sees.
    control.addEventListener('focus', function () { trigger.focus(); });
    control.addEventListener('invalid', function (event) {
      event.preventDefault();
      showError(control, wrap, trigger);
    });
    var clear = function () {
      if (control.checkValidity()) {
        wrap.classList.remove('is-invalid');
        var msg = wrap.nextElementSibling;
        if (msg && msg.classList.contains('c1-error')) msg.remove();
        trigger.removeAttribute('aria-invalid');
      }
    };
    control.addEventListener('change', clear);
  };
  var firstInvalidAt = 0;
  var showError = function (control, wrap, trigger) {
    wrap.classList.add('is-invalid');
    trigger.setAttribute('aria-invalid', 'true');
    var msg = wrap.nextElementSibling;
    if (!msg || !msg.classList.contains('c1-error')) {
      msg = make('span', 'c1-error', { role: 'alert' });
      msg.appendChild(icon('error'));
      msg.appendChild(doc.createTextNode(''));
      wrap.insertAdjacentElement('afterend', msg);
    }
    msg.lastChild.textContent = control.validationMessage || 'Please fill in this field.';
    // Several controls report at once on submit: only the first one takes focus.
    var now = Date.now();
    if (now - firstInvalidAt > 400) {
      firstInvalidAt = now;
      trigger.focus({ preventScroll: true });
      trigger.scrollIntoView({ block: 'center', behavior: reduceMotion ? 'auto' : 'smooth' });
    }
  };

  /* --------------------------------------------------------------- Popover
     One floating panel at a time, placed under (or above) the control it belongs to.
     On phones it becomes a sheet that slides up from the bottom of the screen. */
  var open = null;

  var placePopover = function () {
    if (!open || open.sheet) return;
    var panel = open.panel;
    var r = open.anchor.getBoundingClientRect();
    var vw = doc.documentElement.clientWidth;
    var vh = window.innerHeight;
    var gap = 6;
    var margin = 10;
    if (open.matchWidth) panel.style.width = Math.min(Math.max(r.width, open.minWidth || 0), vw - margin * 2) + 'px';
    panel.style.maxHeight = '';
    var below = vh - r.bottom - gap - margin;
    var above = r.top - gap - margin;
    var height = panel.offsetHeight;
    var up = height > below && above > below;
    var room = up ? above : below;
    if (height > room) {
      panel.style.maxHeight = Math.max(160, room) + 'px';
      height = panel.offsetHeight;
    }
    var left = Math.min(Math.max(margin, r.left), vw - panel.offsetWidth - margin);
    panel.style.left = left + 'px';
    panel.style.top = (up ? r.top - gap - height : r.bottom + gap) + 'px';
    panel.classList.toggle('is-up', up);
  };

  var closePopover = function (returnFocus) {
    if (!open) return;
    var current = open;
    open = null;
    current.anchor.setAttribute('aria-expanded', 'false');
    current.anchor.classList.remove('is-open');
    if (current.onClose) current.onClose();
    var panel = current.panel;
    var backdrop = current.backdrop;
    panel.classList.add('is-leaving');
    if (backdrop) backdrop.classList.add('is-leaving');
    setTimeout(function () {
      panel.remove();
      if (backdrop) backdrop.remove();
    }, reduceMotion ? 0 : 160);
    if (returnFocus) current.anchor.focus({ preventScroll: true });
  };

  var openPopover = function (options) {
    closePopover(false);
    var panel = options.panel;
    var sheet = narrow.matches && !options.noSheet;
    panel.classList.add('c1-pop');
    panel.classList.toggle('is-sheet', sheet);
    if (sheet) {
      var head = make('div', 'c1-sheet-head');
      var title = make('strong');
      title.textContent = options.title || '';
      var close = make('button', 'icon-btn', { type: 'button', 'aria-label': 'Close' });
      close.appendChild(icon('close'));
      close.addEventListener('click', function () { closePopover(true); });
      head.appendChild(title);
      head.appendChild(close);
      panel.insertBefore(head, panel.firstChild);
      options.backdrop = make('div', 'c1-backdrop');
      options.backdrop.addEventListener('click', function () { closePopover(true); });
      doc.body.appendChild(options.backdrop);
    }
    options.sheet = sheet;
    var host = options.anchor.closest('dialog[open]') || doc.body;
    if (options.backdrop && host !== doc.body) host.appendChild(options.backdrop);
    host.appendChild(panel);
    open = options;
    options.anchor.setAttribute('aria-expanded', 'true');
    options.anchor.classList.add('is-open');
    placePopover();
    // A dialog that is still opening moves and scales its fields; measure again once it settles.
    if (host !== doc.body && host.getAnimations) {
      host.getAnimations().forEach(function (a) {
        a.finished.then(function () { if (open === options) placePopover(); }, function () {});
      });
    }
  };

  doc.addEventListener('pointerdown', function (event) {
    if (!open) return;
    if (open.panel.contains(event.target) || open.anchor.contains(event.target)) return;
    if (open.backdrop && open.backdrop === event.target) return;
    closePopover(false);
  }, true);
  doc.addEventListener('focusin', function (event) {
    if (!open) return;
    if (open.panel.contains(event.target) || open.anchor === event.target) return;
    closePopover(false);
  });
  doc.addEventListener('keydown', function (event) {
    if (open && event.key === 'Escape') {
      event.preventDefault();
      event.stopPropagation();
      closePopover(true);
    }
  }, true);
  window.addEventListener('resize', function () { if (open) placePopover(); });
  window.addEventListener('scroll', function (event) {
    if (!open || open.sheet) return;
    if (open.panel.contains(event.target)) return; // scrolling the list itself
    placePopover();
  }, true);
  narrow.addEventListener && narrow.addEventListener('change', function () { closePopover(false); });

  /** Keeps a highlighted item inside its scrolling list, without scrolling the page. */
  var keepInView = function (list, item) {
    if (!item) return;
    var top = item.offsetTop;
    var bottom = top + item.offsetHeight;
    if (top < list.scrollTop + 4) list.scrollTop = top - 4;
    else if (bottom > list.scrollTop + list.clientHeight - 4) list.scrollTop = bottom - list.clientHeight + 4;
  };

  /** Shows the part of a label that matches the search in bold. */
  var paintMatch = function (target, text, query) {
    target.textContent = '';
    var at = query ? text.toLowerCase().indexOf(query) : -1;
    if (at < 0) { target.textContent = text; return; }
    target.appendChild(doc.createTextNode(text.slice(0, at)));
    var mark = make('mark');
    mark.textContent = text.slice(at, at + query.length);
    target.appendChild(mark);
    target.appendChild(doc.createTextNode(text.slice(at + query.length)));
  };

  var searchBox = function (placeholder, listId) {
    var box = make('div', 'c1-search');
    box.appendChild(icon('search'));
    var input = make('input', 'c1-search-input', {
      type: 'search', placeholder: placeholder, autocomplete: 'off', spellcheck: 'false',
      'aria-label': placeholder, 'aria-controls': listId, 'aria-autocomplete': 'list'
    });
    box.appendChild(input);
    return { box: box, input: input };
  };

  /* --------------------------------------------------------------- Dropdown (select)
     Long lists get a search box. Typing on a closed dropdown opens it and starts searching. */
  var SEARCH_FROM = 7;

  var enhanceSelect = function (select) {
    var wrap = make('div', 'c1-select');
    var small = select.classList.contains('input-sm');
    var trigger = make('button', 'input c1-trigger' + (small ? ' input-sm' : ''), {
      type: 'button', 'aria-haspopup': 'listbox', 'aria-expanded': 'false'
    });
    var value = make('span', 'c1-value', { id: nextId('value') });
    trigger.appendChild(value);
    trigger.appendChild(icon('expand_more', 'c1-chevron'));
    select.parentNode.insertBefore(wrap, select);
    wrap.appendChild(trigger);
    wrap.appendChild(select);
    if (select.hasAttribute('data-autosubmit')) wrap.classList.add('is-inline');
    if (select.required) trigger.setAttribute('aria-required', 'true');

    var label = labelFor(select);
    if (label.node) {
      label.node.id = label.node.id || nextId('label');
      trigger.setAttribute('aria-labelledby', label.node.id + ' ' + value.id);
    }

    var refresh = function () {
      var option = select.options[select.selectedIndex];
      var text = option ? option.textContent.trim() : '';
      value.textContent = text || 'Select';
      trigger.classList.toggle('is-placeholder', !option || option.value === '');
      trigger.disabled = select.disabled;
      if (!label.node && label.text) trigger.setAttribute('aria-label', label.text + ': ' + (text || 'none'));
    };
    refresh();
    tuckAway(select, wrap, trigger);
    select.addEventListener('change', refresh);
    if (select.form) select.form.addEventListener('reset', function () { setTimeout(refresh, 0); });
    new MutationObserver(refresh).observe(select, { childList: true, subtree: true, attributes: true, attributeFilter: ['disabled'] });

    var typed = '';
    var typedTimer = null;

    var show = function (initialQuery) {
      var listId = nextId('list');
      var panel = make('div', 'c1-pop-select');
      var count = 0;
      Array.prototype.forEach.call(select.options, function (o) { if (!(o.value === '' && select.required)) count += 1; });
      var searchable = count >= SEARCH_FROM || select.hasAttribute('data-search');
      var search = null;
      if (searchable) {
        search = searchBox('Type to search…', listId);
        panel.appendChild(search.box);
      }
      var list = make('div', 'c1-list', { role: 'listbox', id: listId, tabindex: '-1' });
      if (label.node) list.setAttribute('aria-labelledby', label.node.id);
      else if (label.text) list.setAttribute('aria-label', label.text);
      panel.appendChild(list);
      var empty = make('p', 'c1-empty');
      empty.textContent = 'No matches';
      empty.hidden = true;
      panel.appendChild(empty);

      var items = [];
      var addOption = function (option, index, group) {
        if (option.value === '' && select.required) return;
        var item = make('div', 'c1-option', { role: 'option', id: nextId('opt') });
        var text = make('span', 'c1-option-text');
        var labelText = option.textContent.trim();
        text.textContent = labelText;
        item.appendChild(text);
        item.appendChild(icon('check', 'c1-check'));
        if (option.value === '') item.classList.add('is-empty-choice');
        if (option.disabled) item.setAttribute('aria-disabled', 'true');
        item.setAttribute('aria-selected', index === select.selectedIndex ? 'true' : 'false');
        list.appendChild(item);
        items.push({ node: item, text: text, label: labelText, index: index, disabled: option.disabled, group: group });
      };
      var index = 0;
      Array.prototype.forEach.call(select.children, function (child) {
        if (child.tagName === 'OPTGROUP') {
          var head = make('div', 'c1-group', { role: 'presentation' });
          head.textContent = child.label;
          list.appendChild(head);
          Array.prototype.forEach.call(child.children, function (option) { addOption(option, index, head); index += 1; });
        } else {
          addOption(child, index, null);
          index += 1;
        }
      });

      var active = null;
      var focusTarget = search ? search.input : list;
      var setActive = function (item, scroll) {
        if (active) active.node.classList.remove('is-active');
        active = item;
        if (item) {
          item.node.classList.add('is-active');
          focusTarget.setAttribute('aria-activedescendant', item.node.id);
          if (scroll !== false) keepInView(list, item.node);
        } else {
          focusTarget.removeAttribute('aria-activedescendant');
        }
      };
      var visible = function () { return items.filter(function (i) { return !i.node.hidden && !i.disabled; }); };
      var move = function (step) {
        var list2 = visible();
        if (!list2.length) return;
        var at = list2.indexOf(active);
        var next = at < 0 ? (step > 0 ? 0 : list2.length - 1) : Math.min(list2.length - 1, Math.max(0, at + step));
        setActive(list2[next]);
      };
      var choose = function (item) {
        if (!item || item.disabled) return;
        var changed = select.selectedIndex !== item.index;
        select.selectedIndex = item.index;
        closePopover(true);
        if (changed) fire(select);
        refresh();
      };
      var filter = function () {
        var q = search ? search.input.value.trim().toLowerCase() : '';
        var groups = new Map();
        items.forEach(function (item) {
          var match = !q || item.label.toLowerCase().indexOf(q) !== -1;
          item.node.hidden = !match;
          paintMatch(item.text, item.label, q);
          if (item.group) groups.set(item.group, (groups.get(item.group) || false) || match);
        });
        groups.forEach(function (shown, head) { head.hidden = !shown; });
        var shown = visible();
        empty.hidden = shown.length > 0;
        if (!active || active.node.hidden) setActive(shown[0] || null);
      };

      list.addEventListener('click', function (event) {
        var node = event.target.closest('.c1-option');
        if (!node) return;
        choose(items.find(function (i) { return i.node === node; }));
      });
      list.addEventListener('mousemove', function (event) {
        var node = event.target.closest('.c1-option');
        if (!node || (active && active.node === node)) return;
        var item = items.find(function (i) { return i.node === node; });
        if (item && !item.disabled) setActive(item, false);
      });
      focusTarget.addEventListener('keydown', function (event) {
        var key = event.key;
        if (key === 'ArrowDown') { event.preventDefault(); move(1); }
        else if (key === 'ArrowUp') { event.preventDefault(); move(-1); }
        else if (key === 'PageDown') { event.preventDefault(); move(8); }
        else if (key === 'PageUp') { event.preventDefault(); move(-8); }
        else if ((key === 'Home' || key === 'End') && !search) { event.preventDefault(); move(key === 'Home' ? -1e6 : 1e6); }
        else if (key === 'Enter') { event.preventDefault(); choose(active); }
        else if (key === ' ' && !search) { event.preventDefault(); choose(active); }
        else if (key === 'Tab') { closePopover(true); }
        else if (!search && key.length === 1 && !event.ctrlKey && !event.metaKey && !event.altKey) {
          typed += key.toLowerCase();
          clearTimeout(typedTimer);
          typedTimer = setTimeout(function () { typed = ''; }, 600);
          var hit = visible().find(function (i) { return i.label.toLowerCase().indexOf(typed) === 0; });
          if (hit) setActive(hit);
        }
      });
      if (search) search.input.addEventListener('input', filter);

      openPopover({ anchor: trigger, panel: panel, matchWidth: true, minWidth: 240, title: label.text });
      if (search && initialQuery) search.input.value = initialQuery;
      filter();
      var selected = items.find(function (i) { return i.index === select.selectedIndex && !i.node.hidden; });
      if (selected && !initialQuery) setActive(selected);
      // On phones the search box would pop the keyboard up over the list: focus the list instead.
      (search && narrow.matches ? list : focusTarget).focus({ preventScroll: true });
      if (search && narrow.matches) {
        list.addEventListener('keydown', function (event) {
          if (event.key.length === 1 || event.key === 'Backspace') search.input.focus();
        });
      }
      placePopover();
    };

    trigger.addEventListener('click', function () {
      if (trigger.classList.contains('is-open')) closePopover(true);
      else show('');
    });
    trigger.addEventListener('keydown', function (event) {
      if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        show('');
      } else if (event.key.length === 1 && event.key !== ' ' && !event.ctrlKey && !event.metaKey && !event.altKey) {
        // Typing on the closed dropdown: open it and search for what was typed.
        event.preventDefault();
        show(event.key);
      }
    });
  };

  /* --------------------------------------------------------------- Checklist (select multiple) */
  var enhanceMulti = function (select) {
    var wrap = make('div', 'c1-multi');
    select.parentNode.insertBefore(wrap, select);
    var label = labelFor(select);
    var listId = nextId('list');
    var search = searchBox('Search ' + (label.text ? label.text.toLowerCase() : 'options'), listId);
    var bar = make('div', 'c1-multi-bar');
    var count = make('span', 'c1-multi-count', { 'aria-live': 'polite' });
    var all = make('button', 'link-btn', { type: 'button' });
    all.textContent = 'Select all';
    var none = make('button', 'link-btn', { type: 'button' });
    none.textContent = 'Clear';
    bar.appendChild(count);
    bar.appendChild(all);
    bar.appendChild(none);
    var list = make('div', 'c1-list c1-multi-list', { role: 'listbox', id: listId, tabindex: '0', 'aria-multiselectable': 'true' });
    if (label.text) list.setAttribute('aria-label', label.text);
    var empty = make('p', 'c1-empty');
    empty.textContent = 'No matches';
    empty.hidden = true;
    wrap.appendChild(search.box);
    wrap.appendChild(bar);
    wrap.appendChild(list);
    wrap.appendChild(empty);
    wrap.appendChild(select);
    tuckAway(select, wrap, list);

    var items = Array.prototype.map.call(select.options, function (option) {
      var item = make('div', 'c1-option is-check', { role: 'option', id: nextId('opt') });
      var box = make('span', 'c1-box');
      box.appendChild(icon('check'));
      var body = make('span', 'c1-option-body');
      var parts = option.textContent.trim().split(' · ');
      var title = make('span', 'c1-option-title');
      var meta = make('span', 'c1-option-meta');
      body.appendChild(title);
      if (parts.length > 1) body.appendChild(meta);
      item.appendChild(box);
      item.appendChild(body);
      list.appendChild(item);
      return { node: item, option: option, title: title, meta: meta, main: parts[0], rest: parts.slice(1).join(' · '), text: option.textContent.trim().toLowerCase() };
    });

    var active = null;
    var setActive = function (item) {
      if (active) active.node.classList.remove('is-active');
      active = item;
      if (item) {
        item.node.classList.add('is-active');
        list.setAttribute('aria-activedescendant', item.node.id);
        keepInView(list, item.node);
      }
    };
    var sync = function () {
      var n = 0;
      items.forEach(function (item) {
        item.node.setAttribute('aria-selected', item.option.selected ? 'true' : 'false');
        if (item.option.selected) n += 1;
      });
      count.textContent = n ? n + ' selected' : 'None selected';
      count.classList.toggle('has-value', n > 0);
    };
    var visible = function () { return items.filter(function (i) { return !i.node.hidden; }); };
    var toggle = function (item, state) {
      item.option.selected = state === undefined ? !item.option.selected : state;
      sync();
      fire(select);
    };
    var filter = function () {
      var q = search.input.value.trim().toLowerCase();
      items.forEach(function (item) {
        item.node.hidden = q && item.text.indexOf(q) === -1;
        paintMatch(item.title, item.main, q);
        paintMatch(item.meta, item.rest, q);
      });
      empty.hidden = visible().length > 0;
      all.textContent = q ? 'Select shown' : 'Select all';
    };

    list.addEventListener('click', function (event) {
      var node = event.target.closest('.c1-option');
      if (!node) return;
      var item = items.find(function (i) { return i.node === node; });
      setActive(item);
      toggle(item);
    });
    list.addEventListener('keydown', function (event) {
      var shown = visible();
      var at = shown.indexOf(active);
      if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        var step = event.key === 'ArrowDown' ? 1 : -1;
        setActive(shown[at < 0 ? 0 : Math.min(shown.length - 1, Math.max(0, at + step))]);
      } else if (event.key === ' ' || event.key === 'Enter') {
        if (active) { event.preventDefault(); toggle(active); }
      } else if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'a') {
        event.preventDefault();
        shown.forEach(function (i) { i.option.selected = true; });
        sync();
        fire(select);
      }
    });
    list.addEventListener('focus', function () { if (!active) setActive(visible()[0] || null); });
    search.input.addEventListener('input', filter);
    search.input.addEventListener('keydown', function (event) {
      if (event.key === 'ArrowDown') { event.preventDefault(); list.focus(); setActive(visible()[0] || null); }
      if (event.key === 'Enter') event.preventDefault();
    });
    all.addEventListener('click', function () {
      visible().forEach(function (i) { i.option.selected = true; });
      sync();
      fire(select);
    });
    none.addEventListener('click', function () {
      items.forEach(function (i) { i.option.selected = false; });
      sync();
      fire(select);
    });
    if (select.form) select.form.addEventListener('reset', function () { setTimeout(sync, 0); });
    filter();
    sync();
  };


  /* --------------------------------------------------------------- Autocomplete (input with a datalist)
     Free text stays allowed; the suggestions filter as you type. */
  var enhanceCombo = function (input) {
    var source = doc.getElementById(input.getAttribute('list'));
    if (!source) return;
    var values = Array.prototype.map.call(source.options, function (o) { return o.value; }).filter(Boolean);
    var label = labelFor(input);
    var listId = nextId('list');
    input.removeAttribute('list');
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-expanded', 'false');
    input.setAttribute('aria-controls', listId);
    input.setAttribute('autocomplete', 'off');
    var wrap = make('div', 'c1-combo');
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input);
    wrap.appendChild(icon('expand_more', 'c1-combo-chevron'));

    var items = [];
    var active = null;
    var list = null;
    var isOpen = function () { return open && open.anchor === input; };
    var setActive = function (item) {
      if (active) active.node.classList.remove('is-active');
      active = item;
      if (item) {
        item.node.classList.add('is-active');
        input.setAttribute('aria-activedescendant', item.node.id);
        keepInView(list, item.node);
      } else input.removeAttribute('aria-activedescendant');
    };
    var choose = function (item) {
      input.value = item.value;
      closePopover(false);
      fire(input);
    };
    var render = function () {
      var q = input.value.trim().toLowerCase();
      var matches = values.filter(function (v) { return !q || v.toLowerCase().indexOf(q) !== -1; });
      if (!matches.length || (matches.length === 1 && matches[0].toLowerCase() === q)) {
        if (isOpen()) closePopover(false);
        return;
      }
      if (!isOpen()) {
        var panel = make('div', 'c1-pop-select');
        list = make('div', 'c1-list', { role: 'listbox', id: listId });
        if (label.text) list.setAttribute('aria-label', label.text + ' suggestions');
        panel.appendChild(list);
        // Keep focus in the text box while picking with the mouse.
        panel.addEventListener('mousedown', function (event) { event.preventDefault(); });
        list.addEventListener('click', function (event) {
          var node = event.target.closest('.c1-option');
          if (node) choose(items.find(function (i) { return i.node === node; }));
        });
        openPopover({ anchor: input, panel: panel, matchWidth: true, minWidth: 200, noSheet: true, onClose: function () { setActive(null); } });
      }
      list.textContent = '';
      items = matches.map(function (value) {
        var node = make('div', 'c1-option', { role: 'option', id: nextId('opt') });
        var text = make('span', 'c1-option-text');
        paintMatch(text, value, q);
        node.appendChild(text);
        list.appendChild(node);
        return { node: node, value: value };
      });
      active = null;
      placePopover();
    };
    input.addEventListener('focus', render);
    input.addEventListener('click', function () { if (!isOpen()) render(); });
    input.addEventListener('input', render);
    input.addEventListener('keydown', function (event) {
      if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        if (!isOpen()) { render(); return; }
        var at = items.indexOf(active);
        var next = event.key === 'ArrowDown' ? Math.min(items.length - 1, at + 1) : Math.max(0, at - 1);
        setActive(items[next] || null);
      } else if (event.key === 'Enter' && isOpen() && active) {
        event.preventDefault();
        choose(active);
      } else if (event.key === 'Tab' && isOpen()) {
        closePopover(false);
      }
    });
  };

  /* --------------------------------------------------------------- Date picker */
  var MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
  var DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
  var parseDate = function (value) {
    var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value || '');
    return m ? new Date(+m[1], +m[2] - 1, +m[3]) : null;
  };
  var isoDate = function (d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); };
  var sameDay = function (a, b) { return a && b && a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate(); };
  var addDays = function (d, n) { return new Date(d.getFullYear(), d.getMonth(), d.getDate() + n); };
  var addMonths = function (d, n) {
    var last = new Date(d.getFullYear(), d.getMonth() + n + 1, 0).getDate();
    return new Date(d.getFullYear(), d.getMonth() + n, Math.min(d.getDate(), last));
  };
  /** "Fri, 18 Dec 2026"; the weekday is dropped by CSS when the field is narrow. */
  var paintDate = function (target, d) {
    target.textContent = '';
    var day = make('span', 'c1-weekday');
    day.textContent = DAYS[d.getDay()].slice(0, 3) + ', ';
    target.appendChild(day);
    target.appendChild(doc.createTextNode(d.getDate() + ' ' + MONTHS[d.getMonth()].slice(0, 3) + ' ' + d.getFullYear()));
  };

  var pickerTrigger = function (control, iconName) {
    var wrap = make('div', 'c1-field');
    var trigger = make('button', 'input c1-trigger c1-picker-trigger', { type: 'button', 'aria-haspopup': 'dialog', 'aria-expanded': 'false' });
    var lead = icon(iconName, 'c1-lead');
    var value = make('span', 'c1-value', { id: nextId('value') });
    trigger.appendChild(lead);
    trigger.appendChild(value);
    trigger.appendChild(icon('expand_more', 'c1-chevron'));
    control.parentNode.insertBefore(wrap, control);
    wrap.appendChild(trigger);
    wrap.appendChild(control);
    var label = labelFor(control);
    if (label.node) {
      label.node.id = label.node.id || nextId('label');
      trigger.setAttribute('aria-labelledby', label.node.id + ' ' + value.id);
    }
    if (control.required) trigger.setAttribute('aria-required', 'true');
    tuckAway(control, wrap, trigger);
    return { wrap: wrap, trigger: trigger, value: value, label: label };
  };

  var enhanceDate = function (input) {
    var ui = pickerTrigger(input, 'calendar_month');
    var trigger = ui.trigger;
    var refresh = function () {
      var d = parseDate(input.value);
      if (d) paintDate(ui.value, d); else ui.value.textContent = 'Select a date';
      trigger.classList.toggle('is-placeholder', !d);
      trigger.disabled = input.disabled;
      if (!ui.label.node && ui.label.text) trigger.setAttribute('aria-label', ui.label.text + ': ' + ui.value.textContent);
    };
    refresh();
    input.addEventListener('change', refresh);
    if (input.form) input.form.addEventListener('reset', function () { setTimeout(refresh, 0); });

    trigger.addEventListener('click', function () {
      if (trigger.classList.contains('is-open')) { closePopover(true); return; }
      var today = new Date();
      today = new Date(today.getFullYear(), today.getMonth(), today.getDate());
      var min = parseDate(input.min);
      var max = parseDate(input.max);
      var selected = parseDate(input.value);
      var focusDay = selected || (max && today > max ? max : (min && today < min ? min : today));
      var view = 'days';

      var panel = make('div', 'c1-pop-date', { role: 'dialog', 'aria-label': 'Choose ' + (ui.label.text || 'a date').toLowerCase() });
      var head = make('div', 'c1-cal-head');
      var title = make('button', 'c1-cal-title', { type: 'button', 'aria-live': 'polite' });
      var prev = make('button', 'icon-btn c1-cal-nav', { type: 'button' });
      prev.appendChild(icon('chevron_left'));
      var next = make('button', 'icon-btn c1-cal-nav', { type: 'button' });
      next.appendChild(icon('chevron_right'));
      head.appendChild(title);
      head.appendChild(prev);
      head.appendChild(next);
      var body = make('div', 'c1-cal-body');
      var foot = make('div', 'c1-cal-foot');
      var todayBtn = make('button', 'btn btn-ghost btn-sm', { type: 'button' });
      todayBtn.appendChild(icon('today'));
      todayBtn.appendChild(doc.createTextNode(' Today'));
      todayBtn.disabled = (min && today < min) || (max && today > max);
      foot.appendChild(todayBtn);
      if (!input.required) {
        var clearBtn = make('button', 'btn btn-ghost btn-sm', { type: 'button' });
        clearBtn.textContent = 'Clear';
        clearBtn.addEventListener('click', function () { commit(null); });
        foot.appendChild(clearBtn);
      }
      panel.appendChild(head);
      panel.appendChild(body);
      panel.appendChild(foot);

      var outOfRange = function (d) { return (min && d < min) || (max && d > max); };
      var commit = function (d) {
        var value = d ? isoDate(d) : '';
        var changed = input.value !== value;
        input.value = value;
        closePopover(true);
        if (changed) fire(input);
        refresh();
      };

      var renderDays = function (direction) {
        view = 'days';
        title.textContent = '';
        title.appendChild(doc.createTextNode(MONTHS[focusDay.getMonth()] + ' ' + focusDay.getFullYear()));
        title.appendChild(icon('expand_more'));
        title.setAttribute('aria-label', MONTHS[focusDay.getMonth()] + ' ' + focusDay.getFullYear() + ', choose month');
        prev.setAttribute('aria-label', 'Previous month');
        next.setAttribute('aria-label', 'Next month');
        var first = new Date(focusDay.getFullYear(), focusDay.getMonth(), 1);
        var lastPrev = new Date(focusDay.getFullYear(), focusDay.getMonth(), 0);
        prev.disabled = !!(min && lastPrev < min);
        next.disabled = !!(max && new Date(focusDay.getFullYear(), focusDay.getMonth() + 1, 1) > max);
        body.textContent = '';
        var week = make('div', 'c1-cal-week', { 'aria-hidden': 'true' });
        ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'].forEach(function (d) {
          var s = make('span');
          s.textContent = d;
          week.appendChild(s);
        });
        var grid = make('div', 'c1-cal-grid', { role: 'group', 'aria-label': MONTHS[focusDay.getMonth()] + ' ' + focusDay.getFullYear() });
        if (direction) grid.classList.add(direction > 0 ? 'from-right' : 'from-left');
        var start = addDays(first, -((first.getDay() + 6) % 7)); // weeks start on Monday
        for (var i = 0; i < 42; i += 1) {
          var d = addDays(start, i);
          var b = make('button', 'c1-day', { type: 'button', tabindex: sameDay(d, focusDay) ? '0' : '-1' });
          b.textContent = d.getDate();
          b.dataset.date = isoDate(d);
          b.setAttribute('aria-label', DAYS[d.getDay()] + ', ' + d.getDate() + ' ' + MONTHS[d.getMonth()] + ' ' + d.getFullYear());
          if (d.getMonth() !== focusDay.getMonth()) b.classList.add('is-outside');
          if (sameDay(d, today)) { b.classList.add('is-today'); b.setAttribute('aria-current', 'date'); }
          if (sameDay(d, selected)) { b.classList.add('is-selected'); b.setAttribute('aria-pressed', 'true'); }
          if (outOfRange(d)) b.disabled = true;
          grid.appendChild(b);
        }
        body.appendChild(week);
        body.appendChild(grid);
      };
      var renderMonths = function () {
        view = 'months';
        title.textContent = '';
        title.appendChild(doc.createTextNode(String(focusDay.getFullYear())));
        title.appendChild(icon('expand_less'));
        title.setAttribute('aria-label', focusDay.getFullYear() + ', back to days');
        prev.setAttribute('aria-label', 'Previous year');
        next.setAttribute('aria-label', 'Next year');
        prev.disabled = !!(min && focusDay.getFullYear() - 1 < min.getFullYear());
        next.disabled = !!(max && focusDay.getFullYear() + 1 > max.getFullYear());
        body.textContent = '';
        var grid = make('div', 'c1-cal-months');
        MONTHS.forEach(function (name, m) {
          var b = make('button', 'c1-month', { type: 'button', tabindex: m === focusDay.getMonth() ? '0' : '-1' });
          b.textContent = name.slice(0, 3);
          b.dataset.month = m;
          var lastDay = new Date(focusDay.getFullYear(), m + 1, 0);
          var firstDay = new Date(focusDay.getFullYear(), m, 1);
          if ((min && lastDay < min) || (max && firstDay > max)) b.disabled = true;
          if (selected && selected.getFullYear() === focusDay.getFullYear() && selected.getMonth() === m) b.classList.add('is-selected');
          if (today.getFullYear() === focusDay.getFullYear() && today.getMonth() === m) b.classList.add('is-today');
          grid.appendChild(b);
        });
        body.appendChild(grid);
      };
      var focusCurrent = function () {
        var target = body.querySelector('[tabindex="0"]:not(:disabled)') || body.querySelector('button:not(:disabled)');
        if (target) target.focus({ preventScroll: true });
      };
      var goTo = function (d) {
        if (outOfRange(d)) d = min && d < min ? min : max;
        var monthChanged = d.getMonth() !== focusDay.getMonth() || d.getFullYear() !== focusDay.getFullYear();
        var direction = d > focusDay ? 1 : -1;
        focusDay = d;
        if (monthChanged) renderDays(reduceMotion ? 0 : direction);
        else {
          body.querySelectorAll('.c1-day').forEach(function (b) { b.tabIndex = b.dataset.date === isoDate(d) ? 0 : -1; });
        }
        focusCurrent();
      };

      title.addEventListener('click', function () {
        if (view === 'days') renderMonths(); else renderDays(0);
        focusCurrent();
      });
      prev.addEventListener('click', function () {
        if (view === 'days') { focusDay = addMonths(focusDay, -1); renderDays(reduceMotion ? 0 : -1); }
        else { focusDay = addMonths(focusDay, -12); renderMonths(); }
      });
      next.addEventListener('click', function () {
        if (view === 'days') { focusDay = addMonths(focusDay, 1); renderDays(reduceMotion ? 0 : 1); }
        else { focusDay = addMonths(focusDay, 12); renderMonths(); }
      });
      todayBtn.addEventListener('click', function () { commit(today); });
      body.addEventListener('click', function (event) {
        var day = event.target.closest('.c1-day');
        if (day && !day.disabled) { commit(parseDate(day.dataset.date)); return; }
        var month = event.target.closest('.c1-month');
        if (month && !month.disabled) {
          focusDay = new Date(focusDay.getFullYear(), +month.dataset.month, 1);
          if (selected && selected.getFullYear() === focusDay.getFullYear() && selected.getMonth() === focusDay.getMonth()) focusDay = selected;
          renderDays(0);
          focusCurrent();
        }
      });
      body.addEventListener('keydown', function (event) {
        if (view !== 'days' || !event.target.classList.contains('c1-day')) return;
        var moves = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 };
        var d = null;
        if (moves[event.key]) d = addDays(focusDay, moves[event.key]);
        else if (event.key === 'PageUp') d = addMonths(focusDay, event.shiftKey ? -12 : -1);
        else if (event.key === 'PageDown') d = addMonths(focusDay, event.shiftKey ? 12 : 1);
        else if (event.key === 'Home') d = addDays(focusDay, -((focusDay.getDay() + 6) % 7));
        else if (event.key === 'End') d = addDays(focusDay, 6 - ((focusDay.getDay() + 6) % 7));
        if (d) { event.preventDefault(); goTo(d); }
      });
      panel.addEventListener('keydown', function (event) {
        if (event.key !== 'Tab') return;
        // Keep Tab inside the calendar while it is open.
        var stops = Array.prototype.filter.call(panel.querySelectorAll('button'), function (b) { return !b.disabled && b.tabIndex !== -1; });
        var at = stops.indexOf(doc.activeElement);
        if (event.shiftKey && at <= 0) { event.preventDefault(); stops[stops.length - 1].focus(); }
        else if (!event.shiftKey && at === stops.length - 1) { event.preventDefault(); stops[0].focus(); }
      });

      renderDays(0);
      openPopover({ anchor: trigger, panel: panel, title: ui.label.text || 'Choose a date' });
      focusCurrent();
    });
  };

  /* --------------------------------------------------------------- Clock time picker
     Pick the hour on the clock face, then the minutes. A tap snaps minutes to five; dragging gives
     single minutes. The hour and minute in the header also take the arrow keys. */
  var showTime = function (h, m) { return pad(h % 12 || 12) + ':' + pad(m) + ' ' + (h < 12 ? 'AM' : 'PM'); };

  var enhanceTime = function (input) {
    var ui = pickerTrigger(input, 'schedule');
    var trigger = ui.trigger;
    var parse = function () {
      var m = /^(\d{2}):(\d{2})/.exec(input.value || '');
      return m ? { h: +m[1], m: +m[2] } : null;
    };
    var refresh = function () {
      var t = parse();
      ui.value.textContent = t ? showTime(t.h, t.m) : 'Select a time';
      trigger.classList.toggle('is-placeholder', !t);
      trigger.disabled = input.disabled;
      if (!ui.label.node && ui.label.text) trigger.setAttribute('aria-label', ui.label.text + ': ' + ui.value.textContent);
    };
    refresh();
    input.addEventListener('change', refresh);
    if (input.form) input.form.addEventListener('reset', function () { setTimeout(refresh, 0); });

    trigger.addEventListener('click', function () {
      if (trigger.classList.contains('is-open')) { closePopover(true); return; }
      var t = parse() || { h: 9, m: 0 };
      var h = t.h;
      var min = t.m;
      var mode = 'hour';
      var turn = null;

      var panel = make('div', 'c1-pop-time', { role: 'dialog', 'aria-label': 'Choose ' + (ui.label.text || 'a time').toLowerCase() });
      var head = make('div', 'c1-time-head');
      var display = make('div', 'c1-time-display');
      var seg = function (unit, labelText) {
        return make('button', 'c1-seg', {
          type: 'button', role: 'spinbutton', 'aria-label': labelText, 'data-unit': unit
        });
      };
      var hourSeg = seg('hour', 'Hours');
      var minSeg = seg('minute', 'Minutes');
      var colon = make('span', 'c1-colon', { 'aria-hidden': 'true' });
      colon.textContent = ':';
      display.appendChild(hourSeg);
      display.appendChild(colon);
      display.appendChild(minSeg);
      var meridiem = make('div', 'c1-ampm', { role: 'group', 'aria-label': 'AM or PM' });
      var amBtn = make('button', '', { type: 'button' });
      amBtn.textContent = 'AM';
      var pmBtn = make('button', '', { type: 'button' });
      pmBtn.textContent = 'PM';
      meridiem.appendChild(amBtn);
      meridiem.appendChild(pmBtn);
      head.appendChild(display);
      head.appendChild(meridiem);

      var clock = make('div', 'c1-clock', { 'aria-hidden': 'true' });
      var face = make('div', 'c1-clock-face');
      var hand = make('div', 'c1-hand');
      var knob = make('div', 'c1-knob');
      hand.appendChild(knob);
      var hub = make('div', 'c1-hub');
      face.appendChild(hand);
      face.appendChild(hub);
      var numbers = make('div', 'c1-numbers');
      face.appendChild(numbers);
      clock.appendChild(face);

      var hint = make('p', 'c1-time-hint');
      var foot = make('div', 'c1-time-foot');
      var nowBtn = make('button', 'btn btn-ghost btn-sm', { type: 'button' });
      nowBtn.textContent = 'Now';
      var spacer = make('span', 'grow');
      var cancelBtn = make('button', 'btn btn-ghost btn-sm', { type: 'button' });
      cancelBtn.textContent = 'Cancel';
      var okBtn = make('button', 'btn btn-primary btn-sm', { type: 'button' });
      okBtn.textContent = 'Set time';
      foot.appendChild(nowBtn);
      foot.appendChild(spacer);
      foot.appendChild(cancelBtn);
      foot.appendChild(okBtn);

      panel.appendChild(head);
      panel.appendChild(clock);
      panel.appendChild(hint);
      panel.appendChild(foot);

      var drawNumbers = function () {
        numbers.textContent = '';
        numbers.classList.remove('is-swapping');
        void numbers.offsetWidth;
        numbers.classList.add('is-swapping');
        for (var i = 0; i < 12; i += 1) {
          var n = make('span', 'c1-num');
          var value = mode === 'hour' ? (i === 0 ? 12 : i) : i * 5;
          n.textContent = mode === 'hour' ? value : pad(value);
          n.dataset.value = value;
          var angle = (i * 30) * Math.PI / 180;
          n.style.left = (50 + Math.sin(angle) * 40) + '%';
          n.style.top = (50 - Math.cos(angle) * 40) + '%';
          numbers.appendChild(n);
        }
      };
      var update = function () {
        var h12 = h % 12 || 12;
        hourSeg.textContent = pad(h12);
        minSeg.textContent = pad(min);
        hourSeg.setAttribute('aria-valuenow', String(h12));
        hourSeg.setAttribute('aria-valuetext', h12 + ' ' + (h < 12 ? 'AM' : 'PM'));
        hourSeg.setAttribute('aria-valuemin', '1');
        hourSeg.setAttribute('aria-valuemax', '12');
        minSeg.setAttribute('aria-valuenow', String(min));
        minSeg.setAttribute('aria-valuemin', '0');
        minSeg.setAttribute('aria-valuemax', '59');
        hourSeg.classList.toggle('is-active', mode === 'hour');
        minSeg.classList.toggle('is-active', mode === 'minute');
        amBtn.setAttribute('aria-pressed', h < 12 ? 'true' : 'false');
        pmBtn.setAttribute('aria-pressed', h >= 12 ? 'true' : 'false');
        var angle = mode === 'hour' ? (h % 12) * 30 : min * 6;
        // Turn the short way round (11 to 12 is one step forward, not a full turn back).
        turn = turn === null ? angle : turn + ((((angle - turn) % 360) + 540) % 360) - 180;
        hand.style.transform = 'rotate(' + turn + 'deg)';
        knob.classList.toggle('is-between', mode === 'minute' && min % 5 !== 0);
        numbers.querySelectorAll('.c1-num').forEach(function (n) {
          var v = +n.dataset.value;
          var on = mode === 'hour' ? v === h12 : v === min;
          n.classList.toggle('is-on', on);
        });
        hint.textContent = mode === 'hour' ? 'Pick the hour' : 'Pick the minutes · drag for single minutes';
      };
      var setMode = function (next, focus) {
        if (mode !== next) { mode = next; drawNumbers(); }
        update();
        if (focus) (mode === 'hour' ? hourSeg : minSeg).focus({ preventScroll: true });
      };

      var fromPointer = function (event, snap) {
        var r = face.getBoundingClientRect();
        var dx = event.clientX - (r.left + r.width / 2);
        var dy = event.clientY - (r.top + r.height / 2);
        var deg = (Math.atan2(dx, -dy) * 180 / Math.PI + 360) % 360;
        if (mode === 'hour') {
          var hour12 = Math.round(deg / 30) % 12;
          h = hour12 + (h >= 12 ? 12 : 0);
        } else {
          var step = snap ? 5 : 1;
          min = (Math.round(deg / 6 / step) * step) % 60;
        }
        update();
      };
      var dragging = false;
      var moved = false;
      var startX = 0;
      var startY = 0;
      face.addEventListener('pointerdown', function (event) {
        event.preventDefault();
        dragging = true;
        moved = false;
        startX = event.clientX;
        startY = event.clientY;
        face.setPointerCapture(event.pointerId);
        face.classList.add('is-dragging');
        fromPointer(event, true);
      });
      face.addEventListener('pointermove', function (event) {
        if (!dragging) return;
        if (Math.abs(event.clientX - startX) + Math.abs(event.clientY - startY) > 4) moved = true;
        if (moved) fromPointer(event, false);
      });
      var release = function (event) {
        if (!dragging) return;
        dragging = false;
        face.classList.remove('is-dragging');
        if (mode === 'minute' && !moved) fromPointer(event, true);
        if (mode === 'hour') setTimeout(function () { setMode('minute', true); }, reduceMotion ? 0 : 180);
      };
      face.addEventListener('pointerup', release);
      face.addEventListener('pointercancel', function () { dragging = false; face.classList.remove('is-dragging'); });

      var step = function (unit, delta) {
        if (unit === 'hour') h = (h + delta + 24) % 24;
        else min = (min + delta + 60) % 60;
        update();
      };
      [hourSeg, minSeg].forEach(function (segment) {
        segment.addEventListener('click', function () { setMode(segment.dataset.unit, false); });
        segment.addEventListener('keydown', function (event) {
          var unit = segment.dataset.unit;
          var big = unit === 'minute' ? 5 : 1;
          if (event.key === 'ArrowUp') { event.preventDefault(); setMode(unit); step(unit, event.shiftKey ? big : 1); }
          else if (event.key === 'ArrowDown') { event.preventDefault(); setMode(unit); step(unit, -(event.shiftKey ? big : 1)); }
          else if (event.key === 'PageUp') { event.preventDefault(); step(unit, unit === 'minute' ? 10 : 3); }
          else if (event.key === 'PageDown') { event.preventDefault(); step(unit, unit === 'minute' ? -10 : -3); }
          else if (event.key === 'Enter') { event.preventDefault(); commit(); }
          else if (event.key === 'ArrowRight' && unit === 'hour') { event.preventDefault(); setMode('minute', true); }
          else if (event.key === 'ArrowLeft' && unit === 'minute') { event.preventDefault(); setMode('hour', true); }
        });
        segment.addEventListener('focus', function () { setMode(segment.dataset.unit, false); });
      });
      amBtn.addEventListener('click', function () { if (h >= 12) h -= 12; update(); });
      pmBtn.addEventListener('click', function () { if (h < 12) h += 12; update(); });
      nowBtn.addEventListener('click', function () {
        var now = new Date();
        h = now.getHours();
        min = now.getMinutes();
        update();
      });
      cancelBtn.addEventListener('click', function () { closePopover(true); });
      var commit = function () {
        var value = pad(h) + ':' + pad(min);
        var changed = input.value.slice(0, 5) !== value;
        input.value = value;
        closePopover(true);
        if (changed) fire(input);
        refresh();
      };
      okBtn.addEventListener('click', commit);
      panel.addEventListener('keydown', function (event) {
        if (event.key !== 'Tab') return;
        var stops = Array.prototype.filter.call(panel.querySelectorAll('button'), function (b) { return !b.disabled; });
        var at = stops.indexOf(doc.activeElement);
        if (event.shiftKey && at <= 0) { event.preventDefault(); stops[stops.length - 1].focus(); }
        else if (!event.shiftKey && at === stops.length - 1) { event.preventDefault(); stops[0].focus(); }
      });

      drawNumbers();
      update();
      openPopover({ anchor: trigger, panel: panel, title: ui.label.text || 'Choose a time' });
      hourSeg.focus({ preventScroll: true });
    });
  };

  /* --------------------------------------------------------------- Page search
     Ctrl K (or / ) opens a search over every page in the navigation. */
  var setupPageSearch = function () {
    var openers = doc.querySelectorAll('[data-page-search]');
    var links = doc.querySelectorAll('.sidebar-nav .nav-link');
    if (!openers.length || !links.length) return;
    var pages = [];
    var group = '';
    // The visible words of a link, without the icon's ligature name.
    var textOf = function (node) {
      var copy = node.cloneNode(true);
      copy.querySelectorAll('.icon').forEach(function (i) { i.remove(); });
      return copy.textContent.replace(/\s+/g, ' ').trim();
    };
    doc.querySelectorAll('.sidebar-nav .nav-group, .sidebar-nav .nav-link').forEach(function (node) {
      if (node.classList.contains('nav-group')) { group = node.textContent.trim(); return; }
      pages.push({
        label: textOf(node),
        icon: (node.querySelector('.icon') || {}).textContent || 'arrow_forward',
        href: node.getAttribute('href'),
        group: group,
        current: node.classList.contains('is-active')
      });
    });
    doc.querySelectorAll('.menu a[role="menuitem"]').forEach(function (node) {
      if (pages.some(function (p) { return p.href === node.getAttribute('href'); })) return;
      pages.push({
        label: textOf(node),
        icon: (node.querySelector('.icon') || {}).textContent || 'arrow_forward',
        href: node.getAttribute('href'),
        group: 'Account',
        current: false
      });
    });

    var layer = null;
    var close = function () {
      if (!layer) return;
      var current = layer;
      layer = null;
      current.root.classList.add('is-leaving');
      doc.body.classList.remove('has-palette');
      setTimeout(function () { current.root.remove(); }, reduceMotion ? 0 : 180);
      if (current.returnTo) current.returnTo.focus({ preventScroll: true });
    };
    var show = function () {
      if (layer) return;
      closePopover(false);
      var root = make('div', 'palette-layer');
      var scrim = make('div', 'palette-scrim');
      var dialog = make('div', 'palette', { role: 'dialog', 'aria-modal': 'true', 'aria-label': 'Search pages' });
      var listId = nextId('list');
      var field = make('div', 'palette-field');
      field.appendChild(icon('search'));
      var input = make('input', 'palette-input', {
        type: 'text', placeholder: 'Search pages…', autocomplete: 'off', spellcheck: 'false',
        role: 'combobox', 'aria-expanded': 'true', 'aria-controls': listId, 'aria-autocomplete': 'list', 'aria-label': 'Search pages'
      });
      var esc = make('kbd');
      esc.textContent = 'Esc';
      field.appendChild(input);
      field.appendChild(esc);
      var list = make('div', 'palette-list', { role: 'listbox', id: listId, 'aria-label': 'Pages' });
      var empty = make('p', 'palette-empty');
      empty.textContent = 'No pages match your search.';
      var foot = make('div', 'palette-foot');
      foot.innerHTML = '<span><kbd>↑</kbd><kbd>↓</kbd> to move</span><span><kbd>Enter</kbd> to open</span>';
      dialog.appendChild(field);
      dialog.appendChild(list);
      dialog.appendChild(empty);
      dialog.appendChild(foot);
      root.appendChild(scrim);
      root.appendChild(dialog);
      doc.body.appendChild(root);
      doc.body.classList.add('has-palette');
      layer = { root: root, returnTo: doc.activeElement };

      var items = [];
      var active = null;
      var setActive = function (item) {
        if (active) active.node.classList.remove('is-active');
        active = item;
        if (item) {
          item.node.classList.add('is-active');
          input.setAttribute('aria-activedescendant', item.node.id);
          keepInView(list, item.node);
        } else input.removeAttribute('aria-activedescendant');
      };
      var render = function () {
        var words = input.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
        list.textContent = '';
        items = [];
        var lastGroup = null;
        pages.forEach(function (page) {
          var hay = (page.label + ' ' + page.group).toLowerCase();
          if (!words.every(function (w) { return hay.indexOf(w) !== -1; })) return;
          if (page.group !== lastGroup) {
            lastGroup = page.group;
            var g = make('div', 'palette-group', { role: 'presentation' });
            g.textContent = page.group;
            list.appendChild(g);
          }
          var node = make('a', 'palette-item', { role: 'option', id: nextId('page'), href: page.href });
          node.appendChild(icon(page.icon));
          var text = make('span', 'palette-label');
          paintMatch(text, page.label, words[0] || '');
          node.appendChild(text);
          if (page.current) {
            var here = make('span', 'palette-here');
            here.textContent = 'Current page';
            node.appendChild(here);
          }
          node.appendChild(icon('keyboard_return', 'palette-enter'));
          list.appendChild(node);
          items.push({ node: node, page: page });
        });
        empty.hidden = items.length > 0;
        setActive(items[0] || null);
      };
      list.addEventListener('mousemove', function (event) {
        var node = event.target.closest('.palette-item');
        if (node && (!active || active.node !== node)) setActive(items.find(function (i) { return i.node === node; }));
      });
      input.addEventListener('input', render);
      input.addEventListener('keydown', function (event) {
        var at = items.indexOf(active);
        if (event.key === 'ArrowDown') { event.preventDefault(); setActive(items[Math.min(items.length - 1, at + 1)] || null); }
        else if (event.key === 'ArrowUp') { event.preventDefault(); setActive(items[Math.max(0, at - 1)] || null); }
        else if (event.key === 'Enter' && active) { event.preventDefault(); active.node.click(); }
        else if (event.key === 'Tab') event.preventDefault();
      });
      scrim.addEventListener('click', close);
      list.addEventListener('click', function () { setTimeout(close, 0); });
      render();
      input.focus();
    };

    openers.forEach(function (button) { button.addEventListener('click', show); });
    doc.addEventListener('keydown', function (event) {
      var key = event.key.toLowerCase();
      if ((event.ctrlKey || event.metaKey) && key === 'k') {
        event.preventDefault();
        if (layer) close(); else show();
      } else if (key === '/' && !layer && !event.target.closest('input, textarea, select, [contenteditable="true"]')) {
        event.preventDefault();
        show();
      } else if (key === 'escape' && layer) {
        event.preventDefault();
        close();
      }
    });
    // A Mac shows the Command key instead of Ctrl.
    if (/Mac|iPhone|iPad/.test(navigator.platform || '')) {
      doc.querySelectorAll('[data-shortcut-mod]').forEach(function (k) { k.textContent = '⌘'; });
    }
  };


  /* --------------------------------------------------------------- Tables
     Headings sort the rows; long tables get pages. A table already paged by the server
     (a .pagination next to it) is only made sortable. */
  var PAGE_SIZES = [10, 25, 50];
  var sortKey = function (cell) {
    var raw = (cell.getAttribute('data-sort') || cell.textContent || '').replace(/\s+/g, ' ').trim();
    var date = Date.parse(raw.replace(/(\d{1,2}) (\w{3}) (\d{4}),?/, '$2 $1 $3'));
    var num = raw.replace(/[,%]/g, '').match(/^-?\d+(\.\d+)?/);
    if (num && /^-?[\d.,]+\s*(%|\/\s*\d+)?$/.test(raw.replace(/\s+/g, ' '))) return { n: parseFloat(num[0]), s: raw.toLowerCase() };
    if (!isNaN(date) && /\d{4}/.test(raw) && /[a-z]{3}/i.test(raw)) return { n: date, s: raw.toLowerCase() };
    return { n: null, s: raw.toLowerCase() };
  };
  var pageButton = function (content, label, current) {
    var b = make('button', 'page-btn' + (current ? ' is-current' : ''), { type: 'button' });
    if (typeof content === 'string') b.textContent = content; else b.appendChild(content);
    if (label) b.setAttribute('aria-label', label);
    if (current) b.setAttribute('aria-current', 'page');
    return b;
  };
  /** Page numbers with gaps: 1 … 4 5 6 … 12 */
  var pageList = function (page, pages) {
    var out = [];
    for (var i = 1; i <= pages; i += 1) {
      if (i === 1 || i === pages || Math.abs(i - page) <= 1 || (page <= 3 && i <= 4) || (page >= pages - 2 && i >= pages - 3)) out.push(i);
      else if (out[out.length - 1] !== '…') out.push('…');
    }
    return out;
  };

  var enhanceTable = function (table) {
    var wrap = table.closest('.table-wrap');
    var body = table.tBodies[0];
    if (!wrap || !body || !table.tHead) return;
    var rows = Array.prototype.filter.call(body.rows, function (r) { return !(r.cells.length === 1 && r.cells[0].colSpan > 1); });
    if (rows.length < 2) return;
    var serverPaged = wrap.parentElement && wrap.parentElement.querySelector(':scope > .pagination');
    var order = rows.slice();
    var size = PAGE_SIZES[0];
    var page = 1;
    var nav = null;

    var render = function (animate) {
      if (!nav) return;
      var pages = Math.max(1, Math.ceil(order.length / size));
      page = Math.min(Math.max(1, page), pages);
      var start = (page - 1) * size;
      order.forEach(function (row, i) {
        var show = i >= start && i < start + size;
        row.hidden = !show;
        if (show && animate) { row.classList.remove('is-entering'); void row.offsetWidth; row.classList.add('is-entering'); }
      });
      var info = nav.querySelector('.pagination-info');
      info.innerHTML = '';
      info.appendChild(doc.createTextNode('Showing '));
      var range = make('strong');
      range.textContent = (start + 1) + '–' + Math.min(start + size, order.length);
      info.appendChild(range);
      info.appendChild(doc.createTextNode(' of '));
      var total = make('strong');
      total.textContent = String(order.length);
      info.appendChild(total);
      var links = nav.querySelector('.pagination-links');
      links.textContent = '';
      links.hidden = pages <= 1;
      var prev = pageButton(icon('chevron_left'), 'Previous page');
      prev.disabled = page === 1;
      prev.addEventListener('click', function () { go(page - 1); });
      links.appendChild(prev);
      pageList(page, pages).forEach(function (n) {
        if (n === '…') {
          var gapNode = make('span', 'page-gap', { 'aria-hidden': 'true' });
          gapNode.textContent = '…';
          links.appendChild(gapNode);
          return;
        }
        var b = pageButton(String(n), 'Page ' + n, n === page);
        b.addEventListener('click', function () { go(n); });
        links.appendChild(b);
      });
      var next = pageButton(icon('chevron_right'), 'Next page');
      next.disabled = page === pages;
      next.addEventListener('click', function () { go(page + 1); });
      links.appendChild(next);
    };
    var go = function (n) {
      page = n;
      render(true);
      wrap.scrollTop = 0;
      var current = nav.querySelector('.is-current');
      if (current) current.focus({ preventScroll: true });
    };

    // Tables people fill in (attendance, marks) stay on one page so every row can be completed.
    var editable = table.querySelector('input:not([type="hidden"]), select, textarea');
    if (!serverPaged && !editable && !table.hasAttribute('data-no-pages') && rows.length > PAGE_SIZES[0]) {
      nav = make('nav', 'pagination', { 'aria-label': 'Table pages' });
      var info = make('span', 'pagination-info', { 'aria-live': 'polite' });
      var tools = make('div', 'pagination-tools');
      var sizeLabel = make('label', 'pagination-size');
      sizeLabel.appendChild(doc.createTextNode('Rows'));
      var sizeSelect = make('select', 'input select input-sm', { 'aria-label': 'Rows per page' });
      PAGE_SIZES.concat([0]).forEach(function (n) {
        if (n && n >= rows.length && n !== PAGE_SIZES[0]) return;
        var o = make('option');
        o.value = String(n);
        o.textContent = n ? String(n) : 'All';
        sizeSelect.appendChild(o);
      });
      sizeSelect.addEventListener('change', function () {
        size = +sizeSelect.value || order.length;
        page = 1;
        render(true);
      });
      sizeLabel.appendChild(sizeSelect);
      var links = make('div', 'pagination-links');
      tools.appendChild(sizeLabel);
      tools.appendChild(links);
      nav.appendChild(info);
      nav.appendChild(tools);
      wrap.insertAdjacentElement('afterend', nav);
      enhanceSelect(sizeSelect);
      render(false);
    }

    // Sorting
    var heads = Array.prototype.slice.call(table.tHead.rows[0].cells);
    var sortCol = -1;
    var sortDir = 1;
    heads.forEach(function (th, col) {
      var label = th.textContent.trim();
      if (!label || th.querySelector('.sr-only') || th.hasAttribute('data-nosort') || th.colSpan > 1) return;
      var button = make('button', 'th-sort', { type: 'button' });
      while (th.firstChild) button.appendChild(th.firstChild);
      button.appendChild(icon('unfold_more'));
      th.appendChild(button);
      th.setAttribute('aria-sort', 'none');
      button.setAttribute('aria-label', 'Sort by ' + label);
      button.addEventListener('click', function () {
        sortDir = sortCol === col ? -sortDir : 1;
        sortCol = col;
        heads.forEach(function (h) {
          if (!h.hasAttribute('aria-sort')) return;
          h.setAttribute('aria-sort', 'none');
          var i = h.querySelector('.th-sort .icon');
          if (i) i.textContent = 'unfold_more';
        });
        th.setAttribute('aria-sort', sortDir > 0 ? 'ascending' : 'descending');
        button.querySelector('.icon').textContent = sortDir > 0 ? 'arrow_upward' : 'arrow_downward';
        var keyed = order.map(function (row, i) { return { row: row, k: sortKey(row.cells[col] || row), i: i }; });
        keyed.sort(function (a, b) {
          var r;
          if (a.k.n !== null && b.k.n !== null) r = a.k.n - b.k.n;
          else r = a.k.s.localeCompare(b.k.s, undefined, { numeric: true, sensitivity: 'base' });
          return r === 0 ? a.i - b.i : r * sortDir;
        });
        order = keyed.map(function (k) { return k.row; });
        order.forEach(function (row) { body.appendChild(row); });
        page = 1;
        if (nav) render(true);
      });
    });
  };

  /* --------------------------------------------------------------- Dialogs */
  var openModal = function (dialog, focusFirst) {
    if (typeof dialog.showModal !== 'function') return false;
    closePopover(false);
    dialog.classList.remove('is-closing');
    dialog.showModal();
    if (focusFirst) {
      var first = dialog.querySelector('.modal-body input:not([type="hidden"]):not(.c1-native), .modal-body .c1-trigger, .modal-body textarea, .modal-body .c1-search-input');
      if (first) first.focus({ preventScroll: true });
    }
    return true;
  };
  var closeModal = function (dialog, value) {
    if (!dialog.open || dialog.classList.contains('is-closing')) return;
    dialog.classList.add('is-closing');
    setTimeout(function () {
      dialog.classList.remove('is-closing');
      dialog.close(value || '');
    }, reduceMotion ? 0 : 150);
  };
  var buildModal = function (title, iconName, extraClass) {
    var dialog = make('dialog', 'modal' + (extraClass ? ' ' + extraClass : ''));
    var titleId = nextId('dialog');
    dialog.setAttribute('aria-labelledby', titleId);
    var head = make('div', 'modal-head');
    if (iconName) {
      var badge = make('span', 'modal-icon');
      badge.appendChild(icon(iconName));
      head.appendChild(badge);
    }
    var h = make('h2', '', { id: titleId });
    h.textContent = title;
    head.appendChild(h);
    var close = make('button', 'icon-btn', { type: 'button', 'aria-label': 'Close' });
    close.appendChild(icon('close'));
    close.addEventListener('click', function () { closeModal(dialog); });
    head.appendChild(close);
    var body = make('div', 'modal-body');
    dialog.appendChild(head);
    dialog.appendChild(body);
    // Escape and a click on the dimmed backdrop close it, with the same animation.
    dialog.addEventListener('cancel', function (event) { event.preventDefault(); closeModal(dialog); });
    dialog.addEventListener('mousedown', function (event) {
      if (event.target !== dialog) return;
      var r = dialog.getBoundingClientRect();
      var outside = event.clientX < r.left || event.clientX > r.right || event.clientY < r.top || event.clientY > r.bottom;
      if (outside) closeModal(dialog);
    });
    doc.body.appendChild(dialog);
    return { dialog: dialog, body: body, title: h };
  };

  /* ---------------------------------------------------------- Side drawer
     One drawer per page. Links marked data-drawer-link load the linked page's drawer panel in
     place, without leaving the page, and the Back button closes it again. */
  var drawer = null;
  var closingFromHistory = false;
  var drawerTicket = 0;
  var clearSelection = function () {
    doc.querySelectorAll('tr.is-selected').forEach(function (row) {
      row.classList.remove('is-selected');
      var b = row.querySelector('[data-drawer-link].btn-primary');
      if (b) { b.classList.remove('btn-primary'); b.classList.add('btn-secondary'); }
    });
  };
  var markSelected = function (link) {
    clearSelection();
    var row = link && link.closest('tr');
    if (!row) return;
    row.classList.add('is-selected');
    if (link.classList.contains('btn-secondary')) { link.classList.remove('btn-secondary'); link.classList.add('btn-primary'); }
  };
  var makeDrawer = function (title, iconName, closeUrl) {
    if (drawer) return drawer;
    drawer = buildModal(title, iconName, 'modal-drawer');
    drawer.closeUrl = closeUrl;
    drawer.dialog.addEventListener('close', function () {
      clearSelection();
      if (closingFromHistory) { closingFromHistory = false; return; }
      // Opened in place: step back to the list's own history entry.
      if (window.history.state && window.history.state.c1Drawer) { window.history.back(); return; }
      // Opened with the page (support.php?student=12): put back the plain address.
      if (drawer.closeUrl !== null && drawer.closeUrl !== undefined) {
        try { window.history.replaceState(null, '', drawer.closeUrl === '?' ? window.location.pathname : drawer.closeUrl); } catch (e) { /* ignore */ }
      }
    });
    return drawer;
  };
  var loadDrawer = function (href, push, link) {
    var ticket = ++drawerTicket;
    if (link) link.setAttribute('aria-busy', 'true');
    return window.fetch(href, { credentials: 'same-origin' }).then(function (response) {
      if (!response.ok) throw new Error('HTTP ' + response.status);
      return response.text();
    }).then(function (html) {
      if (ticket !== drawerTicket) return;
      var found = new window.DOMParser().parseFromString(html, 'text/html').querySelector('[data-dialog-drawer]');
      if (!found) throw new Error('No panel on that page');
      var block = doc.importNode(found, true);
      var d = makeDrawer(block.getAttribute('data-dialog-title') || '', block.getAttribute('data-dialog-icon') || 'info', block.getAttribute('data-dialog-close-url'));
      d.closeUrl = block.getAttribute('data-dialog-close-url');
      if (block.getAttribute('data-dialog-title')) d.title.textContent = block.getAttribute('data-dialog-title');
      block.classList.add('in-dialog');
      d.body.textContent = '';
      d.body.appendChild(block);
      enhanceAll(block);
      d.body.scrollTop = 0;
      if (push) window.history.pushState({ c1Drawer: true }, '', href);
      if (!d.dialog.open) openModal(d.dialog, false);
    }).catch(function () {
      window.location.href = href; // fall back to an ordinary page load
    }).then(function () {
      if (link) link.removeAttribute('aria-busy');
    });
  };
  var setupDrawerLinks = function () {
    if (typeof HTMLDialogElement === 'undefined' || !window.fetch || !window.DOMParser || !window.history.pushState) return;
    doc.addEventListener('click', function (event) {
      var link = event.target.closest('a[data-drawer-link]');
      if (!link || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
      event.preventDefault();
      markSelected(link);
      loadDrawer(link.href, true, link);
    });
    window.addEventListener('popstate', function (event) {
      if (!drawer) return;
      var wantsDrawer = event.state && event.state.c1Drawer;
      if (drawer.dialog.open && !wantsDrawer) {
        closingFromHistory = true;
        closeModal(drawer.dialog);
      } else if (!drawer.dialog.open && wantsDrawer) {
        var link = doc.querySelector('a[data-drawer-link][href="' + window.location.search.replace(/"/g, '') + '"]');
        markSelected(link);
        loadDrawer(window.location.href, false, null);
      }
    });
  };

  /** Blocks marked data-dialog="Label" move into a modal, opened from a button in the page heading. */
  var setupFormDialogs = function () {
    var blocks = doc.querySelectorAll('[data-dialog]');
    if (!blocks.length || typeof HTMLDialogElement === 'undefined') return;
    var header = doc.querySelector('.page-header');
    var actions = header && header.querySelector('.page-actions');
    if (header && !actions) {
      actions = make('div', 'page-actions');
      header.appendChild(actions);
    }
    blocks.forEach(function (block) {
      var label = block.getAttribute('data-dialog');
      var heading = block.querySelector('.card-header h2');
      var title = block.getAttribute('data-dialog-title') || (heading ? heading.textContent.trim() : label);
      var iconName = block.getAttribute('data-dialog-icon') || 'add';
      // data-dialog-drawer: a panel that slides in from the right edge instead of a centred box.
      var drawer = block.hasAttribute('data-dialog-drawer');
      var modal = drawer ? makeDrawer(title, iconName, block.getAttribute('data-dialog-close-url')) : buildModal(title, iconName);
      var parent = block.parentElement;
      block.classList.add('in-dialog');
      modal.body.appendChild(block);
      // Tidy up what the form leaves behind: an empty column goes, and a grid left with a
      // single column hands the full width to what remains.
      var grid = parent && parent.classList.contains('grid') ? parent : parent && parent.parentElement;
      if (parent && parent !== doc.body && !parent.children.length && grid && grid.classList.contains('grid')) parent.remove();
      if (grid && grid.classList.contains('grid') && grid.children.length === 1 && grid.parentElement) {
        var only = grid.firstElementChild;
        var plain = only.tagName === 'DIV' && (!only.className || only.className === 'stack') && !only.id;
        var moved = plain ? Array.prototype.slice.call(only.children) : [only];
        moved.forEach(function (node) { grid.parentElement.insertBefore(node, grid); });
        grid.remove();
      }
      // An empty data-dialog="" gets no button: the page opens it itself (data-dialog-open).
      if (label) {
        var trigger = make('button', 'btn ' + (block.hasAttribute('data-dialog-secondary') ? 'btn-ghost' : 'btn-primary'), { type: 'button', 'aria-haspopup': 'dialog' });
        trigger.appendChild(icon(iconName));
        trigger.appendChild(doc.createTextNode(' ' + label));
        trigger.addEventListener('click', function () { openModal(modal.dialog, !drawer); });
        if (actions) actions.appendChild(trigger);
      }
      // Reopen when the server sent the form back (editing, or a mistake to fix). Wait until the
      // page-to-page transition has finished: opening during it makes the sidebar flash.
      if (block.hasAttribute('data-dialog-open') || block.querySelector('.alert-danger')) {
        (window.CampusOneRevealed || Promise.resolve()).then(function () { openModal(modal.dialog, !drawer); });
      }
    });
  };

  /** A styled replacement for window.confirm(); resolves to true or false. */
  var confirmDialog = function (message, okLabel) {
    return new Promise(function (resolve) {
      var modal = buildModal('Please confirm', null, 'modal-confirm');
      modal.dialog.querySelector('.modal-head').remove();
      var badge = make('span', 'modal-icon');
      badge.appendChild(icon('warning'));
      var text = make('p', '', { id: nextId('confirm') });
      text.textContent = message;
      modal.dialog.setAttribute('aria-labelledby', text.id);
      modal.dialog.setAttribute('role', 'alertdialog');
      modal.body.appendChild(badge);
      modal.body.appendChild(text);
      var foot = make('div', 'modal-foot');
      var cancel = make('button', 'btn btn-ghost', { type: 'button' });
      cancel.textContent = 'Cancel';
      var ok = make('button', 'btn btn-danger-solid', { type: 'button' });
      ok.textContent = okLabel || 'Continue';
      foot.appendChild(cancel);
      foot.appendChild(ok);
      modal.dialog.appendChild(foot);
      var answer = false;
      cancel.addEventListener('click', function () { closeModal(modal.dialog); });
      ok.addEventListener('click', function () { answer = true; closeModal(modal.dialog); });
      modal.dialog.addEventListener('close', function () {
        modal.dialog.remove();
        resolve(answer);
      });
      if (!openModal(modal.dialog, false)) { modal.dialog.remove(); resolve(window.confirm(message)); return; }
      cancel.focus();
    });
  };

  /* --------------------------------------------------------------- Toasts
     Success and information messages slide in at the corner instead of pushing the page down. */
  var setupToasts = function () {
    var notes = doc.querySelectorAll('.flash-stack > .alert-success, .flash-stack > .alert-info');
    if (!notes.length) return;
    var stack = make('div', 'toast-stack', { 'aria-live': 'polite' });
    doc.body.appendChild(stack);
    notes.forEach(function (note) {
      var holder = note.parentElement;
      stack.appendChild(note);
      if (holder && !holder.children.length) holder.remove();
    });
  };

  /* --------------------------------------------------------------- Start */
  var enhanceAll = function (root) {
    root.querySelectorAll('select:not([data-native]):not(.c1-native)').forEach(function (select) {
      if (select.multiple) enhanceMulti(select);
      else enhanceSelect(select);
    });
    root.querySelectorAll('input[list]:not([data-native])').forEach(enhanceCombo);
    root.querySelectorAll('input[type="date"]:not([data-native]):not(.c1-native)').forEach(enhanceDate);
    root.querySelectorAll('input[type="time"]:not([data-native]):not(.c1-native)').forEach(enhanceTime);
  };
  setupToasts();
  setupFormDialogs();
  setupDrawerLinks();
  enhanceAll(doc);
  doc.querySelectorAll('.table-wrap > .table').forEach(enhanceTable);
  setupPageSearch();
  window.CampusOneForms = { enhance: enhanceAll, confirm: confirmDialog, openModal: openModal, closeModal: closeModal };
})();
