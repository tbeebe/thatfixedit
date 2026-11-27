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
  function grow(t) { t.style.height = 'auto'; t.style.height = Math.min(t.scrollHeight + 4, 900) + 'px'; }
  document.addEventListener('input', function (ev) { if (ev.target.tagName === 'TEXTAREA') grow(ev.target); });
  Array.prototype.forEach.call(document.querySelectorAll('.editor textarea'), grow);

  // Warn before leaving with unsaved changes
  var form = document.getElementById('fix-form'), dirty = false;
  form.addEventListener('input', function () { dirty = true; });
  form.addEventListener('submit', function () { dirty = false; });
  window.addEventListener('beforeunload', function (ev) { if (dirty) { ev.preventDefault(); ev.returnValue = ''; } });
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
