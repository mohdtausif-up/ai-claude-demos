// BizPage owner CMS — vanilla ES module, no framework.
const $ = (sel, root = document) => root.querySelector(sel);
const $$ = (sel, root = document) => [...root.querySelectorAll(sel)];
const csrf = $('meta[name="csrf-token"]')?.content || '';
const editor = $('#editor');
const siteId = editor?.dataset.siteId;

// ------------------------------------------------------------------ helpers
async function api(method, url, body, { form = false } = {}) {
  const headers = { 'X-CSRF-Token': csrf, Accept: 'application/json' };
  if (body && !form) headers['Content-Type'] = 'application/json';
  const res = await fetch(url, { method, headers, body: form ? body : body ? JSON.stringify(body) : undefined, credentials: 'same-origin' });
  const data = await res.json().catch(() => ({ error: 'Unexpected server response.' }));
  return { ok: res.ok, status: res.status, data };
}
const siteApi = (path) => `/api/sites/${siteId}/${path}`;

const toastEl = $('.toast');
let toastTimer;
function toast(msg, type = 'ok') {
  if (!toastEl) return;
  toastEl.textContent = msg;
  toastEl.className = `toast is-show toast-${type}`;
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => { toastEl.className = 'toast'; }, 3200);
}

function reloadPreview() {
  const f = $('[data-preview-frame]');
  if (f) f.src = editor.dataset.previewUrl + '&t=' + Date.now();
}

/** Serialize a form to a nested object: supports name[key] and name[] */
function serialize(form) {
  const out = {};
  for (const el of form.elements) {
    if (!el.name || el.disabled || el.type === 'file' || el.type === 'submit' || el.type === 'button') continue;
    if ((el.type === 'checkbox' || el.type === 'radio') && !el.checked) continue;
    const m = el.name.match(/^([^[]+)\[([^\]]*)\]$/);
    if (m) {
      const [, base, key] = m;
      if (key === '') { (out[base] ||= []).push(el.value); } else { (out[base] ||= {})[key] = el.value; }
    } else {
      out[el.name] = el.value;
    }
  }
  return out;
}

function setMsg(form, text, isErr = false) {
  const m = $('.form-msg', form);
  if (m) { m.textContent = text; m.classList.toggle('is-err', isErr); }
}

/** Client-side downscale before upload (FR-C6); server re-validates and re-encodes. */
async function resizeImage(file, max = 1600) {
  if (!/^image\/(jpeg|png|webp)$/.test(file.type)) return file;
  const bmp = await createImageBitmap(file).catch(() => null);
  if (!bmp) return file;
  const scale = Math.min(1, max / Math.max(bmp.width, bmp.height));
  if (scale === 1 && file.size < 900 * 1024) return file;
  const c = document.createElement('canvas');
  c.width = Math.round(bmp.width * scale);
  c.height = Math.round(bmp.height * scale);
  c.getContext('2d').drawImage(bmp, 0, 0, c.width, c.height);
  const blob = await new Promise((r) => c.toBlob(r, 'image/webp', 0.85));
  return blob ? new File([blob], file.name.replace(/\.\w+$/, '') + '.webp', { type: 'image/webp' }) : file;
}

async function uploadImage(file, kind = 'image') {
  const fd = new FormData();
  fd.append('file', kind === 'file' ? file : await resizeImage(file));
  fd.append('kind', kind);
  fd.append('_csrf', csrf);
  const { ok, data } = await api('POST', siteApi('media'), fd, { form: true });
  if (!ok) throw new Error(data.error || 'Upload failed');
  return data;
}

// ------------------------------------------------------------------ generic API forms
$$('[data-api-form]').forEach((form) => {
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const endpoint = form.dataset.apiForm;
    const body = serialize(form);
    const btn = $('button[type=submit], button:not([type])', form);
    if (btn) btn.disabled = true;
    let res = await api('POST', siteApi(endpoint), body);
    if (res.status === 409 && res.data.conflict && confirm(res.data.error)) {
      res = await api('POST', siteApi(endpoint), { ...body, force: 1 });
    }
    if (btn) btn.disabled = false;
    if (!res.ok) { setMsg(form, res.data.error || 'Could not save.', true); toast(res.data.error || 'Could not save.', 'err'); return; }
    setMsg(form, res.data.message || 'Saved');
    toast(res.data.message || 'Saved');
    if (res.data.updated_at) {
      editor.dataset.updatedAt = res.data.updated_at;
      $$('[data-updated-at-field]').forEach((i) => { i.value = res.data.updated_at; });
    }
    if (res.data.slug && res.data.slug !== editor.dataset.slug) { location.reload(); return; }
    reloadPreview();
  });
});

$('[data-reset-colors]')?.addEventListener('click', async () => {
  const { ok, data } = await api('POST', siteApi('design'), { custom_colors: {} });
  toast(ok ? 'Theme colours restored' : data.error, ok ? 'ok' : 'err');
  if (ok) reloadPreview();
});

$$('[data-autosubmit]').forEach((el) => el.addEventListener('change', () => el.form.submit()));

// ------------------------------------------------------------------ publish / unpublish
$$('[data-set-status]').forEach((b) => b.addEventListener('click', async () => {
  const status = b.dataset.setStatus;
  if (status === 'unpublished' && !confirm('Take your page offline? Visitors will see an offline message.')) return;
  const { ok, data } = await api('POST', siteApi('status'), { status });
  toast(ok ? data.message : data.error, ok ? 'ok' : 'err');
  if (ok) setTimeout(() => location.reload(), 600);
}));

// ------------------------------------------------------------------ preview pane
$$('[data-preview-mode]').forEach((b) => b.addEventListener('click', () => {
  $$('[data-preview-mode]').forEach((x) => { x.classList.toggle('is-active', x === b); x.setAttribute('aria-pressed', String(x === b)); });
  const wrap = $('.preview-frame-wrap');
  wrap.classList.toggle('is-mobile', b.dataset.previewMode === 'mobile');
  wrap.classList.toggle('is-desktop', b.dataset.previewMode === 'desktop');
}));
$('[data-preview-reload]')?.addEventListener('click', reloadPreview);

// ------------------------------------------------------------------ logo / cover / share image
$$('[data-image-field]').forEach((box) => {
  const key = box.dataset.imageField;
  const preview = $('.image-preview', box);
  const setPreview = (url) => { preview.innerHTML = url ? `<img src="${url}" alt="">` : '<span>No image</span>'; };
  $('[data-upload]', box)?.addEventListener('change', async (e) => {
    const file = e.target.files[0];
    if (!file) return;
    preview.classList.add('is-loading');
    try {
      const m = await uploadImage(file);
      if (box.hasAttribute('data-local')) {
        $(`input[type=hidden]`, box).value = m.id;
        setPreview(m.url);
        toast('Uploaded — remember to save');
      } else {
        const { ok, data } = await api('POST', siteApi('design'), { [key]: m.id });
        if (!ok) throw new Error(data.error);
        setPreview(m.url);
        toast('Image saved');
        reloadPreview();
      }
    } catch (err) {
      toast(err.message, 'err');
    } finally {
      preview.classList.remove('is-loading');
      e.target.value = '';
    }
  });
  $('[data-clear-image]', box)?.addEventListener('click', async () => {
    const { ok } = await api('POST', siteApi('design'), { [key]: 0 });
    if (ok) { setPreview(''); toast('Removed'); reloadPreview(); }
  });
});

