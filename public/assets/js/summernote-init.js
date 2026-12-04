/**
 * summernote-init.js — Inisialisasi Summernote 0.9.1 untuk seluruh textarea pada semua peran
 * (Mahasiswa, Dosen, Admin/SuperAdmin) sesuai DESIGN.md 5.2 & SECURITY.md bagian 5.
 *
 * Fitur:
 * - Toolbar aman & berfungsi penuh: bold, italic, underline, clear, ul, ol, link, table, undo, redo
 * - Popover untuk edit/hapus tautan dan tambah/hapus baris & kolom tabel
 * - Paste dibersihkan menjadi teks polos agar tidak menyisipkan gaya berbahaya
 * - Penghitung karakter teks polos & validasi batas/wajib isi per form
 */
function extractPlainText(htmlText) {
  const tmp = document.createElement('div');
  tmp.innerHTML = htmlText || '';
  return (tmp.textContent || '').replace(/\s+/g, ' ').trim();
}

function updateFormSubmitState(form) {
  if (!form) return;
  const submitBtns = form.querySelectorAll('button[type="submit"]');
  const hasOverLimit = form.querySelector('textarea[data-summernote-over="1"]') !== null;
  submitBtns.forEach((btn) => {
    if (btn instanceof HTMLButtonElement && !btn.hasAttribute('data-locked-disabled')) {
      btn.disabled = hasOverLimit;
    }
  });
}

function initSummernoteEditors() {
  const textareas = document.querySelectorAll('textarea:not([data-no-summernote])');
  if (textareas.length === 0) return;

  const jq = window.jQuery;
  const hasSummernote = Boolean(jq && jq.fn && typeof jq.fn.summernote === 'function');

  textareas.forEach((el) => {
    if (!(el instanceof HTMLTextAreaElement)) return;
    if (el.dataset.summernoteReady === '1') return;
    el.dataset.summernoteReady = '1';

    const maxChars = Number(el.dataset.maxChars || 5000);
    const isRequired = el.hasAttribute('required');
    const isDisabled = el.disabled || el.readOnly;
    const minHeight = Number(el.dataset.editorHeight || (el.rows ? Math.max(el.rows * 30, 110) : 160));
    const placeholder = el.getAttribute('placeholder') || '';
    const form = el.closest('form');

    // Simpan status awal disabled tombol submit bawaan (mis. tombol terkunci)
    if (form) {
      form.querySelectorAll('button[type="submit"]').forEach((btn) => {
        if (btn instanceof HTMLButtonElement && btn.disabled) {
          btn.setAttribute('data-locked-disabled', '1');
        }
      });
    }

    // Hapus atribut required asli pada textarea tersembunyi agar browser tidak gagal fokus
    if (hasSummernote && isRequired) {
      el.removeAttribute('required');
      el.dataset.summernoteRequired = '1';
    }

    // Temukan atau buat elemen penghitung karakter & pesan galat validasi
    let counter = el.id ? document.querySelector(`[data-counter-for="${el.id}"]`) : null;
    if (!counter) {
      counter = document.createElement('small');
      counter.className = 'fair-editor-counter';
      el.insertAdjacentElement('afterend', counter);
    }

    const errorBox = document.createElement('div');
    errorBox.className = 'invalid-feedback fair-editor-error';
    errorBox.hidden = true;
    counter.insertAdjacentElement('afterend', errorBox);

    function setError(message) {
      if (message) {
        errorBox.textContent = message;
        errorBox.hidden = false;
      } else {
        errorBox.textContent = '';
        errorBox.hidden = true;
      }
    }

    function syncAndCount(htmlContent) {
      const plain = extractPlainText(htmlContent);
      const len = plain.length;

      // Normalisasi konten kosong Summernote (<p><br></p>) menjadi string kosong
      if (hasSummernote) {
        el.value = len === 0 ? '' : htmlContent;
      }

      if (counter) {
        counter.textContent = `${len.toLocaleString('id-ID')} / ${maxChars.toLocaleString('id-ID')} karakter`;
        counter.style.color = len > maxChars ? '#b91c1c' : '#475569';
      }

      if (len > maxChars) {
        el.dataset.summernoteOver = '1';
        setError(`Panjang teks melebihi batas maksimum ${maxChars.toLocaleString('id-ID')} karakter.`);
      } else {
        delete el.dataset.summernoteOver;
        if (len > 0 || !isRequired) {
          setError('');
        }
      }

      updateFormSubmitState(form);
      return len;
    }

    if (hasSummernote) {
      const $el = jq(el);

      $el.summernote({
        lang: 'id-ID',
        placeholder,
        height: minHeight,
        minHeight: 100,
        dialogsInBody: true,
        dialogsFade: false,
        disableDragAndDrop: true,
        shortcuts: true,
        tabDisable: false,
        toolbar: [
          ['style', ['bold', 'italic', 'underline', 'clear']],
          ['para', ['ul', 'ol']],
          ['insert', ['link', 'table']],
          ['view', ['undo', 'redo']],
        ],
        popover: {
          link: [['link', ['linkDialogShow', 'unlink']]],
          table: [
            ['add', ['addRowDown', 'addRowUp', 'addColLeft', 'addColRight']],
            ['delete', ['deleteRow', 'deleteCol', 'deleteTable']],
          ],
        },
        callbacks: {
          onInit() {
            // Tempatkan counter & errorBox tepat di bawah wadah .note-editor
            const editorFrame = el.nextElementSibling;
            if (editorFrame && editorFrame.classList.contains('note-editor')) {
              editorFrame.insertAdjacentElement('afterend', counter);
              counter.insertAdjacentElement('afterend', errorBox);
            }
            syncAndCount($el.summernote('code'));
          },
          onChange(contents) {
            syncAndCount(contents);
          },
          onBlur() {
            syncAndCount($el.summernote('code'));
          },
          onPaste(e) {
            const orig = e.originalEvent || e;
            const clipboard = orig.clipboardData || window.clipboardData;
            if (!clipboard) return;
            const plainText = clipboard.getData('text/plain');
            if (typeof plainText === 'string') {
              e.preventDefault();
              $el.summernote('insertText', plainText);
            }
          },
        },
      });

      if (isDisabled) {
        $el.summernote('disable');
      }

      if (form) {
        form.addEventListener(
          'submit',
          (event) => {
            const htmlCode = $el.summernote('code');
            const len = syncAndCount(htmlCode);
            if (isRequired && len === 0) {
              event.preventDefault();
              event.stopImmediatePropagation();
              setError('Bagian ini wajib diisi.');
              $el.summernote('focus');
              return;
            }
            if (len > maxChars) {
              event.preventDefault();
              event.stopImmediatePropagation();
              $el.summernote('focus');
            }
          },
          true
        );
      }
    } else {
      // Fallback bila library Summernote tidak tersedia
      el.addEventListener('input', () => syncAndCount(el.value));
      syncAndCount(el.value);
    }
  });
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', initSummernoteEditors);
} else {
  initSummernoteEditors();
}
