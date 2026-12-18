<x-app-layout>
    @php
        $oldMode = old('co_mode') === 'new' && $canCreateObjectType ? 'new' : 'existing';
        $oldCo = (string) old('constructionObjectGUID', '');
        $oldCoLabel = (string) (\App\Services\ConObjs::label($oldCo) ?? '');
        $oldNewCo = (array) old('co', []);
        $oldRd = (string) ($oldNewCo['referenceDocumentGUID'] ?? '');
        $oldRdLabel = '';
        foreach (\App\Services\RefDocs::all() as $rd) {
            if ((string) $rd->GUID === $oldRd) { $oldRdLabel = $rd->label; break; }
        }
    @endphp
    <div style="background-color: white;">
        <div class="container sm:max-w-full py-9" id="create-pdt">
            <h1>Create a Product Data Template</h1>
            <p class="text-sm text-gray-600 mt-1">
                A PDT is assigned an <strong>Object Type</strong>. Object types are shared: one object
                type can be used by many PDTs (EN ISO 23387:2025). Choose an existing one, then fill
                the PDT. It is created as a <strong>Preview</strong> draft — you'll add groups &amp;
                properties next, then publish. Fields marked <span class="text-red-600">*</span> are mandatory.
            </p>

            @if (session('createErrors'))
                <div class="mt-4 p-3 rounded bg-red-100 text-red-800 text-sm">
                    <strong>Please fix:</strong>
                    <ul class="list-disc ml-5">@foreach (session('createErrors') as $e)<li>{{ $e }}</li>@endforeach</ul>
                </div>
            @endif

            <form method="POST" action="{{ route('admin.pdt.create.store') }}" id="create-form" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="co_mode" id="co_mode" value="{{ $oldMode }}">

                {{-- ---------- Step 1: parent and object type ---------- --}}
                <div class="mt-6 border rounded shadow-sm">
                    <div class="px-4 py-2 border-b bg-slate-50 font-semibold">1 · Parent and object type</div>
                    <div class="p-4">
                        <div class="mb-4">
                            <label class="block text-xs font-semibold mb-1" for="subtype_of">Subtype of <span class="font-normal text-gray-500">(optional parent template — its object type and category are prefilled)</span></label>
                            <select name="subtype_of" id="subtype_of" class="w-full border rounded p-2 text-sm">
                                <option value="" data-co="" data-co-label="" data-category="">— none —</option>
                                @foreach ($parentPdts as $p)
                                    <option value="{{ $p->GUID }}" data-co="{{ $p->constructionObjectGUID }}" data-co-label="{{ $p->objectTypeLabel }}" data-category="{{ $p->categoryCode }}" @selected(old('subtype_of') === $p->GUID)>
                                        {{ $p->pdtNamePt ?: $p->pdtNameEn }}@if($p->pdtNameEn && $p->pdtNameEn !== $p->pdtNamePt) / {{ $p->pdtNameEn }}@endif (v{{ $p->versionNumber }}.{{ $p->revisionNumber }}{{ $p->status === 'Preview' ? ', draft' : '' }}) · {{ \App\Support\PdtCategory::display($p->categoryCode) }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="js-co-existing" @if($oldMode === 'new') style="display:none;" @endif>
                            <label class="block text-xs font-semibold mb-1" for="co_search">Object type <span class="text-red-600">*</span>
                                <span class="font-normal text-gray-500">({{ count($objectTypes) }} Active — type to search by Portuguese or English name)</span></label>
                            <input type="text" id="co_search" class="w-full border rounded p-2 text-sm" list="objecttype-list"
                                   value="{{ $oldCoLabel }}" placeholder="type to search…" autocomplete="off" style="min-width:0">
                            <input type="hidden" name="constructionObjectGUID" id="co_guid" value="{{ $oldCo }}">
                            <datalist id="objecttype-list">
                                @foreach ($objectTypes as $o)
                                    <option value="{{ $o->label }}" data-guid="{{ $o->GUID }}"></option>
                                @endforeach
                            </datalist>
                            @if ($canCreateObjectType)
                                <p class="text-xs mt-2">Not in the list?
                                    <button type="button" class="underline text-blue-700" id="co-new-open">Create a new object type</button></p>
                            @endif
                        </div>

                        @if ($canCreateObjectType)
                            <div class="js-co-new border rounded p-3 bg-slate-50" @if($oldMode !== 'new') style="display:none;" @endif>
                                <div class="flex items-center justify-between mb-2">
                                    <strong class="text-sm">New object type</strong>
                                    <button type="button" class="underline text-blue-700 text-xs" id="co-new-cancel">Use an existing object type instead</button>
                                </div>
                                <p class="text-xs text-gray-500 mb-2">Create one only when no existing object type fits: other PDTs can then share it. It goes live when this PDT is published.</p>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-xs font-semibold mb-1" for="co_nameEn">Name (EN) <span class="text-red-600">*</span></label>
                                        <input type="text" id="co_nameEn" name="co[constructionObjectNameEn]" class="js-co-required w-full border rounded p-2 text-sm" value="{{ $oldNewCo['constructionObjectNameEn'] ?? '' }}">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold mb-1" for="co_namePt">Name (PT) <span class="text-red-600">*</span></label>
                                        <input type="text" id="co_namePt" name="co[constructionObjectNamePt]" class="js-co-required w-full border rounded p-2 text-sm" value="{{ $oldNewCo['constructionObjectNamePt'] ?? '' }}">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold mb-1" for="co_descEn">Description (EN)</label>
                                        <textarea id="co_descEn" name="co[descriptionEn]" rows="2" class="w-full border rounded p-2 text-sm">{{ $oldNewCo['descriptionEn'] ?? '' }}</textarea>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold mb-1" for="co_descPt">Description (PT)</label>
                                        <textarea id="co_descPt" name="co[descriptionPt]" rows="2" class="w-full border rounded p-2 text-sm">{{ $oldNewCo['descriptionPt'] ?? '' }}</textarea>
                                    </div>
                                    <div class="md:col-span-2">
                                        <label class="block text-xs font-semibold mb-1" for="co_rd_search">Reference document</label>
                                        <div class="flex items-center gap-1" style="min-width:0">
                                            <input type="text" id="co_rd_search" class="js-lookup-search w-full border rounded p-2 text-sm" list="{{ \App\Support\AttrDatalists::REFDOCS }}"
                                                   data-for="co_referenceDocumentGUID" value="{{ $oldRdLabel }}" placeholder="type to search…" autocomplete="off" style="min-width:0">
                                            <input type="hidden" id="co_referenceDocumentGUID" name="co[referenceDocumentGUID]" data-field="referenceDocumentGUID" value="{{ $oldRd }}">
                                            <button type="button" class="btn btn-secondary js-refdoc-new" title="Add a new reference document">+</button>
                                        </div>
                                        {!! \App\Support\AttrDatalists::lookup(true) !!}
                                    </div>
                                </div>
                            </div>
                        @endif
                    </div>
                </div>

                {{-- ---------- Step 2: PDT ---------- --}}
                <div class="mt-4 border rounded shadow-sm">
                    <div class="px-4 py-2 border-b bg-slate-50 font-semibold">2 · Product Data Template</div>
                    <div class="p-4 js-pdt-block">
                        @include('admin.partials._attr-fields', ['fields' => $pdtFields, 'values' => old('pdt', []), 'prefix' => 'pdt', 'idAttr' => 'pdt'])
                    </div>
                </div>

                {{-- ---------- Step 3: Picture (optional) ---------- --}}
                <div class="mt-4 border rounded shadow-sm">
                    <div class="px-4 py-2 border-b bg-slate-50 font-semibold">3 · Picture <span class="font-normal text-gray-500">(optional)</span></div>
                    <div class="p-4">
                        <div style="display:flex; flex-wrap:wrap; gap:14px; align-items:flex-start;">
                            <div id="pdt-image-preview" style="width:140px; height:110px; border:1px solid #e2e8f0; border-radius:8px; display:flex; align-items:center; justify-content:center; overflow:hidden; background:#fff; color:#94a3b8; font-size:12px;">No image</div>
                            <div style="flex:1; min-width:220px;">
                                <input type="file" name="image" id="pdt-image" accept="image/png,image/jpeg,image/gif,image/webp" class="text-sm" style="max-width:100%;">
                                <p class="text-xs text-gray-500 mt-2">Shown in the PDT list and the hierarchy explorer. PNG, JPG, GIF or WebP, up to 8 MB; large pictures are scaled down to 1600&nbsp;px.
                                    You can add or change it later in the draft editor or on Admin → Template images.</p>
                                @error('image')<p class="text-sm text-red-700 mt-1">{{ $message }}</p>@enderror
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mt-4 flex items-center gap-3">
                    <button type="submit" class="btn btn-secondary" id="create-submit">Create draft &amp; continue</button>
                    <a href="{{ route('admin.previews') }}" class="btn btn-secondary">Cancel</a>
                    <span id="create-msg" class="text-sm text-red-700"></span>
                </div>
            </form>
        </div>
    </div>

    <script>
        (function () {
            const root = document.getElementById('create-pdt');
            const mode = document.getElementById('co_mode');
            const existing = root.querySelector('.js-co-existing');
            const isNew = root.querySelector('.js-co-new');
            const coSearch = document.getElementById('co_search');
            const coGuid = document.getElementById('co_guid');
            const coList = document.getElementById('objecttype-list');

            function setDisabled(scope, disabled) {
                if (scope) scope.querySelectorAll('input,select,textarea').forEach(el => { el.disabled = disabled; });
            }
            function setMode(m) {
                mode.value = m;
                existing.style.display = m === 'existing' ? '' : 'none';
                if (isNew) isNew.style.display = m === 'new' ? '' : 'none';
                // Disabled inputs don't submit.
                setDisabled(existing, m !== 'existing');
                setDisabled(isNew, m !== 'new');
            }
            document.getElementById('co-new-open')?.addEventListener('click', () => setMode('new'));
            document.getElementById('co-new-cancel')?.addEventListener('click', () => setMode('existing'));
            setMode(mode.value);

            // Searchable object type: the typed/chosen label maps back to its GUID.
            function syncObjectType() {
                const v = coSearch.value.trim();
                const opt = [...coList.options].find(o => o.value === v);
                coGuid.value = opt ? opt.dataset.guid : (v === '' ? '' : coGuid.value);
            }
            coSearch.addEventListener('input', syncObjectType);
            coSearch.addEventListener('change', syncObjectType);

            // Choosing a parent prefills its object type and category. A value the user has
            // picked explicitly is kept.
            const catSel = document.getElementById('pdt_categoryCode');
            let coTouched = !!coGuid.value, catTouched = false;
            coSearch.addEventListener('input', () => { coTouched = true; });
            catSel?.addEventListener('change', () => { catTouched = true; });
            document.getElementById('subtype_of').addEventListener('change', function () {
                const o = this.selectedOptions[0];
                if (!o) return;
                if (o.dataset.co && (!coTouched || !coGuid.value) && mode.value === 'existing') {
                    coGuid.value = o.dataset.co;
                    coSearch.value = o.dataset.coLabel || o.dataset.co;
                }
                const code = o.dataset.category || '';
                if (catSel && code && (!catTouched || catSel.value === '00') && [...catSel.options].some(x => x.value === code)) {
                    catSel.value = code;
                }
            });

            // Preview the chosen picture before it is uploaded.
            document.getElementById('pdt-image').addEventListener('change', function () {
                const box = document.getElementById('pdt-image-preview');
                const f = this.files && this.files[0];
                box.textContent = '';
                if (!f) { box.textContent = 'No image'; return; }
                const img = document.createElement('img');
                img.style.cssText = 'max-width:100%; max-height:110px; object-fit:contain;';
                img.alt = '';
                img.src = URL.createObjectURL(f);
                box.appendChild(img);
            });

            // Inline mandatory blocking.
            document.getElementById('create-form').addEventListener('submit', function (e) {
                const msg = document.getElementById('create-msg');
                const missing = [];
                root.querySelectorAll('.js-mandatory, .js-co-required').forEach(el => {
                    if (!el.disabled && el.offsetParent !== null && (el.value || '').trim() === '') {
                        const label = el.closest('div')?.querySelector('label')?.textContent.trim() || el.name;
                        missing.push(label.replace(/\s*\*.*/, ''));
                    }
                });
                if (mode.value === 'existing') {
                    syncObjectType();
                    if (!coGuid.value) missing.push('Object type (choose one from the list)');
                }
                if (missing.length) {
                    e.preventDefault();
                    msg.textContent = 'Missing mandatory: ' + [...new Set(missing)].join(', ');
                    root.querySelectorAll('details').forEach(d => {
                        if (d.querySelector('.js-mandatory')) d.open = true;
                    });
                }
            });
        })();
    </script>

    @include('admin.partials._refdoc-modal')
</x-app-layout>