// ------------------------------------------------------------------ drag & drop sortable (vanilla)
function makeSortable(list, onChange) {
  let dragging = null;
  list.addEventListener('dragstart', (e) => {
    const li = e.target.closest('li[draggable="true"]');
    if (!li) return;
    dragging = li;
    li.classList.add('is-dragging');
    e.dataTransfer.effectAllowed = 'move';
    e.dataTransfer.setData('text/plain', '');
  });
  list.addEventListener('dragover', (e) => {
    if (!dragging) return;
    e.preventDefault();
    const after = [...list.querySelectorAll('li:not(.is-dragging)')].find((li) => {
      const r = li.getBoundingClientRect();
      return e.clientY < r.top + r.height / 2;
    });
    after ? list.insertBefore(dragging, after) : list.appendChild(dragging);
  });
  list.addEventListener('dragend', () => {
    if (!dragging) return;
    dragging.classList.remove('is-dragging');
    dragging = null;
    onChange?.();
  });
  list.addEventListener('click', (e) => {
    const b = e.target.closest('[data-move]');
    if (!b) return;
    const li = b.closest('li');
    const dir = Number(b.dataset.move);
    const sib = dir < 0 ? li.previousElementSibling : li.nextElementSibling;
    if (!sib) return;
    dir < 0 ? list.insertBefore(li, sib) : list.insertBefore(sib, li);
    b.focus();
    onChange?.();
  });
}

// ------------------------------------------------------------------ sections & order
const sectionsForm = $('[data-sections-form]');
if (sectionsForm) {
  makeSortable($('[data-sortable]', sectionsForm));
  sectionsForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    const order = $$('.sort-item', sectionsForm).map((li) => li.dataset.key);
    const visible = $$('input[name=visible]:checked', sectionsForm).map((i) => i.value);
    const fab = {};
    ['call', 'whatsapp', 'directions'].forEach((k) => { fab[k] = $(`input[name=fab_${k}]`, sectionsForm)?.checked ? 1 : 0; });
    const schedule = {};
    $$('[data-schedule]', sectionsForm).forEach((d) => {
      schedule[d.dataset.schedule] = { show_from: $('[name=from]', d).value, show_until: $('[name=until]', d).value };
    });
    const r1 = await api('POST', siteApi('sections'), { order, visible, ...(Object.keys(schedule).length ? { schedule } : {}) });
    const r2 = await api('POST', siteApi('settings'), { fab });
    const ok = r1.ok && r2.ok;
    setMsg(sectionsForm, ok ? 'Saved' : (r1.data.error || r2.data.error), !ok);
    toast(ok ? 'Sections saved' : 'Could not save', ok ? 'ok' : 'err');
    if (ok) reloadPreview();
  });
}

// ------------------------------------------------------------------ generic collection editor
const fmtDT = (v) => (v ? String(v).replace(' ', 'T').slice(0, 16) : '');
const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

