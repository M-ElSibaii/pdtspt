<x-app-layout>
    @include('admin.partials._admin-styles')
    <div class="adm" style="background:#f8fafc;">
        <div class="adm-page">

            <div class="adm-head">
                <div>
                    <h1>Property images</h1>
                    <div class="adm-sub">The visual representation of dictionary properties: add, replace or remove it straight on this server.
                        Listed: properties with visual representation on (in the dictionary or in a template), and any that already has a picture.
                        Each picture is shared by every version of the property and every template that uses it.</div>
                </div>
                <div class="adm-actions">
                    <a href="{{ route('admin.pdtImages') }}" class="adm-btn is-ghost">Template images</a>
                    <a href="{{ route('admin') }}" class="adm-btn is-ghost">Admin</a>
                </div>
            </div>

            @foreach (['success' => 'is-ok', 'error' => 'is-bad'] as $key => $cls)
                @if (session($key))
                    <div class="adm-banner {{ $cls }}">{{ session($key) }}</div>
                @endif
            @endforeach

            @php
                $withImage = $properties->filter(fn($p) => $p->image['url'])->count();
                $flaggedMissing = $properties->filter(fn($p) => $p->flagged && !$p->image['url'])->count();
            @endphp

            <div class="adm-card">
                <div class="adm-card-h">
                    <h2>Properties</h2>
                    <span class="adm-sub">{{ $withImage }} of {{ $properties->count() }} have a picture
                        @if ($flaggedMissing) · <b style="color:var(--warn);">{{ $flaggedMissing }} with visual representation on but no picture</b>@endif</span>
                    <label class="adm-small" style="margin-left:auto; display:flex; gap:6px; align-items:center;">
                        <input type="checkbox" id="img-missing"> Only without a picture
                    </label>
                    <input type="search" id="img-filter" class="adm-input" style="max-width:260px;" placeholder="Filter by name…" autocomplete="off">
                </div>
                <div class="adm-scroll">
                    <table class="adm-table">
                        <thead><tr><th>Property</th><th>Picture</th></tr></thead>
                        <tbody>
                            @foreach ($properties as $p)
                                <tr data-name="{{ mb_strtolower($p->nameEn . ' ' . $p->namePt . ' ' . $p->nameEnSc . ' ' . $p->namePtSc) }}" data-has="{{ $p->image['url'] ? 1 : 0 }}">
                                    <td style="width:34%;">
                                        <strong>{{ $p->nameEnSc ?: $p->nameEn }}</strong>
                                        <div class="adm-muted adm-small">{{ $p->namePtSc ?: $p->namePt }}</div>
                                        <div class="adm-small adm-mono adm-muted" style="overflow-wrap:anywhere;">{{ $p->nameEn }}</div>
                                        <div style="margin-top:4px; display:flex; flex-wrap:wrap; gap:4px;">
                                            @if ($p->flagged)<span class="adm-pill is-neutral">visual representation on</span>@endif
                                            <span class="adm-pill is-{{ strtolower($p->status) }}">{{ $p->status === 'Preview' ? 'Draft' : $p->status }}</span>
                                            <span class="adm-small adm-muted">used by {{ $p->usedBy }} template(s)</span>
                                        </div>
                                    </td>
                                    <td>@include('admin.partials._entity-image', ['kind' => 'property', 'record' => $p, 'img' => $p->image, 'compact' => true])</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <div class="adm-empty" id="img-none" @if ($properties->isNotEmpty()) style="display:none;" @endif>No property matches.</div>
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
                    const has = r.querySelector('.pdtimg-thumb img') ? '1' : '0';
                    const ok = (!term || r.dataset.name.includes(term)) && (!missing.checked || has === '0');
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
