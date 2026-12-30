/*! NicheKit POS screen. Requires app.js (NK.debounce, NK.getJSON). */
(function () {
  'use strict';

  var STORE_KEY = 'nk_pos_v1';
  var DEBOUNCE_MS = 250;
  var CACHE_TTL = 15000;     // ms; stock changes, so keep this short
  var CACHE_MAX = 30;

  var $ = function (id) { return document.getElementById(id); };
  var root = $('posRoot');
  if (!root) { return; }

  var els = {
    phone: $('phoneLookup'), lookupBtn: $('lookupBtn'), clientResult: $('clientResult'),
    search: $('productSearch'), results: $('productResults'),
    cartItems: $('cartItems'), cartCount: $('cartCount'),
    subTotal: $('cartSubTotal'), total: $('cartTotal'),
    form: $('checkoutForm'), clientId: $('checkoutClientId'),
    cartData: $('checkoutCartData'), idem: $('checkoutIdem')
  };

  /* ---------- tiny safe DOM builder: text always goes through textContent ---------- */

  function el(tag, cls, text) {
    var n = document.createElement(tag);
    if (cls) { n.className = cls; }
    if (text !== undefined && text !== null) { n.textContent = text; }
    return n;
  }
  function icon(cls) { return el('i', cls); }
  function money(n) { return '$' + Number(n).toFixed(2); }

  function emptyState(iconCls, text, small) {
    var wrap = el('div', 'h-full flex flex-col items-center justify-center text-slate-400');
    wrap.appendChild(icon(iconCls + ' text-5xl mb-2 text-slate-300'));
    wrap.appendChild(el('p', 'font-medium' + (small ? ' text-sm' : ''), text));
    return wrap;
  }
  function note(text) { return el('div', 'p-4 text-center text-slate-500 text-sm', text); }
  function clear(node) { while (node.firstChild) { node.removeChild(node.firstChild); } }

  /* ---------- cart state (persisted per tab so an accidental navigation never loses it) ---------- */

  var cart = [];
  var idemKey = '';

  function newKey() {
    if (window.crypto && crypto.randomUUID) { return crypto.randomUUID(); }
    var a = new Uint8Array(16);
    (window.crypto || window.msCrypto).getRandomValues(a);
    return Array.prototype.map.call(a, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
  }

  function save() {
    try { sessionStorage.setItem(STORE_KEY, JSON.stringify({ cart: cart, key: idemKey, client: selected })); } catch (e) { /* private mode */ }
  }

  var selected = null; // {id, name}

  function load() {
    try {
      var raw = sessionStorage.getItem(STORE_KEY);
      if (!raw) { return; }
      var s = JSON.parse(raw);
      if (s && Array.isArray(s.cart)) {
        cart = s.cart.filter(function (i) {
          return i && Number.isInteger(i.id) && Number.isInteger(i.qty) && i.qty > 0 &&
                 typeof i.name === 'string' && isFinite(i.price) && Number.isInteger(i.maxStock);
        });
      }
      if (typeof s.key === 'string' && /^[A-Za-z0-9-]{16,64}$/.test(s.key)) { idemKey = s.key; }
      if (s && s.client && Number.isInteger(s.client.id) && typeof s.client.name === 'string') { selected = s.client; }
    } catch (e) { /* ignore corrupt storage */ }
  }

  function resetAfterSale() {
    cart = [];
    selected = null;
    idemKey = newKey();
    try { sessionStorage.removeItem(STORE_KEY); } catch (e) { /* ignore */ }
  }

  /* ---------- customer lookup ---------- */

  function showClient() {
    clear(els.clientResult);
    if (selected) {
      els.clientId.value = String(selected.id);
      var box = el('div', 'bg-emerald-50 text-emerald-800 px-4 py-3 rounded-lg border border-emerald-200 flex items-center gap-2');
      box.appendChild(icon('ph-fill ph-check-circle'));
      var b = el('b', null, selected.name);
      box.appendChild(b);
      box.appendChild(document.createTextNode(' attached to sale.'));
      els.clientResult.appendChild(box);
    } else {
      els.clientId.value = '';
    }
  }

  var lookupCtrl = null;
  function lookupClient() {
    var phone = els.phone.value.trim();
    if (phone.length < 3) { return; }
    if (lookupCtrl) { lookupCtrl.abort(); }
    lookupCtrl = new AbortController();
    var mine = lookupCtrl;
    els.lookupBtn.disabled = true;

    NK.getJSON('api.php?action=lookup_client&phone=' + encodeURIComponent(phone), { signal: mine.signal })
      .then(function (data) {
        if (mine !== lookupCtrl) { return; }
        if (data.status === 'found' && data.client) {
          selected = { id: Number(data.client.id), name: String(data.client.name) };
          showClient();
        } else {
          selected = null;
          showClient();
          var box = el('div', 'bg-slate-100 text-slate-600 px-4 py-3 rounded-lg border border-slate-200 flex items-center gap-2');
          box.appendChild(icon('ph-fill ph-info'));
          box.appendChild(document.createTextNode(' Customer not found. Proceeding as guest.'));
          els.clientResult.appendChild(box);
        }
        save();
      })
      .catch(function (err) {
        if (mine !== lookupCtrl || (err && err.name === 'AbortError' && mine.signal.aborted)) { return; }
        clear(els.clientResult);
        els.clientResult.appendChild(el('div', 'text-red-600 text-sm', 'Lookup failed. Please try again.'));
      })
      .finally(function () { if (mine === lookupCtrl) { els.lookupBtn.disabled = false; } });
  }

  /* ---------- product search: debounced, cancellable, cached ---------- */

  var searchCtrl = null, searchSeq = 0, lastResults = {};
  var cache = new Map();

  function hint() {
    clear(els.results);
    els.results.appendChild(emptyState('ph-duotone ph-package', 'Start typing to find products'));
  }

  function renderResults(list, autoAddSingle) {
    clear(els.results);
    lastResults = {};
    if (!list.length) { els.results.appendChild(note('No products found.')); return; }

    list.forEach(function (p) {
      lastResults[p.id] = p;
      var row = el('div', 'flex justify-between items-center p-4 border border-slate-200 rounded-xl hover:border-primary hover:shadow-md bg-white cursor-pointer transition-all group');
      row.setAttribute('data-pid', String(p.id));

      var left = el('div', 'flex items-center gap-3');
      var ic = el('div', 'w-10 h-10 bg-slate-100 rounded-lg flex items-center justify-center text-slate-400 group-hover:bg-indigo-50 group-hover:text-primary transition-colors');
      ic.appendChild(icon('ph-fill ph-package text-xl'));
      left.appendChild(ic);

      var info = el('div');
      info.appendChild(el('div', 'font-bold text-slate-800', p.name));
      var stock = el('div', 'text-xs font-medium text-slate-500 mt-0.5');
      stock.appendChild(icon('ph ph-stack'));
      stock.appendChild(document.createTextNode(' Stock: '));
      stock.appendChild(el('span', p.stock <= 5 ? 'text-red-500' : 'text-emerald-600', String(p.stock)));
      info.appendChild(stock);
      left.appendChild(info);

      row.appendChild(left);
      row.appendChild(el('div', 'font-black text-lg text-slate-900', money(p.price)));
      els.results.appendChild(row);
    });

    if (autoAddSingle && list.length === 1) { addToCart(list[0]); }
  }

  function runSearch(autoAddSingle) {
    var q = els.search.value.trim();
    if (q.length < 2) { if (searchCtrl) { searchCtrl.abort(); } hint(); return; }

    var key = q.toLowerCase();
    var hit = cache.get(key);
    if (hit && Date.now() - hit.t < CACHE_TTL) { renderResults(hit.data, autoAddSingle); return; }

    if (searchCtrl) { searchCtrl.abort(); }   // cancel the superseded request
    searchCtrl = new AbortController();
    var mySeq = ++searchSeq;

    NK.getJSON('api.php?action=search_products&q=' + encodeURIComponent(q), { signal: searchCtrl.signal })
      .then(function (data) {
        if (mySeq !== searchSeq) { return; }  // stale response
        var list = Array.isArray(data) ? data : [];
        if (cache.size >= CACHE_MAX) { cache.delete(cache.keys().next().value); }
        cache.set(key, { t: Date.now(), data: list });
        renderResults(list, autoAddSingle);
      })
      .catch(function (err) {
        if (mySeq !== searchSeq) { return; }  // superseded or navigated away
        clear(els.results);
        els.results.appendChild(note(err && err.name === 'AbortError' ? 'Search timed out. Try again.' : 'Search failed. Try again.'));
      });
  }

  /* ---------- cart ---------- */

  function addToCart(p) {
    var existing = null;
    for (var i = 0; i < cart.length; i++) { if (cart[i].id === p.id) { existing = cart[i]; break; } }
    if (existing) {
      if (existing.qty < p.stock) { existing.qty++; existing.maxStock = p.stock; }
      else { alert('Insufficient stock!'); }
    } else if (p.stock > 0) {
      cart.push({ id: p.id, name: p.name, price: Number(p.price), qty: 1, maxStock: p.stock });
    } else {
      alert('Out of stock!');
    }
    els.search.value = '';
    cache.clear();      // stock figures just changed in our head
    hint();
    renderCart();
    els.search.focus();
  }

  function changeQty(id, delta) {
    var item = null;
    for (var i = 0; i < cart.length; i++) { if (cart[i].id === id) { item = cart[i]; break; } }
    if (!item) { return; }
    if (item.qty + delta > item.maxStock) { alert('Insufficient stock!'); return; }
    item.qty += delta;
    if (item.qty <= 0) { cart = cart.filter(function (c) { return c.id !== id; }); }
    renderCart();
  }

  function renderCart() {
    clear(els.cartItems);
    if (!cart.length) {
      els.cartItems.appendChild(emptyState('ph-duotone ph-shopping-bag', 'Your cart is empty', true));
      els.total.textContent = els.subTotal.textContent = '$0.00';
      els.cartCount.textContent = '0 Items';
      els.cartData.value = '[]';
      save();
      return;
    }

    var cents = 0, units = 0;
    cart.forEach(function (item) {
      cents += Math.round(item.price * 100) * item.qty;
      units += item.qty;

      var row = el('div', 'flex justify-between items-start pb-4 border-b border-slate-100 last:border-0');
      var left = el('div', 'flex-1 pr-3');
      left.appendChild(el('div', 'font-bold text-slate-800 text-sm mb-1 line-clamp-2', item.name));
      left.appendChild(el('div', 'text-primary font-black', money(item.price)));
      row.appendChild(left);

      var ctl = el('div', 'flex items-center bg-slate-100 border border-slate-200 rounded-lg p-1 shadow-inner');
      var minus = el('button', 'w-8 h-8 flex items-center justify-center bg-white rounded shadow-sm text-slate-600 hover:text-red-600 transition-colors');
      minus.type = 'button';
      minus.setAttribute('data-act', 'dec');
      minus.setAttribute('data-id', String(item.id));
      minus.setAttribute('aria-label', item.qty === 1 ? 'Remove item' : 'Decrease quantity');
      minus.appendChild(icon(item.qty === 1 ? 'ph-bold ph-trash' : 'ph-bold ph-minus'));
      var plus = el('button', 'w-8 h-8 flex items-center justify-center bg-white rounded shadow-sm text-slate-600 hover:text-primary transition-colors');
      plus.type = 'button';
      plus.setAttribute('data-act', 'inc');
      plus.setAttribute('data-id', String(item.id));
      plus.setAttribute('aria-label', 'Increase quantity');
      plus.appendChild(icon('ph-bold ph-plus'));
      ctl.appendChild(minus);
      ctl.appendChild(el('span', 'font-bold text-slate-800 w-8 text-center', String(item.qty)));
      ctl.appendChild(plus);
      row.appendChild(ctl);
      els.cartItems.appendChild(row);
    });

    var t = money(cents / 100);
    els.total.textContent = els.subTotal.textContent = t;
    els.cartCount.textContent = units + (units === 1 ? ' Item' : ' Items');
    els.cartData.value = JSON.stringify(cart.map(function (c) { return { id: c.id, qty: c.qty }; }));
    save();
  }

  /* ---------- wiring (event delegation, no inline handlers) ---------- */

  var debouncedSearch = NK.debounce(function () { runSearch(false); }, DEBOUNCE_MS);

  els.search.addEventListener('input', debouncedSearch);
  els.search.addEventListener('keydown', function (e) {
    if (e.key === 'Enter') {          // barcode scanners finish with Enter
      e.preventDefault();
      debouncedSearch.cancel();
      runSearch(true);
    }
  });

  els.results.addEventListener('click', function (e) {
    var row = e.target.closest('[data-pid]');
    if (!row) { return; }
    var p = lastResults[row.getAttribute('data-pid')];
    if (p) { addToCart(p); }
  });

  els.cartItems.addEventListener('click', function (e) {
    var b = e.target.closest('button[data-act]');
    if (!b) { return; }
    changeQty(Number(b.getAttribute('data-id')), b.getAttribute('data-act') === 'inc' ? 1 : -1);
  });

  els.lookupBtn.addEventListener('click', lookupClient);
  els.phone.addEventListener('keydown', function (e) {
    if (e.key === 'Enter') { e.preventDefault(); lookupClient(); }
  });

  // Native submit: the global guard in app.js then disables the button and blocks a second submit.
  els.form.addEventListener('submit', function (e) {
    if (!cart.length) {
      e.preventDefault();
      alert('Add products to the cart before checking out.');
      return;
    }
    els.cartData.value = JSON.stringify(cart.map(function (c) { return { id: c.id, qty: c.qty }; }));
    els.idem.value = idemKey;
    save();
  });

  /* ---------- init ---------- */

  load();
  if (root.getAttribute('data-sale-done') === '1') {                      // server confirmed the sale
    resetAfterSale();
    try { history.replaceState(null, '', 'sales'); } catch (e) { /* ignore */ }  // a refresh must not re-clear a new cart
  }
  if (!idemKey) { idemKey = newKey(); }
  els.idem.value = idemKey;
  showClient();
  hint();
  renderCart();
})();
