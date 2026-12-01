(function () {
  'use strict';
  document.addEventListener('submit', function (ev) {
    var f = ev.target, b = ev.submitter;
    if (f.classList && f.classList.contains('js-confirm') && !window.confirm(f.getAttribute('data-confirm') || 'Are you sure?')) {
      ev.preventDefault();
    } else if (b && b.hasAttribute('data-confirm') && !window.confirm(b.getAttribute('data-confirm'))) {
      ev.preventDefault();
    }
  });
  // Copy buttons on code blocks
  Array.prototype.forEach.call(document.querySelectorAll('.prose .code'), function (box) {
    if (!navigator.clipboard) return;
    var b = document.createElement('button');
    var tools = box.querySelector('.code-tools');
    b.type = 'button'; b.className = tools ? 'code-btn' : 'copy-btn'; b.textContent = 'Copy';
    b.addEventListener('click', function () {
      navigator.clipboard.writeText(box.querySelector('code').textContent).then(function () {
        b.textContent = 'Copied'; setTimeout(function () { b.textContent = 'Copy'; }, 1500);
      });
    });
    if (tools) { tools.insertBefore(b, tools.firstChild); } else { box.appendChild(b); }
  });
})();
(function () {
  'use strict';
  Array.prototype.forEach.call(document.querySelectorAll('.js-copy'), function (b) {
    b.addEventListener('click', function () {
      var el = document.getElementById(b.getAttribute('data-copy-target'));
      if (!el || !navigator.clipboard) return;
      navigator.clipboard.writeText(el.textContent.trim()).then(function () {
        var t = b.textContent; b.textContent = 'Copied'; setTimeout(function () { b.textContent = t; }, 1500);
      });
    });
  });
})();

// Fill-in placeholders: {{name}} in a code block becomes a box to fill in; the block (and Copy) use the
// values. Values are shared by every block on the page and remembered in this browser.
(function () {
  'use strict';
  var RE = /\{\{\s*([A-Za-z][A-Za-z0-9_.-]{0,40})\s*\}\}/g;
  var codes = [];
  var values = {};
  function load(name) { try { return localStorage.getItem('tfi-ph-' + name) || ''; } catch (e) { return ''; } }
  function save(name, v) { try { if (v) { localStorage.setItem('tfi-ph-' + name, v); } else { localStorage.removeItem('tfi-ph-' + name); } } catch (e) {} }
  function render() {
    codes.forEach(function (c) {
      c.textContent = c.getAttribute('data-tpl').replace(RE, function (m, n) { return values[n] ? values[n] : m; });
    });
    Array.prototype.forEach.call(document.querySelectorAll('.ph-input'), function (i) {
      if (document.activeElement !== i && i.value !== (values[i.name] || '')) i.value = values[i.name] || '';
    });
  }
  Array.prototype.forEach.call(document.querySelectorAll('.prose .code code'), function (code) {
    var text = code.textContent, names = [], m;
    RE.lastIndex = 0;
    while ((m = RE.exec(text)) !== null) { if (names.indexOf(m[1]) < 0) names.push(m[1]); }
    if (!names.length) return;
    code.setAttribute('data-tpl', text);
    codes.push(code);
    var panel = document.createElement('div');
    panel.className = 'ph-panel';
    var title = document.createElement('span');
    title.className = 'ph-title';
    title.textContent = 'Fill in:';
    panel.appendChild(title);
    names.forEach(function (n) {
      if (!(n in values)) values[n] = load(n);
      var label = document.createElement('label');
      var span = document.createElement('span');
      span.textContent = n; span.title = n;
      var input = document.createElement('input');
      input.type = 'text'; input.className = 'ph-input'; input.name = n; input.value = values[n]; input.spellcheck = false;
      input.autocomplete = 'off'; input.placeholder = n;
      input.addEventListener('input', function () { values[n] = input.value.trim(); save(n, values[n]); render(); });
      label.appendChild(span); label.appendChild(input);
      panel.appendChild(label);
    });
    var note = document.createElement('span');
    note.className = 'ph-note';
    note.textContent = 'Copy uses these values; downloads keep the {{placeholders}}.';
    panel.appendChild(note);
    var box = code.closest('.code');
    box.parentNode.insertBefore(panel, box);
  });
  if (codes.length) render();
})();

// Show a form section only when another field has a given value: data-show-if="name=value".
(function () {
  'use strict';
  var deps = document.querySelectorAll('[data-show-if]');
  if (!deps.length) return;
  function sync() {
    Array.prototype.forEach.call(deps, function (el) {
      var parts = el.getAttribute('data-show-if').split('='), field = parts[0], want = parts[1];
      var checked = document.querySelector('[name="' + field + '"]:checked');
      var input = checked || document.querySelector('[name="' + field + '"]');
      el.hidden = !input || input.value !== want;
    });
  }
  document.addEventListener('change', sync);
  sync();
})();
