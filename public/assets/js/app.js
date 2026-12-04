// Modul ES utama FAIR2 (tanpa inline script / tanpa on* handler, patuh CSP ketat)
function initAppScripts() {
  // Dialog konfirmasi untuk form berbahaya (data-confirm)
  document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
      const msg = form.getAttribute('data-confirm') || 'Yakin melanjutkan aksi ini?';
      if (!window.confirm(msg)) {
        event.preventDefault();
      }
    });
  });

  // Toggle detail collapse sederhana (data-toggle-target)
  document.querySelectorAll('[data-toggle-target]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const selector = btn.getAttribute('data-toggle-target');
      if (!selector) return;
      const target = document.querySelector(selector);
      if (target) {
        target.hidden = !target.hidden;
      }
    });
  });

  // Checkbox pilih semua pada tabel penugasan dosen
  const selectAll = document.querySelector('[data-select-all]');
  if (selectAll instanceof HTMLInputElement) {
    selectAll.addEventListener('change', () => {
      document.querySelectorAll('input[name="student_ids[]"]').forEach((cb) => {
        if (cb instanceof HTMLInputElement) {
          cb.checked = selectAll.checked;
        }
      });
    });
  }

  // Muat ulang gambar captcha lokal tanpa reload halaman
  document.querySelectorAll('[data-refresh-captcha]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const container = btn.closest('div');
      const img = container ? container.querySelector('img.captcha-image') : document.querySelector('img.captcha-image');
      if (img instanceof HTMLImageElement) {
        img.src = `/captcha?t=${Date.now()}`;
      }
    });
  });

  // Auto-logout saat pengguna tidak aktif melebihi batas (default 30 menit / 1800 detik)
  const idleTimeoutSeconds = Number(document.body.dataset.idleTimeout || 0);
  if (idleTimeoutSeconds > 0) {
    const idleLimitMs = idleTimeoutSeconds * 1000;
    const storageKey = 'fair2_last_activity_ms';
    let lastActivity = Date.now();
    let loggedOut = false;

    const persistActivity = (now) => {
      lastActivity = now;
      try {
        window.localStorage.setItem(storageKey, String(now));
      } catch {
        // Abaikan bila localStorage tidak tersedia
      }
    };

    const readLatestActivity = () => {
      try {
        const stored = Number(window.localStorage.getItem(storageKey) || 0);
        if (stored > lastActivity) {
          lastActivity = stored;
        }
      } catch {
        // Abaikan
      }
      return lastActivity;
    };

    persistActivity(Date.now());

    let lastThrottle = 0;
    const onActivity = () => {
      if (loggedOut) return;
      const now = Date.now();
      if (now - lastThrottle < 3000) return;
      lastThrottle = now;
      persistActivity(now);
    };

    ['mousemove', 'mousedown', 'keydown', 'scroll', 'touchstart', 'click'].forEach((evt) => {
      window.addEventListener(evt, onActivity, { passive: true });
    });

    const triggerIdleLogout = () => {
      if (loggedOut) return;
      loggedOut = true;

      const csrfMeta = document.querySelector('meta[name="csrf-token"]');
      const token = csrfMeta ? csrfMeta.getAttribute('content') || '' : '';
      if (token !== '') {
        const form = document.createElement('form');
        form.method = 'post';
        form.action = '/logout';
        const tokInput = document.createElement('input');
        tokInput.type = 'hidden';
        tokInput.name = '_token';
        tokInput.value = token;
        const reasonInput = document.createElement('input');
        reasonInput.type = 'hidden';
        reasonInput.name = 'reason';
        reasonInput.value = 'idle';
        form.appendChild(tokInput);
        form.appendChild(reasonInput);
        document.body.appendChild(form);
        form.submit();
        return;
      }

      window.location.assign('/login');
    };

    const checkIdle = () => {
      if (loggedOut) return;
      if (Date.now() - readLatestActivity() >= idleLimitMs) {
        triggerIdleLogout();
      }
    };

    window.setInterval(checkIdle, 15000);
    document.addEventListener('visibilitychange', () => {
      if (!document.hidden) {
        checkIdle();
      }
    });
  }
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', initAppScripts);
} else {
  initAppScripts();
}
