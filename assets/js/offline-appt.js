/* Appointment form, offline-aware. Every request is saved on the device first, then sent.
   If there is no internet, it waits here (up to 3 days) and is sent when the connection returns.
   Messages come from the page (data-msgs), phone number from data-phone / data-tel. */
(function () {
  'use strict';
  var box = document.getElementById('offline-status');
  var form = document.querySelector('form[data-lead]');
  if (!box || !form || !window.JebuOutbox) { return; }

  var O = window.JebuOutbox;
  var MSG = {};
  try { MSG = JSON.parse(box.getAttribute('data-msgs') || '{}'); } catch (e) { MSG = {}; }
  var PHONE = box.getAttribute('data-phone') || '';
  var TEL = box.getAttribute('data-tel') || '#';
  var seenThisVisit = {};

  function fill(msg, count) {
    return String(msg || '').replace('{phone}', PHONE).replace('{count}', String(count || 0));
  }

  function show(msg, cls, count, withCall) {
    box.hidden = false;
    box.className = 'alert ' + cls;
    box.textContent = '';
    var p = document.createElement('p');
    p.textContent = fill(msg, count);
    box.appendChild(p);
    if (withCall && PHONE) {
      var a = document.createElement('a');
      a.className = 'btn btn-outline';
      a.href = TEL;
      a.textContent = PHONE;
      box.appendChild(a);
    }
  }

  function registerBackground() {
    if (!('serviceWorker' in navigator) || !('SyncManager' in window)) { return; }
    navigator.serviceWorker.ready.then(function (reg) { return reg.sync.register('jebu-appointments'); })
      .catch(function () { /* the page still sends when the connection returns */ });
  }

  // Shows what is left on the device after a sync attempt
  function refresh(justSentCount) {
    return O.list().then(function (items) {
      var pending = 0, rejected = null, expired = 0;
      items.forEach(function (e) {
        if (e.status === 'pending') { pending++; }
        if (e.status === 'rejected') { rejected = e; }
        if (e.status === 'expired') { expired++; }
      });
      if (expired > 0) {
        // Show once, then forget the expired entries (they hold only id and time)
        items.filter(function (e) { return e.status === 'expired'; }).forEach(function (e) { O.remove(e.id); });
        show(MSG.expired, 'err', 0, true);
        return;
      }
      if (rejected && !form.hidden) { show(MSG.rejected, 'err', 0, true); return; }
      if (pending > 0) { show(MSG.pending, 'ok', pending, false); return; }
      if (justSentCount > 0 && !form.hidden) { show(MSG.synced_later, 'ok', 0, true); return; }
      if (justSentCount > 0 && form.hidden) { show(MSG.synced_later, 'ok', 0, true); }
    }).catch(function () { /* storage not available: nothing to show */ });
  }

  function finish(kind, cls) {
    form.hidden = true;
    show(MSG[kind], cls, 0, true);
  }

  form.addEventListener('submit', function (e) {
    if (!form.checkValidity()) { return; }   // the browser shows the field messages
    e.preventDefault();
    var data = {};
    new FormData(form).forEach(function (v, k) { if (k !== 'token') { data[k] = String(v); } });
    var btn = form.querySelector('button[type=submit]');
    if (btn) { btn.disabled = true; }
    O.enqueue(data).then(function (entry) {
      seenThisVisit[entry.id] = true;
      registerBackground();
      return O.sync().then(function (out) {
        var r = out[entry.id];
        if (r === 'sent') { finish('sent', 'ok'); }
        else if (r === 'rejected') { finish('rejected', 'err'); }
        else { finish('saved', 'ok'); }      // offline: kept on this device
      });
    }).catch(function () {
      // Storage unavailable (for example some private windows): use the normal server form
      if (btn) { btn.disabled = false; }
      form.submit();
    });
  });

  window.addEventListener('online', function () {
    O.sync().then(function (out) {
      var sent = Object.keys(out).filter(function (id) { return out[id] === 'sent'; }).length;
      return refresh(sent);
    });
  });

  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'visible') {
      O.sync().then(function (out) {
        var sent = Object.keys(out).filter(function (id) { return out[id] === 'sent'; }).length;
        return refresh(sent);
      });
    }
  });

  // On page open: send anything waiting, then show the status
  O.sync().then(function (out) {
    var sent = Object.keys(out).filter(function (id) { return out[id] === 'sent'; }).length;
    return refresh(sent);
  });
})();
