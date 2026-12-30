/*! NicheKit app.js - navigation guard, submit guard, shared helpers. */
(function () {
  'use strict';

  var NK = (window.NK = window.NK || {});
  var MIN_GAP = 450;      // ms: ignore a click on a DIFFERENT link right after the first one
  var FAILSAFE = 10000;   // ms: a lock can never outlive this, even if the navigation stalls

  /* ---------- helpers shared with page scripts ---------- */

  NK.debounce = function (fn, wait) {
    var t = 0;
    function d() {
      var self = this, args = arguments;
      clearTimeout(t);
      t = setTimeout(function () { fn.apply(self, args); }, wait);
    }
    d.cancel = function () { clearTimeout(t); };
    return d;
  };

  /** GET JSON with timeout + optional AbortSignal. Redirects to login on 401. */
  NK.getJSON = function (url, opts) {
    opts = opts || {};
    var ctrl = new AbortController();
    if (opts.signal) {
      if (opts.signal.aborted) { ctrl.abort(); }
      else { opts.signal.addEventListener('abort', function () { ctrl.abort(); }); }
    }
    var timer = setTimeout(function () { ctrl.abort(); }, opts.timeout || 8000);
    return fetch(url, {
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json' },
      signal: ctrl.signal
    }).then(function (res) {
      if (res.status === 401) { window.location.href = 'login'; throw new Error('unauthorized'); }
      if (!res.ok) { throw new Error('HTTP ' + res.status); }
      return res.json();
    }).finally(function () { clearTimeout(timer); });
  };

  NK.csrf = function () {
    var m = document.querySelector('meta[name="csrf-token"]');
    return m ? m.getAttribute('content') : '';
  };

  /* ---------- progress bar ---------- */

  var bar = document.getElementById('nk-progress');
  function progressOn() { if (bar) { bar.classList.add('is-active'); } }
  function progressOff() { if (bar) { bar.classList.remove('is-active'); } }

  /* ---------- navigation guard ---------- */

  var navUrl = null, navAt = 0, navTimer = 0;

  function navStart(url) {
    navUrl = url;
    navAt = Date.now();
    progressOn();
    clearTimeout(navTimer);
    navTimer = setTimeout(navReset, FAILSAFE);
  }

  function navReset() {
    navUrl = null;
    navAt = 0;
    clearTimeout(navTimer);
    progressOff();
  }

  document.addEventListener('click', function (e) {
    if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) { return; }
    var a = e.target && e.target.closest ? e.target.closest('a[href]') : null;
    if (!a) { return; }

    var target = a.getAttribute('target');
    if (target && target !== '_self') { return; }
    if (a.hasAttribute('download') || a.hasAttribute('data-no-lock')) { return; }

    var href = a.getAttribute('href');
    if (!href || href.charAt(0) === '#' || /^(javascript|mailto|tel):/i.test(href)) { return; }
    if (a.origin !== window.location.origin) { return; }
    if (a.pathname === window.location.pathname && a.search === window.location.search && a.hash) { return; }

    if (navUrl !== null && (a.href === navUrl || Date.now() - navAt < MIN_GAP)) {
      e.preventDefault();   // duplicate / accidental click: swallow it
      return;
    }
    navStart(a.href);
  }, false);

  /* ---------- form submit guard ---------- */

  var locked = [];

  function unlockForms() {
    for (var i = 0; i < locked.length; i++) {
      var f = locked[i].form, b = locked[i].buttons;
      f.__nkSubmitting = false;
      for (var j = 0; j < b.length; j++) {
        b[j].disabled = false;
        b[j].classList.remove('is-busy');
      }
    }
    locked = [];
  }

  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (!f || f.tagName !== 'FORM' || f.hasAttribute('data-no-lock')) { return; }
    if (e.defaultPrevented) { return; }          // a page handler rejected it (validation)
    if (f.__nkSubmitting) { e.preventDefault(); return; }

    f.__nkSubmitting = true;
    var buttons = f.querySelectorAll('button:not([type="button"]), input[type="submit"]');
    locked.push({ form: f, buttons: buttons });
    // Disable AFTER the browser has built the form data (next tick), or the value is lost.
    setTimeout(function () {
      for (var i = 0; i < buttons.length; i++) {
        buttons[i].disabled = true;
        buttons[i].classList.add('is-busy');
      }
    }, 0);
    progressOn();
    setTimeout(function () { unlockForms(); progressOff(); }, FAILSAFE);
  }, false);

  /* ---------- reset on back/forward cache restore and on every load ---------- */

  window.addEventListener('pageshow', function () { navReset(); unlockForms(); });
})();
