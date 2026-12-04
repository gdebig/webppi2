/**
 * data-table.js — Peningkatan interaktif komponen data-table server-side (DESIGN.md 5.4).
 */
function initDataTableControls() {
  document.querySelectorAll('.data-table-per-page').forEach((sel) => {
    sel.addEventListener('change', () => {
      const form = sel.closest('form');
      if (form) {
        const pageInput = form.querySelector('input[name="page"]');
        if (pageInput instanceof HTMLInputElement) {
          pageInput.value = '1';
        }
        form.submit();
      }
    });
  });
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', initDataTableControls);
} else {
  initDataTableControls();
}
