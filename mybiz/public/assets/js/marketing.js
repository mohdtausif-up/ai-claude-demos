// Plans page: monthly / yearly price toggle.
document.querySelectorAll('[data-billing]').forEach((btn) => {
  btn.addEventListener('click', () => {
    const yearly = btn.dataset.billing === 'yearly';
    document.querySelectorAll('[data-billing]').forEach((b) => {
      b.classList.toggle('is-active', b === btn);
      b.setAttribute('aria-checked', String(b === btn));
    });
    document.querySelectorAll('[data-price-monthly]').forEach((el) => { el.hidden = yearly; });
    document.querySelectorAll('[data-price-yearly]').forEach((el) => { el.hidden = !yearly; });
  });
});

// Help centre: "Was this helpful?"
document.querySelectorAll('[data-help-feedback]').forEach((box) => {
  box.querySelectorAll('[data-helpful]').forEach((b) => b.addEventListener('click', () => {
    const fd = new FormData();
    fd.append('helpful', b.dataset.helpful);
    fetch(`/help/${encodeURIComponent(box.dataset.helpFeedback)}/feedback`, { method: 'POST', body: fd, credentials: 'same-origin' }).catch(() => {});
    box.querySelectorAll('[data-helpful]').forEach((x) => { x.hidden = true; });
    box.querySelector('[data-help-thanks]').hidden = false;
  }));
});
