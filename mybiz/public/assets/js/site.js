// BizPage public page — progressive enhancement only; the page works without JS.
(() => {
  'use strict';
  const body = document.body;
  const slug = body.dataset.slug;
  const preview = body.dataset.preview === '1';
  const api = (path, data) => fetch(`/api/public/${encodeURIComponent(slug)}/${path}`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
    body: JSON.stringify(data || {}),
    credentials: 'same-origin',
  }).then(async (r) => ({ ok: r.ok, data: await r.json().catch(() => ({})) }));

  const store = {
    get(k) { try { return JSON.parse(localStorage.getItem(k) || 'null'); } catch { return null; } },
    set(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch { /* private mode */ } },
  };

  // ---- analytics (beacon; skipped in preview)
  const track = (type, extra = {}) => {
    if (preview) return;
    const params = new URLSearchParams(location.search);
    const payload = JSON.stringify({ type, src: params.get('src') || params.get('utm_source') || '', campaign: params.get('utm_campaign') || '', ref: document.referrer, ...extra });
    const url = `/api/public/${encodeURIComponent(slug)}/track`;
    if (navigator.sendBeacon) navigator.sendBeacon(url, new Blob([payload], { type: 'application/json' }));
    else fetch(url, { method: 'POST', body: payload, headers: { 'Content-Type': 'application/json' }, keepalive: true });
  };
  track('view');
  document.addEventListener('click', (e) => {
    const a = e.target.closest('[data-track]');
    if (a) track(a.dataset.track, a.dataset.meta ? { id: Number(a.dataset.meta) } : {});
  });

  // ---- likes (state remembered per browser)
  const likedKey = `bp_likes_${slug}`;
  const liked = new Set(store.get(likedKey) || []);
  document.querySelectorAll('[data-like]').forEach((btn) => {
    const key = `${btn.dataset.like}:${btn.dataset.id}`;
    if (liked.has(key)) btn.setAttribute('aria-pressed', 'true');
    btn.addEventListener('click', async () => {
      if (preview) return;
      btn.disabled = true;
      const { ok, data } = await api('react', { target_type: btn.dataset.like, target_id: Number(btn.dataset.id) });
      btn.disabled = false;
      if (!ok) return;
      btn.setAttribute('aria-pressed', String(data.liked));
      btn.querySelector('.like-count').textContent = data.count || '';
      data.liked ? liked.add(key) : liked.delete(key);
      store.set(likedKey, [...liked]);
    });
  });

  // ---- visitor identity (V01) + captcha for anonymous posts
  const loginMode = body.dataset.visitorLogin || '';
  let me = { signed_in: false };
  const meReady = document.querySelector('[data-visitor-slot]')
    ? fetch(`/api/public/${encodeURIComponent(slug)}/me`, { credentials: 'same-origin' }).then((r) => r.json()).then((d) => { me = d; }).catch(() => {})
    : Promise.resolve();

  async function loadCaptcha(form) {
    const slot = form.querySelector('[data-captcha-slot]');
    if (!slot || preview) return;
    if (me.signed_in && !form.matches('[data-public-form="lead"], [data-public-form="booking"]')) { slot.innerHTML = ''; return; }
    const r = await fetch(`/api/public/${encodeURIComponent(slug)}/captcha`, { credentials: 'same-origin' }).then((x) => x.json()).catch(() => null);
    if (!r) return;
    slot.innerHTML = '';
    const label = document.createElement('label');
    label.textContent = `Quick check: ${r.question} `;
    const input = Object.assign(document.createElement('input'), { name: 'captcha_answer', inputMode: 'numeric', required: true, autocomplete: 'off', maxLength: 3 });
    label.appendChild(input);
    slot.append(label, Object.assign(document.createElement('input'), { type: 'hidden', name: 'captcha_token', value: r.token }));
  }

  function renderVisitor(form) {
    const slot = form.querySelector('[data-visitor-slot]');
    if (!slot) return;
    const back = encodeURIComponent(slug);
    if (me.signed_in) {
      slot.innerHTML = '';
      const p = document.createElement('p');
      p.className = 'fine';
      p.textContent = `Posting as ${me.name} ✓ `;
      const out = Object.assign(document.createElement('a'), { href: `/auth/visitor/logout?slug=${back}`, textContent: 'Sign out' });
      p.appendChild(out);
      slot.appendChild(p);
      form.querySelectorAll('[data-anon-only]').forEach((el) => { el.hidden = true; });
    } else {
      form.querySelectorAll('[data-anon-only] input').forEach((i) => { i.required = true; });
      if (loginMode) {
        slot.innerHTML = `<p class="fine"><a class="btn-sm" href="/auth/visitor/start?slug=${back}">${loginMode === 'google' ? 'Sign in with Google' : 'Sign in'}</a> for a verified badge — or continue below.</p>`;
      }
    }
  }

  const prepared = new WeakSet();
  async function prepare(form) {
    if (prepared.has(form)) return;
    prepared.add(form);
    await meReady;
    renderVisitor(form);
    loadCaptcha(form);
  }
  document.querySelectorAll('[data-review-form], [data-public-form]').forEach((form) => {
    const wrap = form.closest('details');
    if (wrap) wrap.addEventListener('toggle', () => wrap.open && prepare(form));
    else form.addEventListener('focusin', () => prepare(form), { once: true });
  });

  // Multipart bodies keep the attribution parameter (?src=) the JSON path sends.
  function multipartBody(form) {
    const fd = new FormData(form);
    fd.append('src', new URLSearchParams(location.search).get('src') || '');
    return fd;
  }
  async function submitPublic(form, endpoint, multipart) {
    const msg = form.querySelector('.form-msg');
    const btn = form.querySelector('button[type=submit]');
    btn.disabled = true;
    let res;
    if (multipart) {
      res = await fetch(`/api/public/${encodeURIComponent(slug)}/${endpoint}`, { method: 'POST', body: multipartBody(form), credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .then(async (r) => ({ ok: r.ok, data: await r.json().catch(() => ({})) }));
    } else {
      const payload = Object.fromEntries(new FormData(form));
      payload.src = new URLSearchParams(location.search).get('src') || '';
      res = await api(endpoint, payload);
    }
    btn.disabled = false;
    msg.textContent = res.ok ? res.data.message : (res.data.error || 'Something went wrong.');
    if (res.ok) form.reset();
    if (res.ok || res.data.captcha) loadCaptcha(form); // tokens are single-use
  }
  document.querySelectorAll('[data-review-form]').forEach((form) => form.addEventListener('submit', (e) => { e.preventDefault(); submitPublic(form, 'review', true); }));
  document.querySelectorAll('[data-public-form="fanwall"]').forEach((form) => form.addEventListener('submit', (e) => { e.preventDefault(); submitPublic(form, 'fanwall', true); }));
  document.querySelectorAll('[data-public-form="lead"]').forEach((form) => form.addEventListener('submit', (e) => { e.preventDefault(); submitPublic(form, 'lead', false); }));
  document.querySelectorAll('[data-public-form="booking"]').forEach((form) => form.addEventListener('submit', (e) => { e.preventDefault(); submitPublic(form, 'booking', false); }));

  // ---- review request deep link (?review=1) opens the review form (G07)
  if (new URLSearchParams(location.search).get('review') === '1') {
    const d = document.querySelector('.sec-reviews details');
    if (d) { d.open = true; d.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
  }

  // ---- offers: claim code + live countdown
  document.querySelectorAll('[data-claim]').forEach((box) => {
    box.querySelector('[data-claim-btn]').addEventListener('click', async (e) => {
      e.target.disabled = true;
      const { ok, data } = await api('claim', { id: Number(box.dataset.claim) });
      if (!ok) { e.target.textContent = data.error || 'Unavailable'; return; }
      const code = box.querySelector('.claim-code');
      code.textContent = data.code;
      code.hidden = false;
      e.target.hidden = true;
      box.querySelector('[data-claims]').textContent = `${data.claims} claimed · show this code at checkout`;
      try { navigator.clipboard.writeText(data.code); } catch { /* optional */ }
    });
  });
  const countdowns = [...document.querySelectorAll('[data-countdown]')];
  const tick = () => {
    const now = Date.now() / 1000;
    countdowns.forEach((el) => {
      const left = Number(el.dataset.countdown) - now;
      if (left <= 0) { el.textContent = 'This offer has ended'; el.closest('.offer')?.classList.add('is-ended'); return; }
      const dd = Math.floor(left / 86400), h = Math.floor((left % 86400) / 3600), m = Math.floor((left % 3600) / 60), s = Math.floor(left % 60);
      el.textContent = `⏳ Ends in ${dd ? dd + 'd ' : ''}${h}h ${String(m).padStart(2, '0')}m ${String(s).padStart(2, '0')}s`;
    });
  };
  if (countdowns.length) { tick(); setInterval(tick, 1000); }

  // ---- announcement popup: once per visitor per announcement version
  const pop = document.querySelector('[data-announce-popup]');
  if (pop && !preview) {
    const key = `bp_ann_${slug}_${pop.dataset.announcePopup}`;
    if (!store.get(key)) { setTimeout(() => pop.showModal(), 800); pop.addEventListener('close', () => store.set(key, 1)); }
  } else if (pop && preview) {
    pop.showModal();
  }

  // ---- share
  const shareDlg = document.getElementById('share-dlg');
  document.querySelectorAll('[data-share]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const url = btn.dataset.url;
      const title = btn.dataset.title;
      track('share');
      if (navigator.share) {
        try { await navigator.share({ title, url }); return; } catch { /* cancelled → fall back */ }
      }
      const enc = encodeURIComponent(url);
      const t = encodeURIComponent(title);
      shareDlg.querySelector('[data-share-to=whatsapp]').href = `https://wa.me/?text=${t}%20${enc}`;
      shareDlg.querySelector('[data-share-to=facebook]').href = `https://www.facebook.com/sharer/sharer.php?u=${enc}`;
      shareDlg.querySelector('[data-share-to=x]').href = `https://twitter.com/intent/tweet?url=${enc}&text=${t}`;
      shareDlg.querySelector('[data-copy]').onclick = async (ev) => {
        try { await navigator.clipboard.writeText(url); ev.target.textContent = 'Copied!'; } catch { prompt('Copy this link', url); }
      };
      shareDlg.showModal();
    });
  });

  // ---- report abuse
  const reportDlg = document.getElementById('report-dlg');
  document.querySelectorAll('[data-report]').forEach((b) => b.addEventListener('click', () => reportDlg.showModal()));
  reportDlg?.querySelector('[data-close]')?.addEventListener('click', () => reportDlg.close());
  reportDlg?.querySelector('[data-report-form]')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const form = e.target;
    const msg = form.querySelector('.form-msg');
    if (preview) { msg.textContent = 'Reporting is disabled in preview.'; return; }
    const { ok, data } = await api('report', Object.fromEntries(new FormData(form)));
    msg.textContent = ok ? data.message : (data.error || 'Something went wrong.');
    if (ok) { form.reset(); setTimeout(() => reportDlg.close(), 1500); }
  });

  // ---- gallery lightbox
  const lb = document.getElementById('lightbox');
  document.querySelectorAll('[data-lightbox] a').forEach((a) => {
    a.addEventListener('click', (e) => {
      e.preventDefault();
      lb.querySelector('img').src = a.href;
      lb.querySelector('img').alt = a.dataset.caption || '';
      lb.querySelector('.lb-cap').textContent = a.dataset.caption || '';
      lb.showModal();
    });
  });
  lb?.addEventListener('click', (e) => { if (e.target === lb) lb.close(); });

  // ---- highlight active anchor in sticky nav
  const links = [...document.querySelectorAll('.anchors a')];
  if ('IntersectionObserver' in window && links.length) {
    const map = new Map(links.map((l) => [l.getAttribute('href').slice(1), l]));
    const io = new IntersectionObserver((entries) => {
      entries.forEach((en) => {
        if (en.isIntersecting) {
          links.forEach((l) => l.classList.remove('is-active'));
          const l = map.get(en.target.id);
          if (l) { l.classList.add('is-active'); l.scrollIntoView({ block: 'nearest', inline: 'nearest' }); }
        }
      });
    }, { rootMargin: '-40% 0px -55% 0px' });
    map.forEach((_, id) => { const el = document.getElementById(id); if (el) io.observe(el); });
  }

  // ---- Phase 3: click-to-load third-party embeds (videos, Instagram, Facebook) — no cookies until tapped
  const ALLOWED = /^https:\/\/(www\.youtube-nocookie\.com|player\.vimeo\.com|www\.instagram\.com|www\.facebook\.com)\//;
  const mountFrame = (holder, src, height) => {
    if (!ALLOWED.test(src)) return;
    const f = document.createElement('iframe');
    Object.assign(f, { src, title: 'Embedded content', loading: 'lazy', allow: 'autoplay; encrypted-media; picture-in-picture; fullscreen', allowFullscreen: true });
    f.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');
    if (height) f.style.height = `${height}px`;
    holder.replaceChildren(f);
    holder.classList.add('is-loaded');
  };
  document.querySelectorAll('.video-facade').forEach((b) => b.addEventListener('click', () => mountFrame(b.parentElement, b.dataset.embed)));
  document.querySelectorAll('.embed-facade').forEach((box) => box.querySelector('button').addEventListener('click', () => mountFrame(box, box.dataset.embed, Number(box.dataset.embedH) || 500)));

  // ---- big countdown (C30)
  const big = document.querySelector('[data-bigcount]');
  if (big) {
    const target = Number(big.dataset.bigcount);
    const set = (u, v) => { big.querySelector(`[data-u="${u}"]`).textContent = String(v).padStart(2, '0'); };
    const step = () => {
      const left = Math.max(0, target - Date.now() / 1000);
      if (left === 0) { big.outerHTML = `<p class="bc-after">${(big.dataset.after || '🎉').replace(/[<>&]/g, '')}</p>`; return; }
      set('d', Math.floor(left / 86400)); set('h', Math.floor((left % 86400) / 3600)); set('m', Math.floor((left % 3600) / 60)); set('s', Math.floor(left % 60));
      setTimeout(step, 1000);
    };
    step();
  }

  // ---- booking form: check-out must follow check-in
  document.querySelectorAll('[data-public-form="booking"]').forEach((f) => {
    const a = f.querySelector('[name=date]');
    const b = f.querySelector('[name=end_date]');
    if (a && b) a.addEventListener('change', () => { b.min = a.value; if (b.value && b.value <= a.value) b.value = ''; });
  });

  // ================================================================ Phase 4
  // ---- language switcher (C32)
  document.querySelector('[data-lang-switch]')?.addEventListener('change', (e) => { location.href = e.target.value; });

  // ---- follow (V04)
  const followDlg = document.getElementById('follow-dlg');
  document.querySelectorAll('[data-follow]').forEach((b) => b.addEventListener('click', () => followDlg?.showModal()));
  followDlg?.querySelector('[data-close]')?.addEventListener('click', () => followDlg.close());
  followDlg?.querySelector('[data-follow-form]')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const f = e.target;
    const msg = f.querySelector('.form-msg');
    if (preview) { msg.textContent = 'Disabled in preview.'; return; }
    const { ok, data } = await api('follow', Object.fromEntries(new FormData(f)));
    msg.textContent = ok ? data.message : (data.error || 'Something went wrong.');
    if (ok) { f.reset(); setTimeout(() => followDlg.close(), 2000); }
  });

  // ---- save / favourite (V02)
  const saveBtn = document.querySelector('[data-save]');
  if (saveBtn && !preview) {
    const label = saveBtn.querySelector('span');
    const orig = label.textContent;
    const setSaved = (s) => { saveBtn.setAttribute('aria-pressed', String(s)); label.textContent = s ? saveBtn.dataset.labelSaved : orig; };
    fetch(`/api/public/${encodeURIComponent(slug)}/saved`, { credentials: 'same-origin' }).then((r) => r.json()).then((d) => setSaved(!!d.saved)).catch(() => {});
    saveBtn.addEventListener('click', async () => {
      const { ok, data } = await api('save', {});
      if (!ok && data.login && loginMode) { location.href = `/auth/visitor/start?slug=${encodeURIComponent(slug)}`; return; }
      if (ok) setSaved(data.saved);
    });
  }

  // ---- polls (C29): one vote per visitor, live results
  document.querySelectorAll('[data-poll]').forEach((form) => {
    const key = `bp_poll_${form.dataset.poll}`;
    const showResults = (results) => {
      const total = results.reduce((a, b) => a + b, 0);
      form.querySelectorAll('.poll-opt').forEach((lab, i) => {
        const pct = total ? Math.round(results[i] / total * 100) : 0;
        lab.style.setProperty('--p', `${pct}%`);
        lab.querySelector('[data-pct]').textContent = `${pct}%`;
      });
      form.querySelector('[data-poll-total]').textContent = `${total} vote${total === 1 ? '' : 's'}`;
      form.classList.add('has-voted');
      form.querySelectorAll('input, button').forEach((x) => { x.disabled = true; });
    };
    if (store.get(key) !== null) form.classList.add('has-voted');
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const opt = form.querySelector('input[name=option]:checked');
      if (!opt || preview) return;
      const { ok, data } = await api('vote', { poll: Number(form.dataset.poll), option: Number(opt.value) });
      if (ok) { store.set(key, Number(opt.value)); showResults(data.results); }
    });
  });

  // ---- stamp card (C28)
  const loyal = document.querySelector('[data-loyalty]');
  if (loyal && !preview) {
    const paint = (n) => loyal.querySelectorAll('.stamp').forEach((s, i) => s.classList.toggle('is-on', i < n));
    fetch(`/api/public/${encodeURIComponent(slug)}/loyalty`, { credentials: 'same-origin' }).then((r) => r.json()).then((d) => paint(d.stamps || 0)).catch(() => {});
    loyal.querySelector('[data-loyalty-form]').addEventListener('submit', async (e) => {
      e.preventDefault();
      const msg = loyal.querySelector('[data-loyalty-msg]');
      const { ok, data } = await api('loyalty', { pin: e.target.pin.value });
      if (!ok) { msg.textContent = data.error || 'Something went wrong.'; return; }
      e.target.reset();
      if (data.reward_unlocked) { paint(Number(loyal.dataset.needed)); msg.textContent = `🎉 Card complete! Show this screen to claim: ${data.reward}`; setTimeout(() => paint(0), 8000); }
      else { paint(data.stamps); msg.textContent = `Stamp added — ${data.needed - data.stamps} to go!`; }
    });
  }

  // ---- UPI QR (C33) — library is loaded by the payments section only
  const upi = document.querySelector('[data-upi-qr]');
  if (upi) {
    const drawUpi = () => {
      if (!window.qrcode) return;
      const qr = window.qrcode(0, 'M');
      qr.addData(upi.dataset.upiQr);
      qr.make();
      upi.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 2, scalable: true });
    };
    window.qrcode ? drawUpi() : window.addEventListener('load', drawUpi);
  }

  // ---- installable page (V05)
  if (body.dataset.pwa === '1' && 'serviceWorker' in navigator) {
    window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
  }

  // ---- G15: analytics / ad tags, loaded only after consent (privacy NFR)
  const tagsRaw = body.dataset.tags;
  if (tagsRaw && !preview) {
    let tags = {};
    try { tags = JSON.parse(tagsRaw); } catch { tags = {}; }
    const consentKey = 'bp_consent';
    const loadScript = (src) => { const s = document.createElement('script'); s.async = true; s.src = src; document.head.appendChild(s); };
    const loadTags = () => {
      window.dataLayer = window.dataLayer || [];
      if (tags.ga4 && /^G-[A-Z0-9]+$/.test(tags.ga4)) {
        window.gtag = function gtag() { window.dataLayer.push(arguments); };
        window.gtag('js', new Date());
        window.gtag('config', tags.ga4, { anonymize_ip: true });
        loadScript(`https://www.googletagmanager.com/gtag/js?id=${encodeURIComponent(tags.ga4)}`);
      }
      if (tags.gtm && /^GTM-[A-Z0-9]+$/.test(tags.gtm)) {
        window.dataLayer.push({ 'gtm.start': Date.now(), event: 'gtm.js' });
        loadScript(`https://www.googletagmanager.com/gtm.js?id=${encodeURIComponent(tags.gtm)}`);
      }
      if (tags.pixel && /^\d+$/.test(tags.pixel)) {
        const fbq = function fbq() { fbq.callMethod ? fbq.callMethod.apply(fbq, arguments) : fbq.queue.push(arguments); };
        fbq.queue = []; fbq.loaded = true; fbq.version = '2.0'; fbq.push = fbq;
        window.fbq = window._fbq = fbq;
        loadScript('https://connect.facebook.net/en_US/fbevents.js');
        fbq('init', tags.pixel);
        fbq('track', 'PageView');
      }
      // Forward our own click events to the tags.
      document.addEventListener('click', (e) => {
        const a = e.target.closest('[data-track]');
        if (!a) return;
        if (window.gtag) window.gtag('event', `bizpage_${a.dataset.track}`);
        if (window.fbq && ['call', 'whatsapp', 'directions'].includes(a.dataset.track)) window.fbq('track', 'Contact');
      });
    };
    const banner = document.querySelector('[data-consent]');
    const choice = store.get(consentKey);
    if (choice === 'yes') loadTags();
    else if (choice === null && banner) {
      banner.hidden = false;
      banner.querySelector('[data-consent-yes]').addEventListener('click', () => { store.set(consentKey, 'yes'); banner.hidden = true; loadTags(); });
      banner.querySelector('[data-consent-no]').addEventListener('click', () => { store.set(consentKey, 'no'); banner.hidden = true; });
    }
  }
})();
