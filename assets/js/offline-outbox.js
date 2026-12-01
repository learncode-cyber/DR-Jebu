/* Offline outbox: keeps appointment requests on this device (IndexedDB) until the network is back.
   Shared by the page and the service worker (exposed as JebuOutbox on window or self).
   Personal data stays only on the device until it is sent; expired items keep only id and time. */
(function (root) {
  'use strict';
  var DB_NAME = 'jebu-outbox', DB_VER = 1, STORE = 'appointments';
  var KEEP_MS = 3 * 24 * 60 * 60 * 1000;     // 3 days
  var ENDPOINT = '/appointment-sync';
  var TIMEOUT_MS = 15000;
  var running = null;

  function open() {
    return new Promise(function (resolve, reject) {
      var req = indexedDB.open(DB_NAME, DB_VER);
      req.onupgradeneeded = function () {
        var db = req.result;
        if (!db.objectStoreNames.contains(STORE)) { db.createObjectStore(STORE, { keyPath: 'id' }); }
      };
      req.onsuccess = function () { resolve(req.result); };
      req.onerror = function () { reject(req.error); };
    });
  }

  // Runs one request inside a transaction and resolves with its result.
  function run(mode, make) {
    return open().then(function (db) {
      return new Promise(function (resolve, reject) {
        var t = db.transaction(STORE, mode);
        var r = make(t.objectStore(STORE));
        t.oncomplete = function () { db.close(); resolve(r ? r.result : undefined); };
        t.onerror = function () { db.close(); reject(t.error); };
        t.onabort = function () { db.close(); reject(t.error || new Error('aborted')); };
      });
    });
  }

  function newId() {
    if (root.crypto && root.crypto.randomUUID) { return root.crypto.randomUUID(); }
    var b = new Uint8Array(16); root.crypto.getRandomValues(b);
    b[6] = (b[6] & 15) | 64; b[8] = (b[8] & 63) | 128;
    var h = Array.prototype.map.call(b, function (x) { return ('0' + x.toString(16)).slice(-2); }).join('');
    return h.slice(0, 8) + '-' + h.slice(8, 12) + '-' + h.slice(12, 16) + '-' + h.slice(16, 20) + '-' + h.slice(20);
  }

  function list() { return run('readonly', function (s) { return s.getAll(); }).then(function (x) { return x || []; }); }
  function put(entry) { return run('readwrite', function (s) { return s.put(entry); }); }
  function remove(id) { return run('readwrite', function (s) { return s.delete(id); }); }

  /** Saves one request. Returns the stored entry. */
  function enqueue(data) {
    var entry = { id: newId(), created_at: Date.now(), status: 'pending', error: '', data: data };
    return put(entry).then(function () {
      if (navigator.storage && navigator.storage.persist) { navigator.storage.persist().catch(function () {}); }
      return entry;
    });
  }

  /** Drops old requests: pending ones past 3 days become 'expired' with personal data removed. */
  function purge(now) {
    return list().then(function (items) {
      return Promise.all(items.map(function (e) {
        if (now - e.created_at <= KEEP_MS) { return null; }
        if (e.status === 'expired') { return null; }
        if (e.status === 'pending' || e.status === 'rejected') {
          return put({ id: e.id, created_at: e.created_at, status: 'expired', error: '', data: null });
        }
        return remove(e.id);
      }));
    });
  }

  function sendOne(entry) {
    var ctl = typeof AbortController === 'function' ? new AbortController() : null;
    var timer = ctl ? setTimeout(function () { ctl.abort(); }, TIMEOUT_MS) : null;
    var body = Object.assign({ client_id: entry.id, created_at: entry.created_at }, entry.data);
    return fetch(ENDPOINT, {
      method: 'POST', credentials: 'omit', cache: 'no-store',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body), signal: ctl ? ctl.signal : undefined
    }).then(function (res) {
      if (timer) { clearTimeout(timer); }
      if (res.ok) { return { result: 'sent' }; }
      if (res.status === 410) { return { result: 'expired' }; }
      if (res.status === 422 || res.status === 400 || res.status === 415) { return { result: 'rejected' }; }
      return { result: 'retry' };                // 429 (busy), 5xx, 503: keep it and try again later
    }, function () {
      if (timer) { clearTimeout(timer); }
      return { result: 'retry' };                // offline or timed out
    });
  }

  /**
   * Sends every pending request, oldest first. Stops at the first network failure.
   * Resolves with { [id]: 'sent' | 'rejected' | 'expired' | 'retry' }.
   */
  function sync() {
    if (running) { return running; }
    running = (function () {
      var outcome = {};
      // Cleanup runs even offline, so old requests are marked expired on time
      return purge(Date.now()).then(function () {
        if (typeof navigator !== 'undefined' && navigator.onLine === false) { return outcome; }
        return list();
      }).then(function (items) {
        if (!Array.isArray(items)) { return outcome; }
        items = items.filter(function (e) { return e.status === 'pending'; })
                     .sort(function (a, b) { return a.created_at - b.created_at; });
        var chain = Promise.resolve(false);
        items.forEach(function (e) {
          chain = chain.then(function (stop) {
            if (stop) { outcome[e.id] = 'retry'; return true; }
            return sendOne(e).then(function (r) {
              outcome[e.id] = r.result;
              if (r.result === 'sent') { return remove(e.id).then(function () { return false; }); }
              if (r.result === 'rejected') { return put(Object.assign({}, e, { status: 'rejected', error: 'invalid' })).then(function () { return false; }); }
              if (r.result === 'expired') { return put({ id: e.id, created_at: e.created_at, status: 'expired', error: '', data: null }).then(function () { return false; }); }
              return true;                       // retry: stop here
            });
          });
        });
        return chain.then(function () { return outcome; });
      });
    })().then(function (o) { running = null; return o; }, function (err) { running = null; throw err; });
    return running;
  }

  root.JebuOutbox = {
    KEEP_MS: KEEP_MS, ENDPOINT: ENDPOINT,
    enqueue: enqueue, list: list, remove: remove, purge: purge, sync: sync
  };
})(typeof self !== 'undefined' ? self : window);
