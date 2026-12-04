/**
 * filters.js — Debounce pencarian 300ms dan sinkronisasi filter query string (FR-LIST-03, FR-LIST-04).
 */
function initFilters() {
  document.querySelectorAll('input[data-debounce-search]').forEach((input) => {
    if (!(input instanceof HTMLInputElement)) return;
    let timer = null;
    input.addEventListener('input', () => {
      if (timer) window.clearTimeout(timer);
      timer = window.setTimeout(() => {
        const form = input.closest('form');
        if (form) form.submit();
      }, 300);
    });
  });

  document.querySelectorAll('select[data-auto-submit]').forEach((sel) => {
    sel.addEventListener('change', () => {
      const form = sel.closest('form');
      if (form) form.submit();
    });
  });
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', initFilters);
} else {
  initFilters();
}
