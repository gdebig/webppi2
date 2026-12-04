<?php

declare(strict_types=1);

?>
<div style="margin-bottom:0.75rem;">
    <label for="field-captcha" class="form-label">Kode Keamanan (Captcha) *</label>
    <div style="display:flex;align-items:center;gap:0.5rem;margin-bottom:0.45rem;">
        <img src="/captcha" alt="Kode Captcha" class="captcha-image" width="190" height="54" style="border-radius:6px;border:1px solid #cbd5e1;">
        <button type="button" class="btn btn-sm btn-outline-secondary" data-refresh-captcha="1">Muat ulang</button>
    </div>
    <input id="field-captcha" name="captcha" type="text" class="form-control" maxlength="10" placeholder="Ketik 6 karakter pada gambar" required aria-required="true" autocomplete="off">
</div>
