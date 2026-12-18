<x-app-layout>
    @php
        $isAdmin = Auth::check() && Auth::user()->isAdmin == 1;
        $images = app(\App\Services\PdtImageService::class);
        $otherVersions = $allpdts->groupBy('GUID');
    @endphp
    {{-- Plain scoped CSS (no Tailwind rebuild needed). One list: a table-like grid on wide
         screens, cards on phones. The page grows with the list (no inner scroll box). --}}
    <style>
        .pdl { --ink:#0f172a; --muted:#64748b; --line:#e2e8f0; --brand:#334155; color:var(--ink); background:#fff; }
        .pdl-page { max-width:1200px; margin:0 auto; padding:28px 20px 48px; }
        .pdl-top { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px 16px; }
        .pdl-top h1 { margin:0; font-size:clamp(22px, 5vw, 32px); line-height:1.2; font-weight:700; overflow-wrap:anywhere; }
        .pdl a.pdl-hier { display:inline-flex; align-items:center; gap:10px; padding:8px 16px 8px 8px; border-radius:12px; background:#fff; border:1px solid var(--line);
            color:#1e293b; font-size:14px; font-weight:600; text-decoration:none; box-shadow:0 1px 2px rgba(15,23,42,.05); transition:all .18s; }
        .pdl a.pdl-hier:hover { border-color:var(--brand); transform:translateY(-1px); box-shadow:0 10px 22px -12px rgba(15,23,42,.45); }
        .pdl-hier-ic { width:32px; height:32px; border-radius:9px; background:var(--brand); color:#fff; display:inline-flex; align-items:center; justify-content:center; font-size:14px; }
        .pdl a.pdl-hier:hover .pdl-hier-ic { background:#6366f1; }
        .pdl-hier small { display:block; font-size:11px; font-weight:400; color:var(--muted); line-height:1.2; }
        .pdl-admin { display:flex; flex-wrap:wrap; gap:8px; margin-top:14px; }

        .pdl-tools { display:flex; flex-wrap:wrap; gap:10px; align-items:center; margin:18px 0 6px; }
        .pdl-search { position:relative; flex:1 1 170px; min-width:0; }
        .pdl-search i { position:absolute; left:12px; top:50%; transform:translateY(-50%); color:#94a3b8; font-size:13px; }
        .pdl-search input { width:100%; padding:10px 12px 10px 34px; border:1px solid #cbd5e1; border-radius:9px; font-size:15px; }
        .pdl-search input:focus { outline:2px solid #93c5fd; border-color:#93c5fd; }
        .pdl-filter { position:relative; }
        .pdl-filter-btn { display:inline-flex; align-items:center; gap:8px; padding:10px 14px; border:1px solid #cbd5e1; border-radius:9px; background:#fff; font-size:14px; font-weight:600; color:#334155; white-space:nowrap; }
        .pdl-filter-btn .n { background:var(--brand); color:#fff; border-radius:999px; font-size:11px; padding:1px 7px; }
        .pdl-filter-menu { position:absolute; right:0; top:calc(100% + 6px); z-index:40; width:min(300px, 86vw); max-height:60vh; overflow:auto; background:#fff;
            border:1px solid var(--line); border-radius:10px; box-shadow:0 16px 36px -12px rgba(15,23,42,.3); padding:8px; }
        .pdl-filter-menu label { display:flex; align-items:center; gap:8px; padding:7px 8px; border-radius:6px; font-size:14px; cursor:pointer; }
        .pdl-filter-menu label:hover { background:#f1f5f9; }
        .pdl-filter-menu label .c { margin-left:auto; color:var(--muted); font-size:12px; }
        .pdl-filter-clear { width:100%; text-align:center; padding:7px; margin-top:4px; border-top:1px solid var(--line); color:#1d4ed8; font-size:13px; background:none; }
        .pdl-count { color:var(--muted); font-size:13px; margin:0 2px 8px; }

        .pdl-list { border:1px solid var(--line); border-radius:12px; }
        .pdl-row { display:grid; grid-template-columns:96px minmax(0, 1fr) 150px 180px 190px; gap:16px; align-items:center; padding:12px 18px; border-top:1px solid #f1f5f9; }
        .pdl-head { border-top:0; position:sticky; top:0; z-index:20; background:#f8fafc; border-radius:12px 12px 0 0; border-bottom:1px solid var(--line);
            font-size:12px; text-transform:uppercase; letter-spacing:.04em; font-weight:700; color:var(--muted); padding-top:10px; padding-bottom:10px; }
        .pdl-head + .pdl-row { border-top:0; }
        .pdl-row:not(.pdl-head):hover { background:#fafcff; }
        .pdl-img { width:80px; height:56px; display:flex; align-items:center; justify-content:center; }
        .pdl-img img { max-width:100%; max-height:100%; object-fit:contain; }
        .pdl-img .ph { width:48px; height:48px; border-radius:10px; background:#f1f5f9; color:#94a3b8; display:flex; align-items:center; justify-content:center; font-weight:700; }
        .pdl a.pdl-name { color:#1d4ed8; font-weight:600; font-size:15px; text-decoration:none; overflow-wrap:anywhere; }
        .pdl a.pdl-name:hover { text-decoration:underline; }
        .pdl-alt { color:var(--muted); font-size:12px; margin-top:2px; overflow-wrap:anywhere; }
        .pdl-ver { display:flex; align-items:center; gap:8px; font-size:13px; font-variant-numeric:tabular-nums; }
        .pdl-cat { font-size:13px; color:#334155; }
        .pdl-actions { display:flex; gap:8px; justify-content:flex-end; flex-wrap:wrap; }
        .pdl a.pdl-btn { display:inline-flex; align-items:center; justify-content:center; padding:8px 14px; border-radius:7px; font-size:12px; font-weight:700;
            letter-spacing:.06em; text-transform:uppercase; text-decoration:none; border:1px solid var(--brand); background:var(--brand); color:#fff; white-space:nowrap; }
        .pdl a.pdl-btn:hover { background:#0f172a; }
        .pdl a.pdl-btn.is-ghost { background:#fff; color:#334155; border-color:#cbd5e1; }
        .pdl a.pdl-btn.is-ghost:hover { background:#f8fafc; }
        .pdl-adm { grid-column:2 / -1; display:flex; flex-wrap:wrap; gap:4px 14px; font-size:12px; margin-top:-6px; }
        .pdl-adm a { color:#1d4ed8; text-decoration:underline; }
        .pdl-empty { padding:32px 16px; text-align:center; color:var(--muted); }

        @media (max-width: 860px) {
            .pdl-row { grid-template-columns:72px minmax(0, 1fr) auto; gap:6px 14px; }
            .pdl-head { display:none; }
            .pdl-row .pdl-img { grid-row:span 3; width:64px; height:64px; align-self:start; }
            .pdl-ver, .pdl-cat { grid-column:2 / -1; }
            .pdl-actions { grid-column:2 / -1; justify-content:flex-start; }
            .pdl-adm { grid-column:2 / -1; margin-top:0; }
        }
        @media (max-width: 480px) {
            .pdl-page { padding:18px 12px 32px; }
            .pdl-row { grid-template-columns:56px minmax(0, 1fr); padding:12px; }
            .pdl-row .pdl-img { width:52px; height:52px; }
            .pdl-actions { gap:6px; }
            .pdl-actions a.pdl-btn { flex:1 1 0; }
            .pdl a.pdl-hier { width:100%; }
        }
    </style>

    <div class="pdl" x-data="{
            search: '',
            cats: [],
            open: false,
            rows: @js($latestPDT->map(fn($p) => [
                't' => mb_strtolower(trim(($p->pdtNamePt ?? '') . ' ' . ($p->pdtNameEn ?? '') . ' ' . \App\Support\PdtCategory::display((string) $p->categoryCode))),
                'c' => (string) $p->categoryCode,
            ])->values()),
            match(t, c) {
                const q = this.search.trim().toLowerCase();
                return (!q || t.includes(q)) && (this.cats.length === 0 || this.cats.includes(c));
            },
            get shown() { return this.rows.filter(r => this.match(r.t, r.c)).length; },
        }">
        <div class="pdl-page">
            <div class="pdl-top">
                <h1>{{ Lg::t('Os Modelos de Dados dos Produtos') }}</h1>
                <a href="{{ route('pdts.hierarchy') }}" class="pdl-hier">
                    <span class="pdl-hier-ic"><i class="fas fa-sitemap"></i></span>
                    <span>{{ Lg::t('Explorar hierarquia') }}<small>{{ Lg::t('Ver os PDTs em árvore') }}</small></span>
                </a>
            </div>

            @if ($isAdmin)
                <div class="pdl-admin">
                    <a href="{{ route('admin.pdt.create') }}" class="btn btn-secondary">+ Create PDT</a>
                    <a href="{{ route('admin.previews') }}" class="btn btn-secondary">Drafts{{ $drafts->isNotEmpty() ? ' (' . $drafts->count() . ' new versions in progress)' : '' }}</a>
                    <a href="{{ route('admin') }}" class="btn btn-secondary">Admin</a>
                </div>
            @endif

            <div class="pdl-tools">
                <label class="pdl-search">
                    <i class="fas fa-search" aria-hidden="true"></i>
                    <input type="search" x-model="search" placeholder="{{ Lg::t('Pesquisar PDTs...') }}" aria-label="{{ Lg::t('Pesquisar PDTs...') }}" autocomplete="off">
                </label>
                <div class="pdl-filter" @click.outside="open = false">
                    <button type="button" class="pdl-filter-btn" @click="open = !open" :aria-expanded="open">
                        <i class="fas fa-filter" aria-hidden="true"></i> {{ Lg::t('Categorias') }}
                        <span class="n" x-show="cats.length" x-text="cats.length" style="display:none;"></span>
                    </button>
                    <div class="pdl-filter-menu" x-show="open" x-transition style="display:none;">
                        @foreach ($categories as $category)
                            <label>
                                <input type="checkbox" value="{{ $category->category }}" x-model="cats">
                                {{ $category->label }} <span class="c">{{ $category->count }}</span>
                            </label>
                        @endforeach
                        <button type="button" class="pdl-filter-clear" x-show="cats.length" @click="cats = []">{{ Lg::t('Limpar filtros') }}</button>
                    </div>
                </div>
            </div>
            <div class="pdl-count"><span x-text="shown">{{ $latestPDT->count() }}</span> / {{ $latestPDT->count() }} PDTs</div>

            <div class="pdl-list" role="table">
                <div class="pdl-row pdl-head" role="row">
                    <span role="columnheader">{{ Lg::t('Imagem') }}</span>
                    <span role="columnheader">{{ Lg::t('Nome') }}</span>
                    <span role="columnheader">{{ Lg::t('Versões') }}</span>
                    <span role="columnheader">{{ Lg::t('Categorias') }}</span>
                    <span role="columnheader"></span>
                </div>

                @foreach ($latestPDT as $i => $pdt)
                    @php
                        $name = Lg::f($pdt, 'pdtName') ?? '';
                        $alt = Lg::isEn() ? $pdt->pdtNamePt : $pdt->pdtNameEn;
                        $imageUrl = $images->url($pdt);
                        $others = $otherVersions->get($pdt->GUID, collect())->where('Id', '!=', $pdt->Id);
                    @endphp
                    <div class="pdl-row" role="row" x-show="match(rows[{{ $i }}].t, rows[{{ $i }}].c)">
                        <div class="pdl-img">
                            @if ($imageUrl)
                                <img src="{{ $imageUrl }}" alt="" loading="lazy">
                            @else
                                <span class="ph">{{ mb_strtoupper(mb_substr($name, 0, 1)) }}</span>
                            @endif
                        </div>
                        <div style="min-width:0;">
                            <a href="{{ Uri::buildLink('dt', $pdt) }}" class="pdl-name">{{ $name }}</a>
                            @if ($alt && $alt !== $name)<div class="pdl-alt">{{ $alt }}</div>@endif
                        </div>
                        <div class="pdl-ver">
                            <span>V{{ $pdt->versionNumber }}.{{ $pdt->revisionNumber }}</span>
                            <x-status-badge :status="$pdt->status" />
                            @if ($others->isNotEmpty())
                                <x-dropdown align="left" width="w-36">
                                    <x-slot name="trigger">
                                        <button type="button" class="inline-flex items-center rounded-md border border-gray-300 shadow-sm px-2 py-1 bg-white text-gray-700 hover:bg-gray-50" title="{{ Lg::t('Versões') }}">
                                            <svg class="h-4 w-4 fill-current text-gray-600" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" aria-hidden="true">
                                                <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                            </svg>
                                        </button>
                                    </x-slot>
                                    <x-slot name="content">
                                        @foreach ($others as $otherPdt)
                                            <x-dropdown-link :href="route('pdtsdownload', ['pdtID' => $otherPdt->Id])">
                                                V{{ $otherPdt->versionNumber }}.{{ $otherPdt->revisionNumber }}
                                                <x-status-badge :status="$otherPdt->status" />
                                            </x-dropdown-link>
                                        @endforeach
                                    </x-slot>
                                </x-dropdown>
                            @endif
                        </div>
                        <div class="pdl-cat" title="{{ \App\Support\PdtCategory::display($pdt->categoryCode) }}">{{ \App\Support\PdtCategory::label($pdt->categoryCode) ?? $pdt->categoryCode }}</div>
                        <div class="pdl-actions">
                            <a href="{{ route('pdtsdownload', ['pdtID' => $pdt->Id]) }}" class="pdl-btn">{{ Lg::t('Ver') }}</a>
                            <a href="{{ route('pdtssurvey', ['pdtID' => $pdt->Id]) }}" class="pdl-btn is-ghost">{{ Lg::t('Revisão') }}</a>
                        </div>
                        @if ($isAdmin)
                            <div class="pdl-adm">
                                @if ($pdt->status == 'Preview')
                                    <a href="{{ route('admin.previews.editor', ['pdt' => $pdt->Id]) }}">Edit draft</a>
                                @elseif ($drafts->has($pdt->GUID))
                                    <a href="{{ route('admin.previews.editor', ['pdt' => $drafts[$pdt->GUID]->Id]) }}">Continue new-version draft</a>
                                @else
                                    <a href="{{ route('admin.pdt.newVersion', ['pdt' => $pdt->Id]) }}">Create new version</a>
                                @endif
                                @if ($pdt->status == 'Active')
                                    <a href="{{ route('admin.pdt.activeEdit', ['pdt' => $pdt->Id]) }}">Quick fix (no new version)</a>
                                @endif
                            </div>
                        @endif
                    </div>
                @endforeach

                <div class="pdl-empty" x-show="shown === 0" style="display:none;">{{ Lg::t('Nenhum PDT corresponde à pesquisa.') }}</div>
            </div>
        </div>
    </div>
</x-app-layout>
