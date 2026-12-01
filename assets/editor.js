(function () {
  'use strict';
  var list = document.getElementById('turns');
  if (!list) return;

  function template(role) {
    var first = list.querySelector('.turn-edit');
    var node = first.cloneNode(true);
    node.querySelector('textarea').value = '';
    node.querySelector('select').value = role;
    return node;
  }

  function add(role) {
    var node = template(role);
    list.appendChild(node);
    node.querySelector('textarea').focus();
  }

  document.getElementById('add-user').addEventListener('click', function () { add('user'); });
  document.getElementById('add-claude').addEventListener('click', function () { add('assistant'); });

  list.addEventListener('click', function (ev) {
    var btn = ev.target.closest('button');
    if (!btn) return;
    var turn = btn.closest('.turn-edit');
    if (btn.classList.contains('js-remove')) {
      if (list.querySelectorAll('.turn-edit').length <= 1) {
        turn.querySelector('textarea').value = '';
        return;
      }
      if (turn.querySelector('textarea').value.trim() !== '' && !window.confirm('Remove this message?')) return;
      turn.remove();
    } else if (btn.classList.contains('js-up') && turn.previousElementSibling) {
      list.insertBefore(turn, turn.previousElementSibling);
    } else if (btn.classList.contains('js-down') && turn.nextElementSibling) {
      list.insertBefore(turn.nextElementSibling, turn);
    }
  });

  // Auto-grow textareas
  function grow(t) {
    if (t.offsetParent === null) return; // hidden: measure when it's shown
    t.style.height = 'auto'; t.style.height = Math.min(t.scrollHeight + 4, 900) + 'px';
  }
  function growAll() { Array.prototype.forEach.call(document.querySelectorAll('.editor textarea'), grow); }
  document.addEventListener('input', function (ev) { if (ev.target.tagName === 'TEXTAREA') grow(ev.target); });
  document.addEventListener('tfi:kind', growAll);
  growAll();

  // Warn before leaving with unsaved changes
  var form = document.getElementById('fix-form'), dirty = false;
  // Picking the entry type isn't a change worth warning about; typing is.
  form.addEventListener('input', function (ev) { if (ev.target.name !== 'kind') dirty = true; });
  form.addEventListener('submit', function () { dirty = false; });
  window.addEventListener('beforeunload', function (ev) { if (dirty) { ev.preventDefault(); ev.returnValue = ''; } });

  // The document-import form replaces the editor's contents: ask in plain words if something was typed,
  // instead of the browser's generic "leave page?" prompt.
  var importForm = document.getElementById('ai-import-form');
  if (importForm) {
    importForm.addEventListener('submit', function (ev) {
      var typed = Array.prototype.some.call(form.querySelectorAll('input[type="text"], input:not([type]), textarea'), function (el) {
        return el.name !== 'ai_used' && el.value.trim() !== '';
      });
      if (dirty && typed && !window.confirm('Converting this document will replace what you\'ve entered in the form below. Continue?')) {
        ev.preventDefault();
        return;
      }
      dirty = false;
    });
  }
})();

// Conversation / script / article: show the fields and labels that apply (data-kind="chat script" = either)
(function () {
  'use strict';
  var radios = document.querySelectorAll('input[name="kind"]');
  if (!radios.length) return;
  function sync() {
    var kind = document.querySelector('input[name="kind"]:checked').value;
    Array.prototype.forEach.call(document.querySelectorAll('[data-kind]'), function (el) {
      el.hidden = el.getAttribute('data-kind').split(' ').indexOf(kind) < 0;
    });
    document.dispatchEvent(new Event('tfi:kind'));
  }
  Array.prototype.forEach.call(radios, function (r) { r.addEventListener('change', sync); });
  sync();
})();

// "I've reviewed these" -> show a Publish button right beside it
(function () {
  'use strict';
  var ack = document.getElementById('ack-sensitive');
  var btn = document.getElementById('ack-publish');
  if (!ack || !btn) return;
  function sync() { btn.hidden = !ack.checked; }
  ack.addEventListener('change', sync);
  sync();
  btn.addEventListener('click', function () {
    var pub = document.querySelector('input[name="status"][value="published"]');
    if (pub) pub.checked = true;   // make sure this saves as live, whatever the radio below says
  });
})();

// Article templates: fill the article with the chosen structure; title and summary get a hint (placeholder).
(function () {
  'use strict';
  var pick = document.getElementById('template-pick');
  if (!pick) return;
  var tpls = JSON.parse(pick.getAttribute('data-templates') || '{}');
  var body = document.querySelector('textarea[name="article"]');
  var title = document.querySelector('input[name="title"]');
  var summary = document.querySelector('textarea[name="summary"]');
  var defaults = { title: title.placeholder, summary: summary.placeholder, body: body.placeholder };
  var last = '';
  pick.addEventListener('change', function () {
    var t = tpls[pick.value];
    var current = body.value.trim();
    var lastBody = last && tpls[last] ? tpls[last].body.trim() : '';
    if (current !== '' && current !== lastBody && !window.confirm('Replace what you\'ve written in the article with the template?')) {
      pick.value = last;
      return;
    }
    body.value = t ? t.body : '';
    title.placeholder = t && t.title ? t.title : defaults.title;
    summary.placeholder = t && t.summary ? t.summary : defaults.summary;
    last = pick.value;
    body.dispatchEvent(new Event('input', { bubbles: true }));
  });
})();

// New fixes: while the title is typed, show similar existing fixes (avoid duplicates).
(function () {
  'use strict';
  var box = document.getElementById('similar-fixes');
  var title = document.querySelector('input[name="title"]');
  if (!box || !title || !window.fetch) return;
  var timer = null, last = '';
  function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
  title.addEventListener('input', function () {
    clearTimeout(timer);
    timer = setTimeout(function () {
      var q = title.value.trim();
      if (q.length < 12 || q === last) { if (q.length < 12) box.hidden = true; return; }
      last = q;
      fetch('/api/public/fixes?limit=5&q=' + encodeURIComponent(q), { credentials: 'same-origin' })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (d) {
          if (!d || !d.fixes || !d.fixes.length || title.value.trim() !== q) { box.hidden = true; return; }
          box.innerHTML = '<strong>Similar fixes already here.</strong> If one covers it, add to it (or confirm it worked) instead of posting a duplicate:<ul>'
            + d.fixes.map(function (f) {
              return '<li><a href="' + esc(f.url) + '" target="_blank" rel="noopener">' + esc(f.title) + '</a>'
                + (f.worked_count ? ' <span class="worked-badge">✓ ' + f.worked_count + '</span>' : '') + '</li>';
            }).join('') + '</ul>';
          box.hidden = false;
        })
        .catch(function () {});
    }, 800);
  });
})();
