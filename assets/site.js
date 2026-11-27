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
