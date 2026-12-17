{{-- Style and behaviour of the picture boxes (_entity-image). Printed once per page. Pages
     whose boxes sit inside lazily rendered <template>s include this at page level, before the
     templates, so the script exists when the boxes appear. All handlers are delegated. --}}
@once
    <style>
        .pdtimg { display:flex; gap:14px; align-items:flex-start; }
        .pdtimg-thumb { flex:none; width:140px; height:110px; border:1px solid var(--line, #e2e8f0); border-radius:8px; background:#fff;
                        display:flex; align-items:center; justify-content:center; overflow:hidden; }
        .pdtimg-thumb img { max-width:100%; max-height:110px; object-fit:contain; display:block; }
        .pdtimg.is-compact .pdtimg-thumb { width:84px; height:64px; }
        .pdtimg.is-compact .pdtimg-thumb img { max-height:64px; }
        .pdtimg-body { min-width:0; flex:1; }
        .pdtimg-form { display:flex; flex-wrap:wrap; gap:8px; align-items:center; }
        .pdtimg-form input[type=file] { max-width:100%; }
        .pdtimg.is-busy { opacity:.55; pointer-events:none; }
        @media (max-width: 480px) { .pdtimg:not(.is-compact) { flex-direction:column; } }
    </style>
    <script>
        (function () {
            // Upload / remove in the background and swap in the box the server renders back.
            document.addEventListener('submit', async function (e) {
                const form = e.target.closest && e.target.closest('form.js-img-form');
                if (!form || !window.fetch || !window.FormData) return;
                e.preventDefault();
                if (form.dataset.confirm && !confirm(form.dataset.confirm)) return;
                const box = form.closest('.js-img-box');
                box && box.classList.add('is-busy');
                let msg = null;
                try {
                    const res = await fetch(form.action, {
                        method: 'POST', body: new FormData(form),
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin',
                    });
                    const data = await res.json().catch(() => ({}));
                    if (data.html && box) {
                        const tmp = document.createElement('div');
                        tmp.innerHTML = data.html.trim();
                        // Keep only the box itself (the assets partial prints nothing twice).
                        const fresh = tmp.querySelector('.js-img-box');
                        if (fresh) { box.replaceWith(fresh); return; }
                    }
                    msg = (data.errors && data.errors.image && data.errors.image[0]) || data.message || ('Upload failed (' + res.status + ').');
                } catch (err) {
                    msg = 'Upload failed: ' + err.message;
                }
                box && box.classList.remove('is-busy');
                if (box && msg) {
                    let el = box.querySelector('.js-img-msg');
                    if (!el) { el = document.createElement('div'); el.className = 'adm-small js-img-msg'; form.after(el); }
                    el.style.color = 'var(--bad, #b91c1c)';
                    el.textContent = msg;
                }
            });

            // A property's picture box shows while its visual representation is TRUE (in this
            // template's use of it, or in its dictionary definition).
            const isTrue = v => /^(true|1|yes|sim)$/i.test(String(v || '').trim());
            function syncVisual(scope) {
                const fields = scope.querySelectorAll('[data-field="visualRepresentation"]');
                if (!fields.length) return;
                const on = Array.from(fields).some(f => isTrue(f.type === 'checkbox' ? (f.checked ? 'true' : '') : f.value));
                scope.querySelectorAll('.js-vr-img').forEach(el => { el.hidden = !on; });
            }
            ['input', 'change'].forEach(ev => document.addEventListener(ev, function (e) {
                if (e.target.matches && e.target.matches('[data-field="visualRepresentation"]')) {
                    const scope = e.target.closest('.js-context');
                    scope && syncVisual(scope);
                }
            }));
        })();
    </script>
@endonce
