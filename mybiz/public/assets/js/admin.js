// Admin panel helpers (no inline handlers — CSP friendly).
document.querySelectorAll('[data-confirm]').forEach((el) => el.addEventListener('click', (e) => {
  if (!confirm(el.dataset.confirm)) e.preventDefault();
}));
document.querySelectorAll('[data-autosubmit]').forEach((el) => el.addEventListener('change', () => el.form.submit()));