$$('[data-collection]').forEach((box) => {
  const spec = JSON.parse($('[data-spec]', box).textContent);
  const feature = box.dataset.feature;
  const name = box.dataset.name;
  const writable = box.dataset.writable === '1';
  const url = siteApi(`c/${feature}/${name}`);
  const list = $('[data-list]', box);
  const dlg = $('[data-item-dialog]', box);
  const form = $('[data-item-form]', box);
  let items = [];
  let editing = null;

  async function load() {
    const { ok, data } = await api('GET', url);
    if (!ok) { list.innerHTML = `<li class="field-err">${esc(data.error)}</li>`; return; }
    items = data.items;
    $('[data-count]', box).textContent = `${data.count} / ${data.limit === -1 ? '∞' : data.limit}`;
    const full = data.limit !== -1 && data.count >= data.limit;
    $('[data-limit-banner]', box).hidden = !full;
    const add = $('[data-add]', box);
    if (add) add.disabled = full;
    render();
  }

  function subtitle(it) {
    const f = spec.subtitle_field;
    if (!f || it[f] == null || it[f] === '') return '';
    return esc(String(it[f]).slice(0, 80));
  }

  function render() {
    if (!items.length) { list.innerHTML = `<li class="empty">No ${esc(spec.label.toLowerCase())} yet.</li>`; return; }
    list.innerHTML = items.map((it) => {
      const img = spec.image_field && it[spec.image_field + '_url'] ? `<img src="${esc(it[spec.image_field + '_url'])}" alt="" class="thumb">` : '';
      const title = esc(it[spec.title_field] || '(untitled)');
      const off = Number(it.is_active) === 0 ? ' <span class="pill">Hidden</span>' : '';
      return `<li class="item-row" data-id="${it.id}" draggable="${writable}">
        <span class="grip" aria-hidden="true">⋮⋮</span>${img}
        <span class="item-main"><strong>${title}</strong>${off}<span class="muted small d-block">${subtitle(it)}</span></span>
        ${writable ? `<span class="item-actions">
          <button type="button" class="btn-sm btn-ghost" data-move="-1" aria-label="Move up">↑</button>
          <button type="button" class="btn-sm btn-ghost" data-move="1" aria-label="Move down">↓</button>
          <button type="button" class="btn-sm" data-edit>Edit</button>
          <button type="button" class="btn-sm btn-ghost" data-toggle>${Number(it.is_active) === 0 ? 'Show' : 'Hide'}</button>` : ''}
          <button type="button" class="btn-sm btn-ghost danger" data-delete aria-label="Delete">Delete</button>
        </span>
      </li>`;
    }).join('');
  }

  if (writable) {
    makeSortable(list, async () => {
      const ids = $$('li[data-id]', list).map((li) => Number(li.dataset.id));
      const { ok } = await api('POST', `${url}/reorder`, { ids });
      if (ok) { toast('Order saved'); reloadPreview(); }
    });
  }

  list.addEventListener('click', async (e) => {
    const li = e.target.closest('li[data-id]');
    if (!li) return;
    const item = items.find((i) => String(i.id) === li.dataset.id);
    if (e.target.closest('[data-edit]')) openForm(item);
    if (e.target.closest('[data-toggle]')) {
      const body = { id: item.id, is_active: Number(item.is_active) === 0 ? 1 : 0 };
      spec.fields.forEach((f) => { body[f.name] = item[f.name]; });
      const { ok, data } = await api('POST', url, body);
      toast(ok ? 'Updated' : data.error, ok ? 'ok' : 'err');
      if (ok) { load(); reloadPreview(); }
    }
    if (e.target.closest('[data-delete]')) {
      if (!confirm('Delete this item? This cannot be undone.')) return;
      const { ok } = await api('POST', `${url}/${item.id}/delete`);
      if (ok) { toast('Deleted'); load(); reloadPreview(); }
    }
  });

  async function fieldHtml(f, value) {
    const id = `f-${name}-${f.name}`;
    const req = f.required ? 'required' : '';
    const label = `${esc(f.label)}${f.required ? ' *' : ''}`;
    switch (f.type) {
      case 'textarea':
        return `<label for="${id}">${label}<textarea id="${id}" name="${f.name}" rows="3" maxlength="${f.max || 2000}" ${req}>${esc(value)}</textarea></label>`;
      case 'number':
        return `<label for="${id}">${label}<input id="${id}" type="number" step="0.01" min="0" name="${f.name}" value="${esc(value)}" ${req}></label>`;
      case 'decimal':
        return `<label for="${id}">${label}<input id="${id}" type="number" step="any" name="${f.name}" value="${esc(value)}"></label>`;
      case 'datetime':
        return `<label for="${id}">${label}<input id="${id}" type="datetime-local" name="${f.name}" value="${fmtDT(value)}" ${req}></label>`;
      case 'url': case 'email': case 'tel':
        return `<label for="${id}">${label}<input id="${id}" type="${f.type}" name="${f.name}" value="${esc(value)}" ${req}></label>`;
      case 'bool': {
        const checked = value === undefined || value === null ? f.default !== false : Number(value) === 1;
        return `<label class="check-inline"><input type="checkbox" name="${f.name}" value="1" ${checked ? 'checked' : ''}> ${esc(f.label)}</label>`;
      }
      case 'select':
        return `<label for="${id}">${label}<select id="${id}" name="${f.name}" ${req}>${f.options.map((o) => `<option value="${esc(o.value)}" ${String(value ?? '') === String(o.value) ? 'selected' : ''}>${esc(o.label)}</option>`).join('')}</select></label>`;
      case 'ref': {
        const { data } = await api('GET', siteApi(`c/${feature}/${f.source}`));
        const opts = (data.items || []).map((o) => `<option value="${o.id}" ${String(value) === String(o.id) ? 'selected' : ''}>${esc(o[f.source_label || 'name'])}</option>`).join('');
        return `<label for="${id}">${label}<select id="${id}" name="${f.name}"><option value="">— None —</option>${opts}</select></label>`;
      }
      case 'tags': {
        const vals = Array.isArray(value) ? value : [];
        return `<fieldset class="tag-field"><legend>${esc(f.label)}</legend>${f.options.map((o) => `<label class="check-inline"><input type="checkbox" name="${f.name}[]" value="${esc(o.value)}" ${vals.includes(o.value) ? 'checked' : ''}> ${esc(o.label)}</label>`).join('')}</fieldset>`;
      }
      case 'file': {
        const fname = editing ? editing[f.name + '_filename'] : '';
        return `<div class="image-field" data-item-file>
          <span class="label">${label}</span>
          <p class="small" data-file-name>${fname ? '📄 ' + esc(fname) : 'No file chosen'}</p>
          <input type="hidden" name="${f.name}" value="${esc(value)}">
          <label class="btn-sm file-btn">Upload PDF<input type="file" accept="application/pdf" hidden></label>
        </div>`;
      }
      case 'image': {
        const url = editing ? editing[f.name + '_url'] : '';
        return `<div class="image-field" data-item-image>
          <span class="label">${label}</span>
          <div class="image-preview image-preview-wide">${url ? `<img src="${esc(url)}" alt="">` : '<span>No image</span>'}</div>
          <input type="hidden" name="${f.name}" value="${esc(value)}">
          <label class="btn-sm file-btn">Upload<input type="file" accept="image/*" hidden></label>
          <button type="button" class="btn-sm btn-ghost" data-clear>Remove</button>
        </div>`;
      }
      default:
        return `<label for="${id}">${label}<input id="${id}" name="${f.name}" value="${esc(value)}" maxlength="${f.max || 190}" ${req}></label>`;
    }
  }

  async function openForm(item = null) {
    editing = item;
    $('[data-dialog-title]', form).textContent = item ? `Edit ${spec.label.replace(/s$/, '').toLowerCase()}` : `Add ${spec.label.replace(/s$/, '').toLowerCase()}`;
    const html = [];
    for (const f of spec.fields) html.push(await fieldHtml(f, item ? item[f.name] : undefined));
    $('[data-fields]', form).innerHTML = html.join('');
    setMsg(form, '');
    $$('[data-item-image]', form).forEach((box) => {
      const hidden = $('input[type=hidden]', box);
      const prev = $('.image-preview', box);
      $('input[type=file]', box).addEventListener('change', async (e) => {
        const file = e.target.files[0];
        if (!file) return;
        prev.classList.add('is-loading');
        try {
          const m = await uploadImage(file);
          hidden.value = m.id;
          prev.innerHTML = `<img src="${esc(m.url)}" alt="">`;
        } catch (err) { setMsg(form, err.message, true); } finally { prev.classList.remove('is-loading'); }
      });
      $('[data-clear]', box).addEventListener('click', () => { hidden.value = ''; prev.innerHTML = '<span>No image</span>'; });
    });
    $$('[data-item-file]', form).forEach((box) => {
      $('input[type=file]', box).addEventListener('change', async (e) => {
        const file = e.target.files[0];
        if (!file) return;
        $('[data-file-name]', box).textContent = 'Uploading…';
        try {
          const m = await uploadImage(file, 'file');
          $('input[type=hidden]', box).value = m.id;
          $('[data-file-name]', box).textContent = '📄 ' + m.filename;
        } catch (err) { $('[data-file-name]', box).textContent = ''; setMsg(form, err.message, true); }
      });
    });
    dlg.showModal();
    $('input, textarea, select', form)?.focus();
  }

  $('[data-add]', box)?.addEventListener('click', () => openForm(null));
  $('[data-cancel]', form).addEventListener('click', () => dlg.close());
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const body = serialize(form);
    spec.fields.forEach((f) => {
      if (f.type === 'bool' && !(f.name in body)) body[f.name] = 0;
      if (f.type === 'tags' && !(f.name in body)) body[f.name] = [];
    });
    if (editing) { body.id = editing.id; body.is_active = editing.is_active; }
    const btn = $('button[type=submit]', form);
    btn.disabled = true;
    const { ok, data } = await api('POST', url, body);
    btn.disabled = false;
    if (!ok) { setMsg(form, data.error || 'Could not save.', true); return; }
    dlg.close();
    toast('Saved');
    load();
    reloadPreview();
  });

  load();
});

