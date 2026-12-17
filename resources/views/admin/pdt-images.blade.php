<x-app-layout>
    @include('admin.partials._admin-styles')
    <div class="adm" style="background:#f8fafc;">
        <div class="adm-page">

            <div class="adm-head">
                <div>
                    <h1>Template images</h1>
                    <div class="adm-sub">Add, replace or remove the picture of any template, straight on this server.
                        Each picture is shared by all versions of its template.</div>
                </div>
                <div class="adm-actions">
                    <a href="{{ route('admin') }}" class="adm-btn is-ghost">Admin</a>
                </div>
            </div>

            @foreach (['success' => 'is-ok', 'error' => 'is-bad'] as $key => $cls)
                @if (session($key))
                    <div class="adm-banner {{ $cls }}">{{ session($key) }}</div>
                @endif
            @endforeach

            @php
                $withImage = $templates->filter(fn($t) => $t->image['url'])->count();
            @endphp

            <div class="adm-card">
                <div class="adm-card-h">
                    <h2>All templates</h2>
                    <span class="adm-sub">{{ $withImage }} of {{ $templates->count() }} have a picture</span>
                    <label class="adm-small" style="margin-left:auto; display:flex; gap:6px; align-items:center;">
                        <input type="checkbox" id="img-missing"> Only without a picture
                    </label>
                    <input type="search" id="img-filter" class="adm-input" style="max-width:260px;" placeholder="Filter by name…" autocomplete="off">
                </div>
                <div class="adm-scroll">
                    <table class="adm-table">
                        <thead><tr><th>Template</th><th>Picture</th></tr></thead>
                        <tbody>
                            @foreach ($templates as $t)
                                <tr id="tpl-{{ $t->Id }}" data-name="{{ mb_strtolower($t->pdtNameEn . ' ' . $t->pdtNamePt) }}" data-has="{{ $t->image['url'] ? 1 : 0 }}">
                                    <td style="width:30%;">
                                        <strong>{{ $t->pdtNameEn }}</strong>
                                        <div class="adm-muted adm-small">{{ $t->pdtNamePt }}</div>
                                        <span class="adm-pill is-{{ strtolower($t->status) }}" style="margin-top:4px;">{{ $t->status === 'Preview' ? 'Draft' : $t->status }}</span>
                                    </td>
                                    <td>@include('admin.partials._pdt-image', ['pdt' => $t, 'img' => $t->image, 'compact' => true])</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <div class="adm-empty" id="img-none" style="display:none;">No template matches.</div>
                </div>
            </div>
        </div>
    </div>
    <script>
        (function () {
            const q = document.getElementById('img-filter'), missing = document.getElementById('img-missing');
            const rows = Array.from(document.querySelectorAll('tr[data-name]'));
            function apply() {
                const term = q.value.trim().toLowerCase();
                let shown = 0;
                rows.forEach(r => {
                    const ok = (!term || r.dataset.name.includes(term)) && (!missing.checked || r.dataset.has === '0');
                    r.style.display = ok ? '' : 'none';
                    if (ok) shown++;
                });
                document.getElementById('img-none').style.display = shown ? 'none' : '';
            }
            q.addEventListener('input', apply);
            missing.addEventListener('change', apply);
        })();
    </script>
</x-app-layout>
