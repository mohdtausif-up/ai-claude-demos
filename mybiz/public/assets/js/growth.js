/* BizPage growth tools (visitor side): referral codes (G11) and push alerts (V06). No inline script (CSP). */
(function () {
  'use strict';

  function api(slug, path, body) {
    return fetch('/api/public/' + encodeURIComponent(slug) + '/' + path, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify(body || {}),
    }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (data) {
        if (!r.ok) { throw new Error(data.error || 'Something went wrong. Please try again.'); }
        return data;
      });
    });
  }

  function setText(el, text) { if (el) { el.textContent = text; } }

  function refer(root) {
    var slug = root.dataset.slug;
    var result = root.querySelector('[data-ref-result]');
    var status = root.querySelector('[data-ref-status]');
    var get = root.querySelector('[data-ref-get]');
    var form = root.querySelector('[data-ref-redeem]');

    if (get) {
      get.addEventListener('click', function () {
        setText(result, '');
        api(slug, 'referral/code').then(function (d) {
          setText(result, 'Your code: ' + d.code);
          if (navigator.share) {
            navigator.share({ title: 'Share this code', text: 'Use my code ' + d.code + ' for an offer', url: d.share_url }).catch(function () {});
          }
        }).catch(function (e) { setText(result, e.message); });
      });
    }
    if (form) {
      form.addEventListener('submit', function (ev) {
        ev.preventDefault();
        var code = form.elements.code.value;
        setText(status, 'Checking…');
        api(slug, 'referral/redeem', { code: code }).then(function (d) {
          setText(status, d.message || 'Done!');
        }).catch(function (e) { setText(status, e.message); });
      });
    }
  }

  function urlBase64ToUint8Array(b64) {
    var pad = '='.repeat((4 - (b64.length % 4)) % 4);
    var raw = atob((b64 + pad).replace(/-/g, '+').replace(/_/g, '/'));
    var out = new Uint8Array(raw.length);
    for (var i = 0; i < raw.length; i++) { out[i] = raw.charCodeAt(i); }
    return out;
  }

  function alerts(root) {
    var slug = root.dataset.slug;
    var status = root.querySelector('[data-push-status]');
    var on = root.querySelector('[data-push-on]');
    var off = root.querySelector('[data-push-off]');
    var supported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

    if (!supported) {
      setText(status, 'Your browser does not support alerts. On iPhone, add this page to your Home Screen first.');
      if (on) { on.disabled = true; }
      return;
    }
    if (on) {
      on.addEventListener('click', function () {
        setText(status, 'Setting up…');
        Notification.requestPermission().then(function (perm) {
          if (perm !== 'granted') { throw new Error('Notifications were not allowed.'); }
          return navigator.serviceWorker.register('/sw.js').then(function () { return navigator.serviceWorker.ready; });
        }).then(function (reg) {
          return reg.pushManager.getSubscription().then(function (existing) {
            return existing || reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: urlBase64ToUint8Array(root.dataset.vapid) });
          });
        }).then(function (sub) {
          var j = sub.toJSON();
          return api(slug, 'push/subscribe', { endpoint: j.endpoint, keys: j.keys });
        }).then(function (d) {
          setText(status, d.message || 'Alerts are on.');
        }).catch(function (e) { setText(status, e.message || 'Could not turn on alerts.'); });
      });
    }
    if (off) {
      off.addEventListener('click', function () {
        navigator.serviceWorker.ready.then(function (reg) { return reg.pushManager.getSubscription(); }).then(function (sub) {
          if (!sub) { setText(status, 'Alerts are already off.'); return null; }
          var endpoint = sub.endpoint;
          return sub.unsubscribe().then(function () { return api(slug, 'push/unsubscribe', { endpoint: endpoint }); })
            .then(function (d) { setText(status, d.message || 'Alerts turned off.'); });
        }).catch(function (e) { setText(status, e.message || 'Could not turn off alerts.'); });
      });
    }
  }

  document.querySelectorAll('[data-growth]').forEach(function (root) {
    if (root.dataset.growth === 'refer') { refer(root); }
    if (root.dataset.growth === 'alerts') { alerts(root); }
  });
})();