// ------------------------------------------------------------------ hours
const hoursForm = $('[data-hours-form]');
if (hoursForm) {
  const tpl = $('[data-special-template]', hoursForm);
  const specialList = $('[data-special-list]', hoursForm);
  $('[data-add-special]', hoursForm)?.addEventListener('click', () => specialList.appendChild(tpl.content.cloneNode(true)));
  hoursForm.addEventListener('click', (e) => { if (e.target.closest('[data-remove-row]')) e.target.closest('.special-row').remove(); });
  hoursForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    const week = $$('tr[data-day]', hoursForm).map((tr) => ({
      weekday: Number(tr.dataset.day),
      opens: $('[name=opens]', tr).value,
      closes: $('[name=closes]', tr).value,
      is_closed: $('[name=is_closed]', tr).checked ? 1 : 0,
    }));
    const body = { week };
    if (specialList) {
      body.special = $$('.special-row', specialList).map((r) => ({
        day: $('[name=day]', r).value, label: $('[name=label]', r).value,
        opens: $('[name=opens]', r).value, closes: $('[name=closes]', r).value,
        is_closed: $('[name=is_closed]', r).checked ? 1 : 0,
      })).filter((r) => r.day);
    }
    const { ok, data } = await api('POST', siteApi('hours'), body);
    setMsg(hoursForm, ok ? data.message : data.error, !ok);
    toast(ok ? data.message : data.error, ok ? 'ok' : 'err');
    if (ok) reloadPreview();
  });
}

// ------------------------------------------------------------------ reviews moderation
document.addEventListener('click', async (e) => {
  const b = e.target.closest('[data-review-action]');
  if (!b) return;
  const row = b.closest('[data-review-id]');
  const action = b.dataset.reviewAction;
  if (action === 'report' && !confirm('Report this review to the BizPage moderation team?')) return;
  const { ok, data } = await api('POST', siteApi(`reviews/${row.dataset.reviewId}`), { action });
  toast(ok ? data.message : data.error, ok ? 'ok' : 'err');
  if (ok) setTimeout(() => location.reload(), 500);
});
$$('[data-review-reply]').forEach((f) => f.addEventListener('submit', async (e) => {
  e.preventDefault();
  const row = f.closest('[data-review-id]');
  const { ok, data } = await api('POST', siteApi(`reviews/${row.dataset.reviewId}`), { action: 'reply', reply: f.reply.value });
  toast(ok ? 'Reply saved' : data.error, ok ? 'ok' : 'err');
  if (ok) reloadPreview();
}));

// ------------------------------------------------------------------ slug availability
function debounce(fn, ms) { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; }
function slugify(s) {
  return s.normalize('NFKD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 40);
}
$$('[data-slug]').forEach((input) => {
  const status = input.closest('form').querySelector('[data-slug-status]');
  const check = debounce(async () => {
    const v = input.value.trim();
    if (!v) { status.textContent = ''; return; }
    const site = input.dataset.site ? `&site=${input.dataset.site}` : '';
    const name = input.closest('form').querySelector('[data-name]')?.value || v;
    const { data } = await api('GET', `/api/slug-check?slug=${encodeURIComponent(v)}${site}&name=${encodeURIComponent(name)}`);
    status.className = `slug-status small ${data.ok ? 'is-ok' : 'is-err'}`;
    status.innerHTML = data.ok ? '✓ Available' : `✗ ${esc(data.error)}${data.suggestion ? ` Try <button type="button" class="link" data-use-slug="${esc(data.suggestion)}">${esc(data.suggestion)}</button>` : ''}`;
    input.dataset.valid = data.ok ? '1' : '0';
  }, 300);
  input.addEventListener('input', () => { input.dataset.touched = '1'; input.value = input.value.toLowerCase(); check(); });
  status?.addEventListener('click', (e) => {
    const b = e.target.closest('[data-use-slug]');
    if (b) { input.value = b.dataset.useSlug; check(); }
  });
  input._check = check;
  if (input.value) check();
});

// ------------------------------------------------------------------ onboarding wizard
const wizard = $('[data-wizard]');
if (wizard) {
  const steps = $$('.step', wizard);
  const marks = $$('.wizard-steps li');
  const cats = JSON.parse($('[data-categories]', wizard).textContent);
  let i = 0;
  const tz = $('[data-tz]', wizard);
  try { tz.value = Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC'; } catch { /* keep UTC */ }

  const nameIn = $('[data-name]', wizard);
  const slugIn = $('[data-slug]', wizard);
  nameIn.addEventListener('input', () => {
    if (slugIn.dataset.touched === '1') return;
    slugIn.value = slugify(nameIn.value);
    slugIn._check?.();
  });

  wizard.addEventListener('change', (e) => {
    if (e.target.name !== 'category_id') return;
    const c = cats[e.target.value];
    if (!c) return;
    $$('[data-feature]', wizard).forEach((cb) => { if (!cb.disabled) cb.checked = c.features.includes(cb.value); });
    const rec = $(`[data-template-key="${c.template}"] input`, wizard);
    if (rec && !rec.disabled) {
      rec.checked = true;
      $('[data-template-hint]', wizard).textContent = `Recommended for this category: ${rec.closest('label').querySelector('strong').textContent}`;
    }
  });

  const show = (n) => {
    i = n;
    steps.forEach((s, k) => s.classList.toggle('is-active', k === i));
    marks.forEach((m, k) => { m.classList.toggle('is-active', k === i); m.classList.toggle('is-done', k < i); });
    $('[data-prev]', wizard).hidden = i === 0;
    $('[data-next]', wizard).hidden = i === steps.length - 1;
    $('[data-submit]', wizard).hidden = i !== steps.length - 1;
    steps[i].querySelector('input, select, textarea')?.focus();
  };
  const valid = () => {
    const s = steps[i];
    for (const el of $$('input, select, textarea', s)) {
      if (!el.checkValidity()) { el.reportValidity(); return false; }
    }
    if (s.contains(slugIn) && slugIn.dataset.valid === '0') { slugIn.focus(); return false; }
    return true;
  };
  $('[data-next]', wizard).addEventListener('click', () => { if (valid()) show(i + 1); });
  $('[data-prev]', wizard).addEventListener('click', () => show(i - 1));
  wizard.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' && e.target.tagName === 'INPUT' && i < steps.length - 1) { e.preventDefault(); if (valid()) show(i + 1); }
  });
  // If the server returned errors, jump to the first step containing one.
  const errStep = steps.findIndex((s) => s.querySelector('.field-err'));
  show(errStep >= 0 ? errStep : 0);
}

// ------------------------------------------------------------------ share tab: copy + QR
$('[data-copy-btn]')?.addEventListener('click', async (e) => {
  const v = $('[data-copy-source]').value;
  try { await navigator.clipboard.writeText(v); e.target.textContent = 'Copied!'; } catch { $('[data-copy-source]').select(); }
});

