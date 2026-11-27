/* Public forms for the category modules (Phase 6 / WS4). CSP-safe: external file, no inline handlers. */
(() => {
  if (window.__catForms) return; // the partial may be rendered more than once on a page
  window.__catForms = true;

  // Turn a form into a JSON object. Names ending in [] become arrays (checkbox groups).
  function collect(form) {
    const out = {};
    new FormData(form).forEach((value, key) => {
      if (key.endsWith('[]')) {
        const name = key.slice(0, -2);
        (out[name] ||= []).push(value);
      } else {
        out[key] = value;
      }
    });
    return out;
  }

  async function loadCaptcha(form) {
    const slot = form.querySelector('[data-captcha-slot]');
    if (!slot) return;
    slot.innerHTML = '';
    const r = await fetch(`/api/public/${encodeURIComponent(form.dataset.slug)}/captcha`, { credentials: 'same-origin' })
      .then((x) => x.json()).catch(() => null);
    if (!r || !r.token) return;
    const label = document.createElement('label');
    label.textContent = `Quick check: ${r.question} `;
    const input = Object.assign(document.createElement('input'), { name: 'captcha_answer', inputMode: 'numeric', required: true, autocomplete: 'off', maxLength: 3 });
    label.appendChild(input);
    slot.append(label, Object.assign(document.createElement('input'), { type: 'hidden', name: 'captcha_token', value: r.token }));
  }

  function setMsg(form, text, ok) {
    const el = form.querySelector('.form-msg');
    if (!el) return;
    el.textContent = text;
    el.classList.toggle('is-ok', !!ok);
    el.classList.toggle('is-err', !ok);
  }

  async function submit(form, event) {
    event.preventDefault();
    const btn = form.querySelector('button[type="submit"]');
    if (btn) btn.disabled = true;
    setMsg(form, 'Sending…', true);
    const body = collect(form);
    try {
      const res = await fetch(`/api/public/${encodeURIComponent(form.dataset.slug)}/cat/${encodeURIComponent(form.dataset.kind)}`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        credentials: 'same-origin',
        body: JSON.stringify(body),
      });
      const data = await res.json().catch(() => ({ message: 'Unexpected server response.' }));
      if (res.ok && data.ok) {
        form.reset();
        setMsg(form, data.message || 'Thank you!', true);
      } else {
        setMsg(form, data.message || data.error || 'Something went wrong. Please try again.', false);
      }
      if (res.ok || data.captcha) loadCaptcha(form); // captcha tokens are single-use
    } catch (e) {
      setMsg(form, 'Network problem. Please check your connection and try again.', false);
    } finally {
      if (btn) btn.disabled = false;
    }
  }

  document.querySelectorAll('form[data-cat-form]').forEach((form) => {
    if (form.dataset.catBound) return;
    form.dataset.catBound = '1';
    form.addEventListener('submit', (e) => submit(form, e));
    loadCaptcha(form);
  });
})();
