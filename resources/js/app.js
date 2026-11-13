import qrcode from 'qrcode-generator';

// Render QR codes for elements with data-qr="<text>" (owner offer page, MFA setup).
function renderQr() {
    document.querySelectorAll('[data-qr]').forEach((el) => {
        const qr = qrcode(0, 'M');
        qr.addData(el.dataset.qr);
        qr.make();
        el.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 2, scalable: true });
        const svg = el.querySelector('svg');
        if (svg) { svg.setAttribute('role', 'img'); svg.setAttribute('aria-label', el.dataset.qrLabel || 'QR code'); }
    });
}

// Copy buttons: data-copy="#selector" or data-copy-text="..."
function bindCopy() {
    document.querySelectorAll('[data-copy], [data-copy-text]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const sel = btn.dataset.copy;
            const text = sel ? (document.querySelector(sel)?.value ?? document.querySelector(sel)?.textContent ?? '') : btn.dataset.copyText;
            try { await navigator.clipboard.writeText(text); } catch { /* clipboard blocked */ }
            const old = btn.textContent; btn.textContent = 'Copied'; setTimeout(() => (btn.textContent = old), 1500);
        });
    });
}

// Mobile navigation drawer
function bindDrawer() {
    const drawer = document.getElementById('drawer');
    const open = document.getElementById('drawer-open');
    const close = document.querySelectorAll('[data-drawer-close]');
    if (!drawer || !open) return;
    const set = (v) => { drawer.dataset.open = v ? 'true' : 'false'; open.setAttribute('aria-expanded', v); if (v) drawer.querySelector('a')?.focus(); };
    open.addEventListener('click', () => set(true));
    close.forEach((c) => c.addEventListener('click', () => set(false)));
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') set(false); });
}

// Prevent double submission on forms marked data-once (duplicate taps)
function bindOnce() {
    document.querySelectorAll('form[data-once]').forEach((f) => {
        f.addEventListener('submit', () => {
            f.querySelectorAll('button[type=submit]').forEach((b) => { b.disabled = true; b.dataset.label = b.textContent; b.textContent = 'Sending…'; });
        });
    });
}

// Live price calculator in the offer editor (display only — server recalculates authoritatively)
function bindCalc() {
    const root = document.querySelector('[data-calc]');
    if (!root) return;
    const input = root.querySelector('input[name=price]');
    const out = document.querySelectorAll('[data-calc-out]');
    const C = +root.dataset.cost, F = +root.dataset.fixed, r = +root.dataset.fee, m = +root.dataset.floor;
    const fmt = (c) => (c < 0 ? '−' : '') + '₱' + (Math.abs(c) / 100).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const update = () => {
        const P = Math.round(parseFloat((input.value || '0').replace(/,/g, '')) * 100) || 0;
        const contrib = Math.floor((P * (10000 - r) - (C + F) * 10000) / 10000);
        const margin = P > 0 ? Math.floor((P * (10000 - r) - (C + F) * 10000) / P) : null;
        const ok = P > 0 && P * (10000 - r - m) >= (C + F) * 10000;
        out.forEach((o) => {
            if (o.dataset.calcOut === 'contribution') o.textContent = root.dataset.missing === '1' ? '—' : fmt(contrib);
            if (o.dataset.calcOut === 'margin') o.textContent = margin === null || root.dataset.missing === '1' ? '—' : (margin / 100).toFixed(2) + '%';
            if (o.dataset.calcOut === 'status') {
                o.textContent = root.dataset.missing === '1' ? 'Costs missing' : ok ? 'Meets floor' : 'Below floor';
                o.className = 'badge ' + (root.dataset.missing === '1' || !ok ? 'badge-red' : 'badge-green');
            }
            if (o.dataset.calcOut === 'preview-price') o.textContent = fmt(P);
        });
    };
    input.addEventListener('input', update);
    update();
}

document.addEventListener('DOMContentLoaded', () => { renderQr(); bindCopy(); bindDrawer(); bindOnce(); bindCalc(); });