// QR kit (G01): plain code + printable templates; logo & brand colours when entitled (qr_branded).
const kit = $('[data-qr-kit]');
if (kit) {
  const d = kit.dataset;
  const qrBox = $('[data-qr]', kit);
  const previewCanvas = $('[data-qr-preview]', kit);
  let logoImg = null;
  if (d.logo) { logoImg = new Image(); logoImg.src = d.logo; logoImg.onload = () => renderPreview(); }

  const qrMatrix = () => {
    if (!window.qrcode) return null;
    const qr = window.qrcode(0, 'H'); // high error correction: survives a centre logo
    qr.addData(d.url);
    qr.make();
    return qr;
  };
  const drawQr = (ctx, qr, x, y, size, dark = '#000') => {
    const n = qr.getModuleCount() + 8;
    const cell = size / n;
    ctx.fillStyle = '#fff';
    ctx.fillRect(x, y, size, size);
    ctx.fillStyle = dark;
    for (let r = 0; r < qr.getModuleCount(); r++) {
      for (let c = 0; c < qr.getModuleCount(); c++) {
        if (qr.isDark(r, c)) ctx.fillRect(Math.floor(x + (c + 4) * cell), Math.floor(y + (r + 4) * cell), Math.ceil(cell), Math.ceil(cell));
      }
    }
    if (logoImg && logoImg.complete && logoImg.naturalWidth) {
      const ls = size * 0.2;
      ctx.fillStyle = '#fff';
      ctx.fillRect(x + (size - ls) / 2 - 6, y + (size - ls) / 2 - 6, ls + 12, ls + 12);
      ctx.drawImage(logoImg, x + (size - ls) / 2, y + (size - ls) / 2, ls, ls);
    }
  };
  const wrapText = (ctx, text, x, y, maxW, lh) => {
    let line = '';
    for (const w of String(text).split(' ')) {
      const t = line ? line + ' ' + w : w;
      if (ctx.measureText(t).width > maxW && line) { ctx.fillText(line, x, y); line = w; y += lh; } else { line = t; }
    }
    if (line) ctx.fillText(line, x, y);
    return y + lh;
  };

  /** Returns a canvas for the chosen template at print resolution × scale. */
  function build(tpl, scale = 1) {
    const qr = qrMatrix();
    if (!qr) return null;
    const c = document.createElement('canvas');
    const ctx = c.getContext('2d');
    const headline = $('[data-qr-headline]', kit).value || 'Scan me';
    const primary = d.primary || '#111';
    const ink = d.ink || '#fff';
    const font = (w, s) => `${w} ${Math.round(s)}px system-ui, -apple-system, "Segoe UI", sans-serif`;
    const sizes = { plain: [1000, 1000], poster: [1240, 1754], tent: [1240, 1754], sticker: [1000, 1000], card: [1050, 600] };
    const [W, H] = sizes[tpl].map((v) => v * scale);
    c.width = W; c.height = H;
    ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, W, H);
    ctx.textAlign = 'center';
    if (tpl === 'plain') { drawQr(ctx, qr, 0, 0, W); return c; }
    if (tpl === 'poster') {
      ctx.fillStyle = primary; ctx.fillRect(0, 0, W, H * 0.2);
      ctx.fillStyle = ink; ctx.font = font(800, W * 0.07); wrapText(ctx, d.name, W / 2, H * 0.11, W * 0.9, W * 0.08);
      ctx.fillStyle = '#111'; ctx.font = font(700, W * 0.06); wrapText(ctx, headline, W / 2, H * 0.29, W * 0.85, W * 0.07);
      drawQr(ctx, qr, W * 0.17, H * 0.36, W * 0.66);
      ctx.font = font(500, W * 0.035); ctx.fillStyle = '#333'; ctx.fillText(d.host, W / 2, H * 0.88);
      if (d.tagline) { ctx.font = font(400, W * 0.03); ctx.fillStyle = '#666'; ctx.fillText(d.tagline, W / 2, H * 0.92); }
    } else if (tpl === 'tent') {
      // Two identical panels; the top one is upside-down so both read correctly once folded.
      const panel = (flip) => {
        ctx.save();
        if (flip) { ctx.translate(W, H / 2); ctx.rotate(Math.PI); } else { ctx.translate(0, H / 2); }
        ctx.fillStyle = primary; ctx.fillRect(0, 0, W, H * 0.07);
        ctx.fillStyle = ink; ctx.font = font(800, W * 0.05); ctx.fillText(d.name, W / 2, H * 0.05);
        ctx.fillStyle = '#111'; ctx.font = font(700, W * 0.045); ctx.fillText(headline, W / 2, H * 0.12);
        drawQr(ctx, qr, W * 0.3, H * 0.15, W * 0.4);
        ctx.font = font(500, W * 0.03); ctx.fillStyle = '#333'; ctx.fillText(d.host, W / 2, H * 0.47);
        ctx.restore();
      };
      panel(true); panel(false);
      ctx.setLineDash([12, 10]); ctx.strokeStyle = '#999'; ctx.beginPath(); ctx.moveTo(0, H / 2); ctx.lineTo(W, H / 2); ctx.stroke();
    } else if (tpl === 'sticker') {
      ctx.fillStyle = primary; ctx.beginPath(); ctx.arc(W / 2, H / 2, W / 2, 0, Math.PI * 2); ctx.fill();
      ctx.fillStyle = ink; ctx.font = font(800, W * 0.06); ctx.fillText(d.name.slice(0, 26), W / 2, H * 0.17);
      drawQr(ctx, qr, W * 0.24, H * 0.24, W * 0.52);
      ctx.fillStyle = ink; ctx.font = font(600, W * 0.045); ctx.fillText(headline.slice(0, 30), W / 2, H * 0.86);
    } else if (tpl === 'card') {
      ctx.fillStyle = primary; ctx.fillRect(0, 0, W * 0.42, H);
      ctx.textAlign = 'left'; ctx.fillStyle = ink; ctx.font = font(800, H * 0.09);
      wrapText(ctx, d.name, W * 0.05, H * 0.3, W * 0.34, H * 0.11);
      if (d.tagline) { ctx.font = font(400, H * 0.05); wrapText(ctx, d.tagline, W * 0.05, H * 0.62, W * 0.34, H * 0.065); }
      ctx.font = font(500, H * 0.045); ctx.fillText(d.host, W * 0.05, H * 0.9);
      drawQr(ctx, qr, W * 0.52, H * 0.1, H * 0.8);
    }
    if (d.branded !== '1') {
      ctx.textAlign = 'right'; ctx.font = font(400, Math.max(12, W * 0.016)); ctx.fillStyle = '#999';
      ctx.fillText('Made with BizPage', W - 12, H - 12);
    }
    return c;
  }

  function renderPreview() {
    const tpl = $('[data-qr-template]', kit).value;
    const small = build('plain', 0.26);
    if (!small) { qrBox.textContent = 'QR generator could not load. Check your connection.'; return; }
    qrBox.innerHTML = '';
    qrBox.appendChild(small);
    previewCanvas.hidden = tpl === 'plain';
    if (tpl !== 'plain') {
      const big = build(tpl, 0.4);
      previewCanvas.width = big.width;
      previewCanvas.height = big.height;
      previewCanvas.getContext('2d').drawImage(big, 0, 0);
    }
  }
  window.qrcode ? renderPreview() : window.addEventListener('load', renderPreview);
  $('[data-qr-template]', kit).addEventListener('change', renderPreview);
  $('[data-qr-headline]', kit).addEventListener('input', debounce(renderPreview, 250));
  $('[data-qr-download]', kit).addEventListener('click', () => {
    const tpl = $('[data-qr-template]', kit).value;
    const c = build(tpl, 1);
    if (!c) return;
    const a = document.createElement('a');
    a.href = c.toDataURL('image/png');
    a.download = `${editor.dataset.slug}-${tpl}.png`;
    a.click();
  });
  $('[data-qr-print]', kit).addEventListener('click', () => {
    const c = build($('[data-qr-template]', kit).value, 1);
    if (!c) return;
    const w = window.open('', '_blank');
    if (!w) return;
    w.document.write(`<title>Print</title><style>@page{margin:10mm}body{margin:0}img{width:100%;max-width:190mm;display:block;margin:auto}</style><img src="${c.toDataURL('image/png')}">`);
    w.document.close();
    setTimeout(() => w.print(), 400);
  });
}

