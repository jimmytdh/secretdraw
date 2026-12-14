// Secret Draw UI behaviour. No inline scripts/handlers anywhere (CSP: script-src 'self').
(function () {
  'use strict';
  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* ----- dialogs ----- */
  function closeDialog(d, value) {
    if (!d.open) return;
    if (value !== undefined) d.returnValue = value;
    if (reduce) { d.close(); return; }
    d.classList.add('is-closing');
    var done = function () { d.classList.remove('is-closing'); d.close(); };
    d.addEventListener('animationend', done, { once: true });
    setTimeout(function () { if (d.classList.contains('is-closing')) done(); }, 300);
  }
  function openDialog(d) { if (d && !d.open) d.showModal(); }

  document.addEventListener('click', function (e) {
    var opener = e.target.closest('[data-dialog-open]');
    if (opener) { e.preventDefault(); openDialog(document.getElementById(opener.dataset.dialogOpen)); return; }
    var closer = e.target.closest('[data-dialog-close]');
    if (closer) { e.preventDefault(); closeDialog(closer.closest('dialog')); return; }
    if (e.target.tagName === 'DIALOG') closeDialog(e.target); // click on the backdrop
  });
  document.addEventListener('cancel', function (e) { // Esc key: animate out instead of vanishing
    if (e.target.tagName === 'DIALOG' && !reduce) { e.preventDefault(); closeDialog(e.target); }
  }, true);

  // Dialogs rendered with the `open` attribute (no-JS fallback) become real modals.
  document.querySelectorAll('dialog[data-autoopen]').forEach(function (d) {
    d.removeAttribute('open'); d.showModal();
    var f = d.querySelector('input:not([type=hidden]),textarea'); if (f) f.focus();
  });

  /* ----- confirmation dialog replaces window.confirm ----- */
  var confirmDlg = document.getElementById('confirm-dialog');
  function ask(opts) {
    return new Promise(function (resolve) {
      confirmDlg.querySelector('[data-c=title]').textContent = opts.title;
      confirmDlg.querySelector('[data-c=message]').textContent = opts.message;
      var ok = confirmDlg.querySelector('[data-c=ok]');
      ok.textContent = opts.ok;
      ok.className = 'btn ' + (opts.danger ? 'btn-accent' : '');
      confirmDlg.querySelector('[data-c=icon]').className = 'dialog-icon' + (opts.danger ? ' danger' : '');
      confirmDlg.addEventListener('close', function () { resolve(confirmDlg.returnValue === 'ok'); }, { once: true });
      confirmDlg.returnValue = '';
      confirmDlg.showModal();
      ok.focus();
    });
  }
  if (confirmDlg) {
    confirmDlg.querySelectorAll('button[value]').forEach(function (b) {
      b.addEventListener('click', function (e) { e.preventDefault(); closeDialog(confirmDlg, b.value); });
    });
    document.addEventListener('submit', function (e) {
      var f = e.target;
      if (!f.dataset || !f.dataset.confirm || f.dataset.confirmed) return;
      e.preventDefault();
      ask({
        title: f.dataset.confirmTitle || 'Are you sure?',
        message: f.dataset.confirm,
        ok: f.dataset.confirmOk || 'Confirm',
        danger: 'confirmDanger' in f.dataset
      }).then(function (yes) { if (yes) { f.dataset.confirmed = '1'; f.submit(); } });
    });
  }

  /* ----- live search: hide non-matching participant rows as you type ----- */
  document.querySelectorAll('[data-live-filter]').forEach(function (inp) {
    inp.addEventListener('keyup', function () {
      var q = inp.value.trim().toLowerCase();
      document.querySelectorAll('tr[data-q]').forEach(function (r) { r.hidden = r.dataset.q.indexOf(q) < 0; });
    });
  });

  /* ----- copy to clipboard ----- */
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-copy]');
    if (!b) return;
    var input = document.querySelector(b.dataset.copy);
    input.select();
    var done = function () { var t = b.textContent; b.textContent = 'Copied'; setTimeout(function () { b.textContent = t; }, 1800); };
    if (navigator.clipboard) navigator.clipboard.writeText(input.value).then(done, function () { document.execCommand('copy'); done(); });
    else { document.execCommand('copy'); done(); }
  });

  /* ----- success flashes fade away; errors stay ----- */
  document.querySelectorAll('.flash[data-autodismiss]').forEach(function (f) {
    setTimeout(function () { f.classList.add('is-leaving'); setTimeout(function () { f.remove(); }, 450); }, 6000);
  });

  /* ----- participant page: shake the tag, then submit; confetti after the flip ----- */
  var reveal = document.querySelector('form[data-reveal]');
  if (reveal) {
    reveal.addEventListener('submit', function (e) {
      if (reveal.dataset.go) return;
      e.preventDefault();
      reveal.querySelector('button').disabled = true;
      document.body.classList.add('opening');
      setTimeout(function () { reveal.dataset.go = '1'; reveal.submit(); }, reduce ? 0 : 520);
    });
  }
  var celebrate = document.querySelector('[data-celebrate]');
  if (celebrate && !reduce) {
    var colors = ['#C2255C', '#D4A72C', '#F6EFE0', '#7FB7FF', '#1B7A58'];
    setTimeout(function () {
      for (var i = 0; i < 46; i++) {
        var s = document.createElement('span');
        s.className = 'confetti';
        s.style.left = (Math.random() * 100) + 'vw';
        s.style.background = colors[i % colors.length];
        s.style.setProperty('--dx', (Math.random() * 160 - 80) + 'px');
        s.style.setProperty('--rot', (Math.random() * 900 - 450) + 'deg');
        s.style.animationDuration = (2.4 + Math.random() * 2) + 's';
        s.style.animationDelay = (Math.random() * 0.5) + 's';
        document.body.appendChild(s);
        setTimeout(function (el) { el.remove(); }.bind(null, s), 5500);
      }
    }, 1900);
  }
})();
