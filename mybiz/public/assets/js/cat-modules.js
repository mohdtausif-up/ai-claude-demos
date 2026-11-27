// BizPage category modules (PRD §15.2) — progressive enhancement only; every section works without JS.
(() => {
  'use strict';
  if (window.bizCatModules) return; // loaded by both the page and the owner editor; bind once
  window.bizCatModules = true;

  // Same rules as CategoryModules::normalize() / tableCode() in PHP.
  const normalize = (s) => String(s).toLowerCase().replace(/[^\p{L}\p{N}]+/gu, ' ').trim();
  const tableCode = (s) => String(s).toLowerCase().trim().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 20);
  const matches = (hay, query) => {
    const words = normalize(query).split(' ').filter(Boolean);
    const h = ' ' + normalize(hay) + ' ';
    return words.every((w) => h.includes(w));
  };
  const duration = (secs) => {
    const s = Math.max(0, Math.floor(secs));
    if (s >= 3600) return Math.floor(s / 3600) + 'h ' + String(Math.floor((s % 3600) / 60)).padStart(2, '0') + 'm';
    if (s >= 60) return Math.floor(s / 60) + 'm';
    return s + 's';
  };
  const slug = () => document.body.dataset.slug || '';

  // ---- Table QR menu: ?table=<code> shows the table and reveals the menu section
  (() => {
    const section = document.querySelector('.sec-qr_table_menu');
    if (!section) return;
    const code = tableCode(new URLSearchParams(location.search).get('table') || '');
    const match = code && [...section.querySelectorAll('[data-table-code]')].find((li) => li.dataset.tableCode === code);
    if (!match) {
      section.hidden = true;
      return;
    }
    const box = section.querySelector('[data-table-menu]');
    if (box) {
      box.hidden = false;
      box.querySelector('[data-table-label]').textContent = "You're at " + match.textContent.trim() + '. Order from the menu below.';
    }
    const catalog = document.querySelector('.sec-catalog');
    if (catalog) catalog.scrollIntoView({ block: 'start' });
  })();

  // ---- QR codes in the owner editor (window.qrcode comes from the dashboard layout)
  document.querySelectorAll('[data-qr-text]').forEach((el) => {
    if (typeof window.qrcode !== 'function') {
      el.textContent = 'QR generator could not load. Use the link below.';
      return;
    }
    const qr = window.qrcode(0, 'M');
    qr.addData(el.dataset.qrText);
    qr.make();
    el.innerHTML = qr.createImgTag(4, 8, 'QR code');
  });

  // ---- Happy-hour countdown
  document.querySelectorAll('[data-happy-hour]').forEach((card) => {
    const until = Date.parse(card.dataset.until || '');
    const out = card.querySelector('[data-hh-countdown]');
    if (!until || !out) return;
    const tick = () => {
      const left = (until - Date.now()) / 1000;
      if (left <= 0) {
        // The window changed: reload to show the next state (the page cache is short-lived).
        setTimeout(() => location.reload(), 1500);
        return;
      }
      out.textContent = duration(left);
    };
    tick();
    setInterval(tick, 15000);
  });

  // ---- Product search (grocery): filter the list in place, no reload
  document.querySelectorAll('[data-cat-search]').forEach((box) => {
    const input = box.querySelector('[data-cat-search-input]');
    const items = [...box.querySelectorAll('[data-cat-search-item]')];
    const count = box.querySelector('[data-cat-search-count]');
    if (!input) return;
    input.addEventListener('input', () => {
      const q = input.value;
      let shown = 0;
      items.forEach((li) => {
        const ok = matches(li.dataset.haystack || '', q);
        li.hidden = !ok;
        if (ok) shown++;
      });
      if (count) count.textContent = shown + (shown === 1 ? ' product' : ' products');
    });
  });

  // ---- WhatsApp my list (grocery): builds the order message from the ticked items
  document.querySelectorAll('[data-cat-wa]').forEach((box) => {
    const digits = box.dataset.digits || '';
    const send = box.querySelector('[data-wa-send]');
    if (!send || !digits) return;
    send.addEventListener('click', () => {
      const lines = [];
      box.querySelectorAll('[data-wa-item]').forEach((cb) => {
        if (!cb.checked) return;
        const qty = (cb.closest('li')?.querySelector('[data-wa-qty]')?.value || '').trim();
        lines.push('- ' + cb.value.trim().slice(0, 80) + (qty ? ' x ' + qty.slice(0, 12) : ''));
      });
      if (!lines.length) {
        lines.push("- (tell us what you need)");
      }
      let msg = "Hello, I'd like to order:\n" + lines.join('\n');
      const note = (box.querySelector('[data-wa-note]')?.value || '').trim().slice(0, 300);
      if (note) msg += '\n\nNote: ' + note;
      send.href = 'https://wa.me/' + digits + '?text=' + encodeURIComponent(msg);
    });
  });

  // ---- Enquiry forms: bouquet requests and airport pickups (stored as leads)
  const captchaInto = async (form) => {
    const slot = form.querySelector('[data-captcha-slot]');
    if (!slot) return;
    const r = await fetch('/api/public/' + encodeURIComponent(slug()) + '/captcha', { credentials: 'same-origin' })
      .then((x) => x.json()).catch(() => null);
    if (!r) return;
    slot.innerHTML = '';
    const label = document.createElement('label');
    label.textContent = 'Quick check: ' + r.question + ' ';
    const input = Object.assign(document.createElement('input'), { name: 'captcha_answer', inputMode: 'numeric', required: true, autocomplete: 'off', maxLength: 3 });
    label.appendChild(input);
    slot.append(label, Object.assign(document.createElement('input'), { type: 'hidden', name: 'captcha_token', value: r.token }));
  };

  document.querySelectorAll('[data-cat-form]').forEach((form) => {
    const kind = form.dataset.catForm;
    const msg = form.querySelector('.form-msg');
    const btn = form.querySelector('button[type=submit]');
    const once = { once: true };
    form.addEventListener('focusin', () => captchaInto(form), once);
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (!form.reportValidity()) return;
      btn.disabled = true;
      const payload = Object.fromEntries(new FormData(form));
      const res = await fetch('/api/public/' + encodeURIComponent(slug()) + '/cat-request/' + encodeURIComponent(kind), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify(payload),
        credentials: 'same-origin',
      }).then(async (r) => ({ ok: r.ok, data: await r.json().catch(() => ({})) })).catch(() => ({ ok: false, data: {} }));
      btn.disabled = false;
      if (msg) msg.textContent = res.ok ? res.data.message : (res.data.error || 'Something went wrong. Please try again.');
      if (res.ok) form.reset();
      if (res.ok || res.data.captcha) captchaInto(form); // tokens are single-use
    });
  });
})();
