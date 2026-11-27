(function () {
  'use strict';
  document.addEventListener('submit', function (ev) {
    var f = ev.target;
    if (f.classList && f.classList.contains('js-confirm') && !window.confirm(f.getAttribute('data-confirm') || 'Are you sure?')) {
      ev.preventDefault();
    }
  });
  // Copy buttons on code blocks
  Array.prototype.forEach.call(document.querySelectorAll('.prose .code'), function (box) {
    if (!navigator.clipboard) return;
    var b = document.createElement('button');
    b.type = 'button'; b.className = 'copy-btn'; b.textContent = 'Copy';
    b.addEventListener('click', function () {
      navigator.clipboard.writeText(box.querySelector('code').textContent).then(function () {
        b.textContent = 'Copied'; setTimeout(function () { b.textContent = 'Copy'; }, 1500);
      });
    });
    box.appendChild(b);
  });
})();
