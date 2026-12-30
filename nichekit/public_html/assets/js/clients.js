/*! NicheKit customers screen: purchase history is fetched on demand (replaces one query PER customer). */
(function () {
  'use strict';

  var state = {};   // id -> 'loading' | 'done'

  function chip(item) {
    var span = document.createElement('span');
    span.className = 'bg-white border border-slate-200 px-3 py-1 rounded-md text-xs shadow-xs';
    var b = document.createElement('b');
    b.textContent = item.product;
    span.appendChild(b);
    span.appendChild(document.createTextNode(' (' + item.qty + 'x) - $' + item.total + ' '));
    var d = document.createElement('span');
    d.className = 'text-slate-400 text-[10px]';
    d.textContent = item.date;
    span.appendChild(d);
    return span;
  }

  function message(body, text, cls) {
    body.textContent = '';
    var p = document.createElement('div');
    p.className = cls;
    p.textContent = text;
    body.appendChild(p);
  }

  function loadHistory(id, body) {
    if (state[id]) { return; }
    state[id] = 'loading';
    message(body, 'Loading...', 'text-slate-400 text-xs italic');

    NK.getJSON('api.php?action=client_history&id=' + encodeURIComponent(id))
      .then(function (data) {
        var items = (data && data.items) || [];
        if (!items.length) {
          message(body, 'No product records found for past sales.', 'text-slate-400 text-xs italic');
        } else {
          body.textContent = '';
          var wrap = document.createElement('div');
          wrap.className = 'flex flex-wrap gap-2';
          items.forEach(function (it) { wrap.appendChild(chip(it)); });
          body.appendChild(wrap);
        }
        state[id] = 'done';
      })
      .catch(function () {
        message(body, 'Could not load history. Close and reopen to retry.', 'text-red-600 text-xs');
        state[id] = null;   // allow retry
      });
  }

  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-history-toggle]');
    if (!btn) { return; }
    var id = btn.getAttribute('data-history-toggle');
    var row = document.getElementById('history-' + id);
    if (!row) { return; }
    var nowHidden = row.classList.toggle('hidden');
    if (!nowHidden) { loadHistory(id, row.querySelector('[data-history-body]')); }
  });
})();
