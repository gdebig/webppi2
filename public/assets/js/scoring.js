/**
 * scoring.js — Bantuan penilaian dosen FAIR2 (DESIGN.md bagian 6.2).
 * - Mendukung seleksi butir portofolio per mata kuliah (hanya butir terpilih yang dihitung).
 * - Saat dicentang: kartu aktif, input P/Q/R/T aktif, otomatis masuk simulasi & autosave.
 * - Saat tidak dicentang: kartu nonaktif, input P/Q/R/T nonaktif, otomatis di-exclude & autosave.
 * - Populasi nilai usulan rubrik & simulasi real-time rekap nilai + kesetaraan huruf mutu.
 * - TIDAK PERNAH mengirim T, rata-rata, atau huruf mutu ke server (sumber kebenaran di server).
 */
function safeParseJson(raw, fallback) {
  try {
    const parsed = JSON.parse(raw || '');
    return parsed ?? fallback;
  } catch {
    return fallback;
  }
}

function initScoringApp() {
  const root = document.getElementById('scoring-app');
  if (!root || root.dataset.scoringInitialized === '1') return;
  root.dataset.scoringInitialized = '1';

  const isLocked = root.dataset.locked === '1';
  const draftUrl = root.dataset.draftUrl || '';
  const currentCourseCode = root.dataset.courseCode || '';
  const csrfMeta = document.querySelector('meta[name="csrf-token"]');
  const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') || '' : '';
  const gradeScale = safeParseJson(root.dataset.gradeScale, []);
  const allCourses = safeParseJson(root.dataset.allCourses, []);

  const statusEl = document.getElementById('autosave-status');
  const countEl = document.getElementById('summary-scored-count');
  const sumTEl = document.getElementById('summary-sum-t');
  const avgEl = document.getElementById('summary-avg-t');
  const letterEl = document.getElementById('summary-letter');
  const alertEl = document.getElementById('scoring-alert');
  const saveBtn = document.getElementById('btn-save-draft');
  const saveBtnTop = document.getElementById('btn-save-draft-top');
  const selectAllBtn = document.getElementById('btn-select-all');
  const unselectAllBtn = document.getElementById('btn-unselect-all');
  const populateBtn = document.getElementById('btn-populate-suggested');

  const simItemsBody = document.getElementById('sim-items-body');
  const simSelectedLabel = document.getElementById('sim-selected-label');
  const simTotalTEl = document.getElementById('sim-total-t');
  const simAvgTEl = document.getElementById('sim-avg-t');
  const simLetterBadge = document.getElementById('sim-letter-badge');
  const simGradeTable = document.getElementById('sim-grade-scale');
  const simCoursesBody = document.getElementById('sim-courses-body');

  const cards = Array.from(root.querySelectorAll('.score-card'));
  const dirtyKeys = new Set();
  let debounceTimer = null;

  function formatId(num) {
    return Number(num).toFixed(2).replace('.', ',');
  }

  function resolveLetter(avg) {
    if (avg === null || avg <= 0) return 'Belum dinilai';
    for (const s of gradeScale) {
      if (avg <= Number(s.upper_bound) + 0.0001) {
        return String(s.letter);
      }
    }
    return gradeScale.length > 0 ? String(gradeScale[gradeScale.length - 1].letter) : 'A';
  }

  function isCardSelected(card) {
    const cb = card.querySelector('.score-select');
    return cb instanceof HTMLInputElement ? cb.checked : true;
  }

  function syncCardVisualState(card) {
    const selected = isCardSelected(card);
    card.classList.toggle('is-selected', selected);
    card.classList.toggle('is-unselected', !selected);

    const badge = card.querySelector('.selection-badge');
    if (badge) {
      badge.textContent = selected ? 'Dipilih' : 'Tidak dihitung';
      badge.className = `badge selection-badge ${selected ? 'text-bg-success' : 'text-bg-secondary'}`;
    }

    card.querySelectorAll('.score-input').forEach((ctrl) => {
      if (ctrl instanceof HTMLSelectElement || ctrl instanceof HTMLInputElement) {
        ctrl.disabled = isLocked || !selected;
      }
    });
  }

  function evaluateCard(card) {
    syncCardVisualState(card);
    const selected = isCardSelected(card);
    const isDirect = card.dataset.direct === '1';
    const tOut = card.querySelector('.card-t-value');
    const warnEl = card.querySelector('.deviation-warning');
    const reasonInput = card.querySelector('.deviation-reason');

    if (!selected) {
      if (tOut) tOut.textContent = '—';
      if (warnEl) warnEl.hidden = true;
      if (reasonInput instanceof HTMLInputElement) reasonInput.required = false;
      const errEl = card.querySelector('.card-error');
      if (errEl) errEl.hidden = true;
      return null;
    }

    if (isDirect) {
      const levelSel = card.querySelector('.score-level');
      const tInput = card.querySelector('.score-direct-t');
      const tVal = tInput ? Number(tInput.value) : 0;
      if (tOut) tOut.textContent = tVal > 0 ? String(tVal) : '—';
      if (tVal > 0 && levelSel && levelSel.value) {
        return {
          formCode: card.dataset.formCode || '',
          title: card.dataset.title || '',
          p: '—',
          q: '—',
          r: '—',
          t: tVal,
        };
      }
      return null;
    }

    const pSel = card.querySelector('.score-p');
    const qSel = card.querySelector('.score-q');
    const rSel = card.querySelector('.score-r');
    const p = pSel ? Number(pSel.value) : 0;
    const q = qSel ? Number(qSel.value) : 0;
    const r = rSel ? Number(rSel.value) : 0;

    const sp = Number(card.dataset.suggestedP || 1);
    const sq = Number(card.dataset.suggestedQ || 1);
    const sr = Number(card.dataset.suggestedR || 1);

    const needsReason = Math.abs(p - sp) >= 2 || Math.abs(q - sq) >= 2 || Math.abs(r - sr) >= 2;
    if (warnEl) {
      warnEl.hidden = !(p !== sp || q !== sq || r !== sr);
    }
    if (reasonInput instanceof HTMLInputElement) {
      reasonInput.required = needsReason;
    }

    if (p >= 1 && p <= 4 && q >= 1 && q <= 4 && r >= 1 && r <= 4) {
      const t = p * q * r;
      if (tOut) tOut.textContent = String(t);
      return {
        formCode: card.dataset.formCode || '',
        title: card.dataset.title || '',
        p: String(p),
        q: String(q),
        r: String(r),
        t,
      };
    }
    if (tOut) tOut.textContent = '—';
    return null;
  }

  function renderSimulation(selectedRows, sum, avg, letter) {
    if (simItemsBody) {
      simItemsBody.textContent = '';
      if (selectedRows.length === 0) {
        const tr = document.createElement('tr');
        const td = document.createElement('td');
        td.colSpan = 6;
        td.textContent = 'Belum ada butir portofolio yang dipilih untuk penilaian mata kuliah ini.';
        tr.appendChild(td);
        simItemsBody.appendChild(tr);
      } else {
        for (const row of selectedRows) {
          const tr = document.createElement('tr');
          const cols = [row.formCode, row.title, row.p, row.q, row.r, String(row.t)];
          cols.forEach((val, idx) => {
            const td = document.createElement('td');
            if (idx >= 2) td.className = 'tabular-nums';
            if (idx === 5) {
              const strong = document.createElement('strong');
              strong.textContent = val;
              td.appendChild(strong);
            } else {
              td.textContent = val;
            }
            tr.appendChild(td);
          });
          simItemsBody.appendChild(tr);
        }
      }
    }

    if (simSelectedLabel) simSelectedLabel.textContent = `${selectedRows.length} butir`;
    if (simTotalTEl) simTotalTEl.textContent = formatId(sum);
    if (simAvgTEl) simAvgTEl.textContent = avg !== null ? formatId(avg) : '—';
    if (simLetterBadge) simLetterBadge.textContent = letter;

    if (simGradeTable) {
      simGradeTable.querySelectorAll('tbody tr').forEach((tr) => {
        const rowLetter = tr.dataset.letter || '';
        const matched = avg !== null && rowLetter === letter;
        tr.classList.toggle('grade-tier-active', matched);
        const statusCell = tr.querySelector('.sim-tier-status');
        if (statusCell) {
          statusCell.textContent = matched ? 'Setara saat ini' : '—';
        }
      });
    }

    if (simCoursesBody) {
      simCoursesBody.textContent = '';
      for (const c of allCourses) {
        const isCurrent = c.code === currentCourseCode;
        const cSelected = isCurrent ? selectedRows.length : c.selected_items;
        const cTotal = isCurrent ? cards.length : c.total_items;
        const cAvg = isCurrent ? avg : c.avg_t;
        const cLetter = isCurrent ? (avg !== null ? letter : null) : c.letter;

        const tr = document.createElement('tr');
        if (isCurrent) tr.className = 'grade-tier-active';

        const tdCode = document.createElement('td');
        const st = document.createElement('strong');
        st.textContent = c.code;
        tdCode.appendChild(st);
        tr.appendChild(tdCode);

        const tdCount = document.createElement('td');
        tdCount.className = 'tabular-nums';
        tdCount.textContent = c.is_pk ? 'PK' : `${cSelected}/${cTotal}`;
        tr.appendChild(tdCount);

        const tdAvg = document.createElement('td');
        tdAvg.className = 'tabular-nums';
        tdAvg.textContent = cAvg !== null ? formatId(cAvg) : '—';
        tr.appendChild(tdAvg);

        const tdLet = document.createElement('td');
        if (cLetter) {
          const badge = document.createElement('span');
          badge.className = 'badge text-bg-primary';
          badge.textContent = cLetter;
          tdLet.appendChild(badge);
        } else {
          tdLet.textContent = '—';
        }
        tr.appendChild(tdLet);

        simCoursesBody.appendChild(tr);
      }
    }
  }

  function recalcSummary() {
    let sum = 0;
    const selectedRows = [];
    for (const card of cards) {
      const evaluated = evaluateCard(card);
      if (evaluated !== null) {
        sum += evaluated.t;
        selectedRows.push(evaluated);
      }
    }
    const scored = selectedRows.length;
    if (countEl) {
      countEl.textContent = `${scored}/${cards.length}`;
    }
    if (sumTEl) {
      sumTEl.textContent = formatId(sum);
    }
    const avg = scored > 0 ? sum / scored : null;
    const letter = resolveLetter(avg);
    if (avgEl) avgEl.textContent = avg !== null ? formatId(avg) : '—';
    if (letterEl) letterEl.textContent = letter;

    renderSimulation(selectedRows, sum, avg, letter);
  }

  function buildPayload(onlyDirty) {
    const items = [];
    for (const card of cards) {
      const key = `${card.dataset.entryType}:${card.dataset.entryId}`;
      if (onlyDirty && !dirtyKeys.has(key)) continue;

      const selected = isCardSelected(card);
      const reasonInput = card.querySelector('.deviation-reason');
      const reason = reasonInput instanceof HTMLInputElement ? reasonInput.value.trim() : '';

      if (card.dataset.direct === '1') {
        const levelSel = card.querySelector('.score-level');
        const tInput = card.querySelector('.score-direct-t');
        items.push({
          entry_type: card.dataset.entryType,
          entry_id: Number(card.dataset.entryId),
          is_selected: selected,
          level: levelSel ? levelSel.value : 'baik',
          t: Number(tInput?.value || 56),
          reason,
        });
      } else {
        const pSel = card.querySelector('.score-p');
        const qSel = card.querySelector('.score-q');
        const rSel = card.querySelector('.score-r');
        // TIDAK PERNAH mengirim T, rata-rata, atau huruf mutu (DESIGN.md 6.2)
        items.push({
          entry_type: card.dataset.entryType,
          entry_id: Number(card.dataset.entryId),
          is_selected: selected,
          p: Number(pSel?.value || card.dataset.suggestedP || 1),
          q: Number(qSel?.value || card.dataset.suggestedQ || 1),
          r: Number(rSel?.value || card.dataset.suggestedR || 1),
          reason,
        });
      }
    }
    return items;
  }

  function setStatus(text) {
    if (statusEl) statusEl.textContent = text;
  }

  function showAlert(msg) {
    if (!alertEl) return;
    alertEl.textContent = msg;
    alertEl.hidden = false;
  }

  function lockUi() {
    root.querySelectorAll('select, input, button').forEach((el) => {
      if (el instanceof HTMLSelectElement || el instanceof HTMLInputElement || el instanceof HTMLButtonElement) {
        el.disabled = true;
      }
    });
  }

  async function sendAutosave(onlyDirty = true) {
    if (isLocked || !draftUrl) return;
    const items = buildPayload(onlyDirty);
    if (items.length === 0) return;

    setStatus('Menyimpan...');
    try {
      const resp = await fetch(draftUrl, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-CSRF-TOKEN': csrfToken,
          'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify({ items }),
      });

      if (resp.status === 401 || resp.status === 419) {
        showAlert('Sesi berakhir, muat ulang halaman. Perubahan terakhir belum tersimpan.');
        setStatus('Gagal (sesi berakhir)');
        return;
      }
      if (resp.status === 403 || resp.status === 409) {
        showAlert('Nilai sudah terkunci dan tidak dapat diubah.');
        lockUi();
        return;
      }
      if (resp.status === 422) {
        const body = await resp.json();
        const errs = body.errors || {};
        cards.forEach((card) => {
          const key = `${card.dataset.entryType}:${card.dataset.entryId}`;
          const errEl = card.querySelector('.card-error');
          if (errEl) {
            errEl.textContent = errs[key] ? errs[key].join(' ') : '';
            errEl.hidden = !errs[key];
          }
        });
        setStatus('Periksa alasan/rentang nilai');
        return;
      }
      if (resp.ok) {
        const body = await resp.json();
        const saved = body.saved || {};
        cards.forEach((card) => {
          const key = `${card.dataset.entryType}:${card.dataset.entryId}`;
          if (saved[key] !== undefined) {
            const tOut = card.querySelector('.card-t-value');
            if (tOut) tOut.textContent = String(saved[key]);
          }
          dirtyKeys.delete(key);
          const errEl = card.querySelector('.card-error');
          if (errEl) errEl.hidden = true;
        });
        if (avgEl) {
          avgEl.textContent = body.avg_t !== null && body.avg_t !== undefined ? formatId(Number(body.avg_t)) : '—';
        }
        if (letterEl) {
          letterEl.textContent = body.letter ? String(body.letter) : 'Belum dinilai';
        }
        if (sumTEl && body.sum_t !== undefined) {
          sumTEl.textContent = formatId(Number(body.sum_t));
        }
        if (countEl && body.selected_items !== undefined) {
          countEl.textContent = `${Number(body.selected_items)}/${cards.length}`;
        }
        setStatus(`Tersimpan ${body.saved_at || ''}`);
      }
    } catch {
      setStatus('Gagal menghubungi server');
    }
  }

  function scheduleAutosave(delayMs = 450) {
    if (isLocked) return;
    if (debounceTimer !== null) {
      window.clearTimeout(debounceTimer);
    }
    debounceTimer = window.setTimeout(() => {
      debounceTimer = null;
      if (dirtyKeys.size > 0) {
        sendAutosave(true);
      }
    }, delayMs);
  }

  // Event delegation pada root agar perubahan checkbox maupun input P/Q/R/T selalu tertangkap
  root.addEventListener('change', (event) => {
    const target = event.target;
    if (!(target instanceof HTMLInputElement || target instanceof HTMLSelectElement)) return;
    const card = target.closest('.score-card');
    if (!card) return;
    const key = `${card.dataset.entryType}:${card.dataset.entryId}`;
    dirtyKeys.add(key);
    recalcSummary();
    scheduleAutosave(450);
  });

  root.addEventListener('input', (event) => {
    const target = event.target;
    if (!(target instanceof HTMLInputElement)) return;
    if (!target.classList.contains('score-direct-t') && !target.classList.contains('deviation-reason')) return;
    const card = target.closest('.score-card');
    if (!card) return;
    const key = `${card.dataset.entryType}:${card.dataset.entryId}`;
    dirtyKeys.add(key);
    recalcSummary();
    scheduleAutosave(800);
  });

  if (selectAllBtn) {
    selectAllBtn.addEventListener('click', () => {
      cards.forEach((card) => {
        const cb = card.querySelector('.score-select');
        if (cb instanceof HTMLInputElement && !cb.disabled) {
          cb.checked = true;
          dirtyKeys.add(`${card.dataset.entryType}:${card.dataset.entryId}`);
        }
      });
      recalcSummary();
      scheduleAutosave(450);
    });
  }

  if (unselectAllBtn) {
    unselectAllBtn.addEventListener('click', () => {
      cards.forEach((card) => {
        const cb = card.querySelector('.score-select');
        if (cb instanceof HTMLInputElement && !cb.disabled) {
          cb.checked = false;
          dirtyKeys.add(`${card.dataset.entryType}:${card.dataset.entryId}`);
        }
      });
      recalcSummary();
      scheduleAutosave(450);
    });
  }

  if (populateBtn) {
    populateBtn.addEventListener('click', () => {
      const anySelected = cards.some((card) => isCardSelected(card));
      cards.forEach((card) => {
        const cb = card.querySelector('.score-select');
        if (!anySelected && cb instanceof HTMLInputElement && !cb.disabled) {
          cb.checked = true;
        }
        if (!isCardSelected(card)) return;

        if (card.dataset.direct === '1') {
          const levelSel = card.querySelector('.score-level');
          const tInput = card.querySelector('.score-direct-t');
          if (levelSel instanceof HTMLSelectElement) levelSel.value = 'baik';
          if (tInput instanceof HTMLInputElement) tInput.value = '56';
        } else {
          const pSel = card.querySelector('.score-p');
          const qSel = card.querySelector('.score-q');
          const rSel = card.querySelector('.score-r');
          if (pSel instanceof HTMLSelectElement) pSel.value = card.dataset.suggestedP || '1';
          if (qSel instanceof HTMLSelectElement) qSel.value = card.dataset.suggestedQ || '1';
          if (rSel instanceof HTMLSelectElement) rSel.value = card.dataset.suggestedR || '1';
        }
        dirtyKeys.add(`${card.dataset.entryType}:${card.dataset.entryId}`);
      });
      recalcSummary();
      setStatus('Nilai usulan dipopulasi, menyimpan...');
      scheduleAutosave(350);
    });
  }

  [saveBtn, saveBtnTop].forEach((btn) => {
    if (btn) {
      btn.addEventListener('click', (e) => {
        e.preventDefault();
        if (debounceTimer !== null) {
          window.clearTimeout(debounceTimer);
          debounceTimer = null;
        }
        sendAutosave(false);
      });
    }
  });

  recalcSummary();

  if (!isLocked) {
    window.setInterval(() => {
      if (dirtyKeys.size > 0) sendAutosave(true);
    }, 30000);

    document.addEventListener('visibilitychange', () => {
      if (document.visibilityState === 'hidden' && dirtyKeys.size > 0) {
        sendAutosave(true);
      }
    });
  }
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', initScoringApp);
} else {
  initScoringApp();
}