// Review request tool (G07)
$('[data-copy-btn-2]')?.addEventListener('click', async (e) => {
  try { await navigator.clipboard.writeText($('[data-copy-source-2]').value); e.target.textContent = 'Copied!'; } catch { $('[data-copy-source-2]').select(); }
});
$('[data-review-msg]')?.addEventListener('input', (e) => {
  $('[data-review-wa]').href = 'https://wa.me/?text=' + encodeURIComponent(e.target.value);
});

// ------------------------------------------------------------------ fanwall moderation
document.addEventListener('click', async (e) => {
  const b = e.target.closest('[data-fan-action]');
  if (!b) return;
  const row = b.closest('[data-fan-id]');
  if (b.dataset.fanAction === 'report' && !confirm('Report this post to the BizPage moderation team?')) return;
  const { ok, data } = await api('POST', siteApi(`fanwall/${row.dataset.fanId}`), { action: b.dataset.fanAction });
  toast(ok ? data.message : data.error, ok ? 'ok' : 'err');
  if (ok) setTimeout(() => location.reload(), 400);
});

// ------------------------------------------------------------------ leads inbox + form config
$$('[data-lead-status]').forEach((sel) => sel.addEventListener('change', async () => {
  const id = sel.closest('[data-lead-id]').dataset.leadId;
  const { ok, data } = await api('POST', siteApi(`leads/${id}`), { status: sel.value });
  toast(ok ? 'Status updated' : data.error, ok ? 'ok' : 'err');
}));
$$('[data-lead-note]').forEach((f) => f.addEventListener('submit', async (e) => {
  e.preventDefault();
  const id = f.closest('[data-lead-id]').dataset.leadId;
  const { ok, data } = await api('POST', siteApi(`leads/${id}`), { note: f.note.value });
  toast(ok ? 'Note saved' : data.error, ok ? 'ok' : 'err');
}));
$$('[data-feature-config]').forEach((form) => form.addEventListener('submit', async (e) => {
  e.preventDefault();
  const { ok, data } = await api('POST', siteApi(`feature-config/${form.dataset.featureConfig}`), serialize(form));
  setMsg(form, ok ? data.message : data.error, !ok);
  toast(ok ? data.message : data.error, ok ? 'ok' : 'err');
  if (ok) reloadPreview();
}));

// ------------------------------------------------------------------ billing page
$$('[data-confirm]').forEach((b) => b.addEventListener('click', (e) => { if (!confirm(b.dataset.confirm)) e.preventDefault(); }));
async function updateQuote(form) {
  const out = $('[data-quote]', form);
  const coupon = $('[data-coupon]', form).value.trim();
  const qs = new URLSearchParams({ plan_id: form.dataset.plan, interval: $('[data-interval]', form).value, coupon });
  const { data } = await api('GET', `/api/billing/quote?${qs}`);
  const m = (n) => `${data.currency === 'USD' ? '$' : data.currency + ' '}${Number(n).toFixed(2)}`;
  if (data.error) { out.className = 'small field-err'; out.textContent = data.error; return; }
  out.className = 'small';
  if (data.mode === 'trial') { out.textContent = `🎁 Code applied: ${data.trial_days}-day free trial, no payment.`; return; }
  if (data.mode === 'schedule_downgrade') { out.textContent = 'Takes effect at the end of your current billing period.'; return; }
  const parts = [];
  if (data.discount > 0) parts.push(`promo −${m(data.discount)}`);
  if (data.credit > 0) parts.push(`unused-time credit −${m(data.credit)}`);
  out.textContent = parts.length ? `${parts.join(', ')} → due today ${m(data.amount)}` : '';
}
const billingToggle = $$('[data-billing]');
billingToggle.forEach((btn) => btn.addEventListener('click', () => {
  const yearly = btn.dataset.billing === 'yearly';
  billingToggle.forEach((b) => { b.classList.toggle('is-active', b === btn); b.setAttribute('aria-checked', String(b === btn)); });
  $$('[data-price-monthly]').forEach((el) => { el.hidden = yearly; });
  $$('[data-price-yearly]').forEach((el) => { el.hidden = !yearly; });
  $$('[data-interval]').forEach((i) => { i.value = yearly ? 'year' : 'month'; });
  $$('[data-checkout-form]').forEach((f) => updateQuote(f));
}));
$$('[data-checkout-form]').forEach((f) => {
  $('[data-coupon]', f).addEventListener('input', debounce(() => updateQuote(f), 400));
  updateQuote(f);
});

// ------------------------------------------------------------------ delete site
$('[data-delete-site]')?.addEventListener('submit', async (e) => {
  e.preventDefault();
  const form = e.target;
  if (!confirm('Delete this site permanently?')) return;
  const { ok, data } = await api('POST', siteApi('delete'), { confirm: form.confirm.value.trim() });
  if (!ok) { setMsg(form, data.error, true); return; }
  location.href = data.redirect;
});

// ================================================================== Phase 3
// ------------------------------------------------------------------ live status (editor tab + one-tap toggle on My Sites)
const liveForm = $('[data-live-status]');
if (liveForm) {
  $$('[data-live-preset]', liveForm).forEach((b) => b.addEventListener('click', () => { liveForm.elements.text.value = b.dataset.livePreset; }));
  liveForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    const on = e.submitter?.value === '1';
    const el = liveForm.elements;
    const body = { on: on ? 1 : 0, text: el.text.value, style: el.style.value, hours: el.hours.value };
    const { ok, data } = await api('POST', siteApi('live-status'), body);
    toast(ok ? data.message : data.error, ok ? 'ok' : 'err');
    if (ok) setTimeout(() => location.reload(), 400);
  });
}
$$('[data-live-toggle]').forEach((b) => b.addEventListener('click', async () => {
  const on = b.dataset.on !== '1';
  const { ok, data } = await api('POST', `/api/sites/${b.dataset.liveToggle}/live-status`, { on: on ? 1 : 0 });
  if (!ok) { toast(data.error || 'Open the site editor → Live status to set a status text first.', 'err'); return; }
  b.dataset.on = on ? '1' : '0';
  b.classList.toggle('btn-primary', on);
  b.textContent = on ? '🔴 Live: on' : '⚪ Live status';
  toast(data.message);
}));

