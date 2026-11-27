// Phase 5 owner pages: AI writing assistant (G17) and social auto-post (G18).
// Plain ES module, no dependencies. Every write sends the CSRF token from the page meta tag.

const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

async function postJson(url, body) {
  let res;
  try {
    res = await fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify(body || {}),
    });
  } catch {
    return { ok: false, data: { error: 'Network problem. Check your connection and try again.' } };
  }
  let data = {};
  try { data = await res.json(); } catch { /* non-JSON error page */ }
  return { ok: res.ok, status: res.status, data };
}

function setMsg(scope, text, isError) {
  const el = scope.querySelector('[data-msg]');
  if (!el) return;
  el.textContent = text || '';
  el.classList.toggle('alert', !!text);
  el.classList.toggle('alert-err', !!text && isError);
  el.classList.toggle('alert-ok', !!text && !isError);
}

// Turn a form into a JSON body. Checkboxes become booleans; name="x[]" becomes an array.
function formBody(form) {
  const body = {};
  for (const el of form.elements) {
    if (!el.name || el.disabled) continue;
    if (el.type === 'checkbox') {
      if (el.name.endsWith('[]')) {
        const key = el.name.slice(0, -2);
        body[key] = body[key] || [];
        if (el.checked) body[key].push(el.value);
      } else {
        body[el.name] = el.checked;
      }
    } else if (el.type !== 'password' || el.value) {
      body[el.name] = el.value;
    }
  }
  return body;
}

// ---- generic JSON forms
document.querySelectorAll('[data-json-form]').forEach((form) => {
  if (form.hasAttribute('data-disabled')) return;
  form.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const submit = form.querySelector('button[type="submit"]');
    if (submit) submit.disabled = true;
    setMsg(form, 'Working…', false);
    const { ok, data } = await postJson(form.dataset.endpoint, formBody(form));
    if (submit) submit.disabled = false;
    if (!ok) {
      setMsg(form, data.error || 'Something went wrong. Please try again.', true);
      return;
    }
    if (form.dataset.after === 'draft') {
      showDraft(data.draft);
      setMsg(form, '', false);
      return;
    }
    setMsg(form, data.message || 'Saved', false);
    if (form.hasAttribute('data-reload')) setTimeout(() => location.reload(), 600);
  });
});

// ---- one-click actions (disconnect, cancel, retry)
document.querySelectorAll('[data-action-endpoint]').forEach((btn) => {
  btn.addEventListener('click', async () => {
    const msg = btn.dataset.confirm;
    if (msg && !window.confirm(msg)) return;
    btn.disabled = true;
    const { ok, data } = await postJson(btn.dataset.actionEndpoint, {});
    if (!ok) {
      alert(data.error || 'Something went wrong. Please try again.');
      btn.disabled = false;
      return;
    }
    location.reload();
  });
});

// ---- AI assistant: language picker only for translation
const taskSelect = document.querySelector('[data-task-select]');
if (taskSelect) {
  const langWrap = document.querySelector('[data-language-wrap]');
  const sync = () => { if (langWrap) langWrap.hidden = taskSelect.value !== 'translate'; };
  taskSelect.addEventListener('change', sync);
  sync();
}

// ---- AI assistant: draft panel
const draftPanel = document.querySelector('[data-draft-panel]');
const draftBox = document.getElementById('ai-draft');

function showDraft(draft) {
  if (!draftPanel || !draftBox || !draft) return;
  draftBox.value = draft.text || '';
  draftPanel.hidden = false;
  draftPanel.dataset.remaining = String(draft.remaining);
  draftPanel.scrollIntoView({ behavior: 'smooth', block: 'start' });
  draftBox.focus();
}

document.querySelectorAll('[data-copy]').forEach((btn) => {
  btn.addEventListener('click', async () => {
    const src = document.querySelector(btn.dataset.copy);
    if (!src) return;
    try {
      await navigator.clipboard.writeText(src.value);
      btn.textContent = 'Copied';
      setTimeout(() => (btn.textContent = 'Copy'), 1500);
    } catch {
      src.select();
    }
  });
});

document.querySelectorAll('[data-discard]').forEach((btn) => {
  btn.addEventListener('click', () => {
    if (draftBox) draftBox.value = '';
    if (draftPanel) draftPanel.hidden = true;
  });
});

document.querySelectorAll('[data-apply]').forEach((btn) => {
  btn.addEventListener('click', async () => {
    const text = (draftBox?.value || '').trim();
    if (!text) return;
    if (!window.confirm('Replace your About text with this draft? You can still edit it afterwards.')) return;
    btn.disabled = true;
    const { ok, data } = await postJson(btn.dataset.apply, { target: btn.dataset.target, text });
    btn.disabled = false;
    setMsg(draftPanel, ok ? (data.message || 'Added') : (data.error || 'Could not apply the draft'), !ok);
    if (ok) setTimeout(() => location.reload(), 900);
  });
});
