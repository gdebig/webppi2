/**
 * data-table.js — Peningkatan interaktif komponen data-table server-side (DESIGN.md 5.4).
 * Mengirim ulang form secara otomatis saat jumlah baris per halaman diubah (kembali ke halaman 1
 * sambil menjaga kata kunci pencarian & filter aktif).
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