// ------------------------------------------------------------------ bookings (confirm / decline) & CRM status
$$('[data-booking-form]').forEach((f) => f.addEventListener('submit', async (e) => {
  e.preventDefault();
  const id = f.closest('[data-booking-id]').dataset.bookingId;
  const { ok, data } = await api('POST', siteApi(`bookings/${id}`), { status: e.submitter?.value, note: f.note.value });
  toast(ok ? data.message : data.error, ok ? 'ok' : 'err');
  if (ok) setTimeout(() => location.reload(), 600);
}));
$$('[data-crm-status]').forEach((sel) => sel.addEventListener('change', async () => {
  const row = sel.closest('[data-crm-id]');
  const path = row.dataset.crmType === 'lead' ? `leads/${row.dataset.crmId}` : `bookings/${row.dataset.crmId}`;
  const { ok, data } = await api('POST', siteApi(path), { status: sel.value });
  toast(ok ? (data.message || 'Updated') : data.error, ok ? 'ok' : 'err');
}));

// ------------------------------------------------------------------ revisions
$('[data-revision-create]')?.addEventListener('click', async () => {
  const label = prompt('Name this restore point (optional):', 'Before changes') ?? null;
  if (label === null) return;
  const { ok, data } = await api('POST', siteApi('revisions'), { label });
  toast(ok ? data.message : data.error, ok ? 'ok' : 'err');
  if (ok) setTimeout(() => location.reload(), 400);
});
$$('[data-revision-restore]').forEach((b) => b.addEventListener('click', async () => {
  if (!confirm('Restore this version? Your current content is saved as a restore point first.')) return;
  b.disabled = true;
  const { ok, data } = await api('POST', siteApi(`revisions/${b.dataset.revisionRestore}/restore`));
  toast(ok ? data.message : data.error, ok ? 'ok' : 'err');
  if (ok) setTimeout(() => location.reload(), 700);
  else b.disabled = false;
}));

// ------------------------------------------------------------------ catalog CSV import (preview → commit)
const csvForm = $('[data-csv-form]');
if (csvForm) {
  const out = $('[data-csv-result]');
  const send = async (mode) => {
    const fd = new FormData(csvForm);
    fd.set('mode', mode);
    fd.append('_csrf', csrf);
    return api('POST', siteApi('catalog-import'), fd, { form: true });
  };
  csvForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    const { ok, data } = await send('preview');
    if (!ok) { out.innerHTML = `<p class="field-err">${esc(data.error)}</p>`; return; }
    const rows = data.preview.map((r) => `<tr><td>${esc(r.category)}</td><td>${esc(r.title)}</td><td class="num">${r.price ?? ''}</td><td>${esc(r.tags.join(', '))}</td><td>${r.is_available ? 'yes' : 'no'}</td></tr>`).join('');
    out.innerHTML = `<p><strong>${data.total}</strong> row(s) found${data.total > 20 ? ' (first 20 shown)' : ''}.</p>
      ${data.errors.length ? `<ul class="small field-err">${data.errors.map((x) => `<li>${esc(x)}</li>`).join('')}</ul>` : ''}
      <div class="table-wrap"><table class="tbl small"><thead><tr><th>Category</th><th>Title</th><th>Price</th><th>Tags</th><th>Available</th></tr></thead>${rows}</table></div>
      <button type="button" class="btn btn-primary" data-csv-commit>Import ${data.total} item(s)</button>`;
    $('[data-csv-commit]', out).addEventListener('click', async (ev) => {
      ev.target.disabled = true;
      const r = await send('commit');
      out.innerHTML = r.ok
        ? `<p class="alert alert-ok">${esc(r.data.message)}</p>${r.data.errors.length ? `<ul class="small">${r.data.errors.map((x) => `<li>${esc(x)}</li>`).join('')}</ul>` : ''}`
        : `<p class="field-err">${esc(r.data.error)}</p>`;
      if (r.ok) reloadPreview();
    });
  });
}

// ------------------------------------------------------------------ duplicate site
$('[data-duplicate-form]')?.addEventListener('submit', async (e) => {
  e.preventDefault();
  const f = e.target;
  const { ok, data } = await api('POST', siteApi('duplicate'), { name: f.elements.name.value, slug: f.elements.slug.value.trim() });
  if (!ok) { setMsg(f, data.error, true); return; }
  toast(data.message);
  location.href = data.redirect;
});

