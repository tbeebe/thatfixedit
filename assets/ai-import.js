// Wait page for a document import: start the conversion once, then poll until it's done or failed.
(function () {
  var box = document.getElementById('ai-import-wait');
  if (!box) return;
  var done = false;
  function finish() { if (!done) { done = true; location.reload(); } }
  function check() {
    fetch(box.dataset.status, { credentials: 'same-origin', cache: 'no-store' })
      .then(function (r) { return r.ok ? r.json() : { status: 'failed' }; })
      .then(function (d) { if (d.status === 'done' || d.status === 'failed') finish(); })
      .catch(function () {});
  }
  var body = new URLSearchParams();
  body.set('csrf', box.dataset.csrf);
  // A proxy may cut this request off on long conversions; the server keeps going and polling picks it up.
  fetch(box.dataset.run, { method: 'POST', body: body, credentials: 'same-origin' }).then(check, check);
  var polls = 0;
  var timer = setInterval(function () {
    polls++;
    if (polls === 30) document.getElementById('ai-import-slow').hidden = false;
    if (done || polls > 200) { clearInterval(timer); return; }
    check();
  }, 3000);
})();
