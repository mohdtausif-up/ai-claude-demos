/* Owner settings forms for the category modules (Phase 6 / WS4). Posts JSON with the CSRF header. */
(() => {
  if (window.__catAdmin) return;
  window.__catAdmin = true;

  const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

  // Names ending in [] become arrays (e.g. badges[]); other fields are strings.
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

  document.querySelectorAll('form[data-cat-config]').forEach((form) => {
    if (form.dataset.catBound) return;
    form.dataset.catBound = '1';
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const msg = form.querySelector('.form-msg');
      const siteId = form.dataset.siteId;
      const feature = form.dataset.catConfig;
      if (msg) msg.textContent = 'Saving…';
      try {
        const res = await fetch(`/api/sites/${encodeURIComponent(siteId)}/cat-config/${encodeURIComponent(feature)}`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': csrf },
          credentials: 'same-origin',
          body: JSON.stringify(collect(form)),
        });
        const data = await res.json().catch(() => ({}));
        if (msg) msg.textContent = res.ok && data.ok ? 'Saved' : (data.error || 'Could not save. Please try again.');
      } catch (err) {
        if (msg) msg.textContent = 'Network problem. Please try again.';
      }
    });
  });
})();