// ------------------------------------------------------------------ share-card generator (G02)
const sc = $('[data-share-cards]');
if (sc && sc.dataset.on === '1') {
  const d = sc.dataset;
  const src = $('[data-sc-source]', sc);
  const itemSel = $('[data-sc-item]', sc);
  const fmt = $('[data-sc-format]', sc);
  const canvas = $('[data-sc-canvas]', sc);
  let items = [];
  const imgCache = new Map();
  const loadImg = (url) => new Promise((res) => {
    if (!url) return res(null);
    if (imgCache.has(url)) return res(imgCache.get(url));
    const i = new Image();
    i.onload = () => { imgCache.set(url, i); res(i); };
    i.onerror = () => res(null);
    i.src = url;
  });
  const fmtDate = (s) => (s ? new Date(s.replace(' ', 'T')).toLocaleString(undefined, { weekday: 'short', day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }) : '');
  const describe = (it) => {
    if (src.value.startsWith('offers')) return { title: it.title, sub: it.code ? `Use code ${it.code}` : (it.ends_at ? `Until ${fmtDate(it.ends_at)}` : 'Limited time offer'), img: it.media_id_url, tag: 'OFFER' };
    if (src.value.startsWith('events')) return { title: it.title, sub: [fmtDate(it.starts_at), it.venue].filter(Boolean).join(' · '), img: it.banner_media_id_url, tag: 'EVENT' };
    return { title: it.title, sub: it.price != null && it.price !== '' ? `${d.currency}${Number(it.price).toLocaleString()}` : '', img: it.media_id_url, tag: 'NEW' };
  };
  async function draw() {
    const it = items[Number(itemSel.value)];
    const W = 1080;
    const H = fmt.value === 'story' ? 1920 : 1080;
    canvas.width = W; canvas.height = H;
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = d.primary; ctx.fillRect(0, 0, W, H);
    if (!it) { ctx.fillStyle = d.ink; ctx.font = '600 48px system-ui'; ctx.textAlign = 'center'; ctx.fillText('Add some content first', W / 2, H / 2); return; }
    const info = describe(it);
    const img = await loadImg(info.img);
    const imgH = fmt.value === 'story' ? 1100 : 620;
    if (img) {
      const s = Math.max(W / img.width, imgH / img.height);
      ctx.drawImage(img, (W - img.width * s) / 2, (imgH - img.height * s) / 2, img.width * s, img.height * s);
      const g = ctx.createLinearGradient(0, imgH - 200, 0, imgH);
      g.addColorStop(0, 'rgba(0,0,0,0)'); g.addColorStop(1, d.primary);
      ctx.fillStyle = g; ctx.fillRect(0, imgH - 200, W, 200);
    }
    const top = img ? imgH + 40 : H * 0.3;
    ctx.textAlign = 'left';
    ctx.fillStyle = d.accent; ctx.fillRect(72, top, 190, 56);
    ctx.fillStyle = '#fff'; ctx.font = '800 34px system-ui'; ctx.fillText(info.tag, 92, top + 40);
    ctx.fillStyle = d.ink; ctx.font = '800 76px system-ui';
    let y = top + 150;
    let line = '';
    for (const w of String(info.title).split(' ')) {
      const t = line ? `${line} ${w}` : w;
      if (ctx.measureText(t).width > W - 144 && line) { ctx.fillText(line, 72, y); line = w; y += 88; } else line = t;
    }
    ctx.fillText(line, 72, y);
    if (info.sub) { ctx.font = '500 44px system-ui'; ctx.globalAlpha = 0.9; ctx.fillText(info.sub, 72, y + 80); ctx.globalAlpha = 1; }
    ctx.font = '700 40px system-ui'; ctx.fillText(d.name, 72, H - 120);
    ctx.font = '400 34px system-ui'; ctx.globalAlpha = 0.85; ctx.fillText(d.host, 72, H - 70); ctx.globalAlpha = 1;
    const logo = await loadImg(d.logo);
    if (logo) { ctx.save(); ctx.beginPath(); ctx.arc(W - 132, H - 112, 60, 0, Math.PI * 2); ctx.clip(); ctx.drawImage(logo, W - 192, H - 172, 120, 120); ctx.restore(); }
  }
  async function loadItems() {
    const { data } = await api('GET', siteApi(`c/${src.value}`));
    items = (data.items || []).filter((i) => Number(i.is_active) !== 0);
    itemSel.innerHTML = items.length ? items.map((it, i) => `<option value="${i}">${esc(it.title)}</option>`).join('') : '<option value="">Nothing yet</option>';
    draw();
  }
  src.addEventListener('change', loadItems);
  itemSel.addEventListener('change', draw);
  fmt.addEventListener('change', draw);
  $('[data-sc-download]', sc).addEventListener('click', () => {
    const a = document.createElement('a');
    a.href = canvas.toDataURL('image/png');
    a.download = `${editor.dataset.slug}-${fmt.value}.png`;
    a.click();
  });
  loadItems();
}

// ================================================================== Phase 4
// ------------------------------------------------------------------ team (M08)
$('[data-member-invite]')?.addEventListener('submit', async (e) => {
  e.preventDefault();
  const f = e.target;
  const { ok, data } = await api('POST', siteApi('members'), { email: f.elements.email.value, role: f.elements.role.value });
  setMsg(f, ok ? data.message : data.error, !ok);
  if (ok) setTimeout(() => location.reload(), 800);
});
$$('[data-member-revoke]').forEach((b) => b.addEventListener('click', async () => {
  if (!confirm('Remove this person from the site?')) return;
  const id = b.closest('[data-member-id]').dataset.memberId;
  const { ok, data } = await api('POST', siteApi(`members/${id}/revoke`));
  toast(ok ? data.message : data.error, ok ? 'ok' : 'err');
  if (ok) b.closest('tr').remove();
}));

// ------------------------------------------------------------------ custom domains (M12)
$('[data-domain-add]')?.addEventListener('submit', async (e) => {
  e.preventDefault();
  const f = e.target;
  const { ok, data } = await api('POST', siteApi('domains'), { hostname: f.elements.hostname.value });
  setMsg(f, ok ? data.message : data.error, !ok);
  if (ok) setTimeout(() => location.reload(), 600);
});
$$('[data-domain-verify]').forEach((b) => b.addEventListener('click', async () => {
  b.disabled = true;
  const id = b.closest('[data-domain-id]').dataset.domainId;
  const { ok, data } = await api('POST', siteApi(`domains/${id}/verify`));
  toast(ok ? data.message : data.error, ok && data.status === 'active' ? 'ok' : 'err');
  setTimeout(() => location.reload(), 900);
}));
$$('[data-domain-remove]').forEach((b) => b.addEventListener('click', async () => {
  if (!confirm('Disconnect this domain? Your page goes back to its BizPage link.')) return;
  const id = b.closest('[data-domain-id]').dataset.domainId;
  const { ok } = await api('POST', siteApi(`domains/${id}/delete`));
  if (ok) location.reload();
}));

// ------------------------------------------------------------------ translations (C32)
$('[data-translations]')?.addEventListener('submit', async (e) => {
  e.preventDefault();
  const f = e.target;
  const items = {};
  $$('[data-tr]', f).forEach((el) => { items[el.dataset.tr] = el.value; });
  const { ok, data } = await api('POST', siteApi('translations'), { lang: f.dataset.lang, items });
  setMsg(f, ok ? data.message : data.error, !ok);
  toast(ok ? data.message : data.error, ok ? 'ok' : 'err');
});

// ------------------------------------------------------------------ newsletter (G09)
$('[data-campaign-form]')?.addEventListener('submit', async (e) => {
  e.preventDefault();
  const f = e.target;
  const btn = $('button', f);
  btn.disabled = true;
  const { ok, data } = await api('POST', siteApi('campaigns'), { subject: f.elements.subject.value, body: f.elements.body.value, link: f.elements.link.value });
  btn.disabled = false;
  setMsg(f, ok ? data.message : data.error, !ok);
  if (ok) setTimeout(() => location.reload(), 1200);
});

// ------------------------------------------------------------------ stamp card PIN (C28)
$('[data-loyalty-rotate]')?.addEventListener('click', async () => {
  if (!confirm('Generate a new code? The old one stops working immediately.')) return;
  const { ok, data } = await api('POST', siteApi('loyalty/rotate'));
  if (ok) { $('.pin-display').textContent = data.pin; toast(data.message); }
});

// ------------------------------------------------------------------ UTM builder (G16)
const utm = $('[data-utm]');
if (utm) {
  const out = $('[data-utm-out]', utm);
  const build = () => {
    const u = new URL(utm.dataset.base);
    $$('[data-utm-in]', utm).forEach((i) => {
      const v = i.value.trim().toLowerCase().replace(/[^a-z0-9_-]+/g, '-').replace(/^-+|-+$/g, '');
      if (v) u.searchParams.set(i.name, v);
    });
    out.value = u.toString();
  };
  $$('[data-utm-in]', utm).forEach((i) => i.addEventListener('input', build));
  $('[data-utm-copy]', utm).addEventListener('click', async (e) => {
    try { await navigator.clipboard.writeText(out.value); e.target.textContent = 'Copied!'; } catch { out.select(); }
  });
}
