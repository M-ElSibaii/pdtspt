<x-app-layout>
    {{--
        PDT hierarchy explorer. Self-contained on purpose: the site's Tailwind CSS is
        pre-built, so every class used here is defined in the <style> block below (prefix
        hx-) and the tree layout, pan/zoom and minimap are plain JS — no new dependency.
    --}}
    <style>
        .hx-page { background: #f8fafc; padding: 22px 0 28px; }
        .hx-wrap { max-width: 1600px; margin: 0 auto; padding: 0 24px; }
        .hx-head { display: flex; align-items: flex-end; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin-bottom: 14px; }
        .hx-page .hx-back { display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600; color: #64748b; text-decoration: none; margin-bottom: 6px; }
        .hx-page .hx-back:hover { color: #0f172a; text-decoration: none; }
        .hx-title { display: flex; align-items: center; gap: 12px; font-size: 26px; line-height: 1.2; font-weight: 700; color: #0f172a; margin: 0; }
        .hx-title-icon { width: 40px; height: 40px; border-radius: 12px; background: #334155; color: #fff; display: inline-flex; align-items: center; justify-content: center; font-size: 17px; box-shadow: 0 6px 16px -6px rgba(51,65,85,.6); }
        .hx-sub { margin: 6px 0 0; color: #64748b; font-size: 14px; }
        .hx-stats { display: flex; gap: 10px; }
        .hx-stat { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 8px 14px; min-width: 92px; }
        .hx-stat b { display: block; font-size: 20px; color: #0f172a; line-height: 1.1; }
        .hx-stat span { font-size: 11px; text-transform: uppercase; letter-spacing: .06em; color: #94a3b8; font-weight: 600; }

        /* ---------------------------------------------------------------- canvas */
        .hx-explorer { position: relative; height: calc(100vh - 210px); min-height: 560px; border: 1px solid #e2e8f0; border-radius: 18px; overflow: hidden; background: #fff; box-shadow: 0 1px 2px rgba(15,23,42,.04), 0 12px 32px -18px rgba(15,23,42,.18); font-family: 'Open Sans', sans-serif; }
        .hx-explorer:fullscreen { height: 100vh; border-radius: 0; border: 0; }
        .hx-viewport { position: absolute; inset: 0; overflow: hidden; cursor: grab; outline: none; touch-action: none; user-select: none;
            background-color: #fbfcfe; background-image: radial-gradient(#d8dee8 1.1px, transparent 1.1px); }
        .hx-viewport.hx-panning { cursor: grabbing; }
        .hx-world { position: absolute; left: 0; top: 0; transform-origin: 0 0; will-change: transform; }
        .hx-edges { position: absolute; left: 0; top: 0; width: 1px; height: 1px; overflow: visible; pointer-events: none; }
        .hx-edge { fill: none; stroke: #cbd5e1; stroke-width: 1.6; transition: stroke .2s, stroke-width .2s, opacity .2s; }
        .hx-edge.hx-active { stroke: #6366f1; stroke-width: 2.6; }
        .hx-edge.hx-dim { opacity: .25; }

        /* ---------------------------------------------------------------- nodes */
        .hx-node { position: absolute; left: 0; top: 0; width: 264px; height: 68px; display: flex; align-items: center; gap: 10px; padding: 8px 12px 8px 8px;
            background: #fff; border: 1px solid #e2e8f0; border-left: 4px solid var(--c, #94a3b8); border-radius: 14px; cursor: pointer;
            box-shadow: 0 1px 2px rgba(15,23,42,.06), 0 4px 12px -6px rgba(15,23,42,.12); transition: box-shadow .18s, border-color .18s, background .18s, filter .2s; }
        .hx-node:hover { box-shadow: 0 2px 4px rgba(15,23,42,.08), 0 14px 28px -12px rgba(15,23,42,.28); border-color: #cbd5e1; border-left-color: var(--c); }
        .hx-node.hx-selected { border-color: #6366f1; border-left-color: var(--c); box-shadow: 0 0 0 3px rgba(99,102,241,.25), 0 14px 28px -12px rgba(99,102,241,.45); }
        .hx-node.hx-onpath:not(.hx-selected) { border-color: #a5b4fc; border-left-color: var(--c); }
        .hx-node.hx-dim { filter: grayscale(.9) opacity(.35); }
        .hx-node.hx-match:not(.hx-dim) { box-shadow: 0 0 0 3px rgba(250,204,21,.55), 0 4px 12px -6px rgba(15,23,42,.12); }
        .hx-thumb { flex: none; width: 48px; height: 48px; border-radius: 10px; background: var(--cs, #f1f5f9); color: var(--c, #475569); display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 15px; overflow: hidden; }
        .hx-thumb img { width: 100%; height: 100%; object-fit: contain; background: #fff; padding: 3px; display: block; pointer-events: none; }
        .hx-body { min-width: 0; flex: 1; }
        .hx-name { font-size: 13px; font-weight: 600; color: #0f172a; line-height: 1.25; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; word-break: break-word; }
        .hx-meta { display: flex; align-items: center; gap: 6px; margin-top: 4px; font-size: 11px; color: #64748b; white-space: nowrap; overflow: hidden; }
        .hx-ver { font-weight: 700; color: #334155; background: #f1f5f9; border-radius: 6px; padding: 0 5px; }
        .hx-dot { width: 7px; height: 7px; border-radius: 50%; flex: none; }
        .hx-s-Active { background: #10b981; } .hx-s-InActive { background: #ef4444; } .hx-s-Preview { background: #f59e0b; }
        .hx-cat { overflow: hidden; text-overflow: ellipsis; }
        .hx-root { background: #1e293b; border-color: #1e293b; border-left-color: #6366f1; }
        .hx-root:hover { border-color: #0f172a; border-left-color: #6366f1; }
        .hx-root .hx-name { color: #fff; font-size: 14px; }
        .hx-root .hx-meta { color: #cbd5e1; } .hx-root .hx-ver { background: #334155; color: #e2e8f0; }
        .hx-root .hx-thumb { background: #334155; color: #c7d2fe; }

        .hx-group { width: 240px; height: 46px; border-radius: 23px; padding: 0 14px 0 6px; border: 1px dashed #cbd5e1; border-left: 1px dashed #cbd5e1; background: var(--cs); box-shadow: none; gap: 8px; }
        .hx-group:hover { border-color: var(--c); border-left-color: var(--c); box-shadow: 0 8px 20px -12px rgba(15,23,42,.3); }
        .hx-group.hx-selected { border-style: solid; border-color: #6366f1; border-left-color: #6366f1; }
        .hx-gicon { width: 34px; height: 34px; border-radius: 50%; background: var(--c); color: #fff; display: flex; align-items: center; justify-content: center; font-size: 13px; flex: none; }
        .hx-gname { flex: 1; min-width: 0; font-size: 13px; font-weight: 700; color: #1e293b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

        .hx-toggle { position: absolute; width: 26px; height: 26px; border-radius: 13px; min-width: 26px; padding: 0 6px; border: 1px solid #cbd5e1; background: #fff; color: #334155;
            font-size: 11px; font-weight: 700; display: flex; align-items: center; justify-content: center; cursor: pointer; z-index: 2; box-shadow: 0 2px 6px -2px rgba(15,23,42,.25); transition: background .15s, color .15s, transform .15s; }
        .hx-toggle:hover { background: #334155; color: #fff; border-color: #334155; transform: scale(1.08); }
        .hx-toggle.hx-closed { background: #334155; color: #fff; border-color: #334155; width: auto; }
        .hx-h .hx-toggle { right: -14px; top: 50%; margin-top: -13px; }
        .hx-v .hx-toggle { bottom: -14px; left: 50%; transform: translateX(-50%); }
        .hx-v .hx-toggle:hover { transform: translateX(-50%) scale(1.08); }
        .hx-hits { position: absolute; top: -9px; right: 14px; background: #facc15; color: #422006; font-size: 10px; font-weight: 700; border-radius: 9px; padding: 1px 7px; box-shadow: 0 2px 6px -2px rgba(0,0,0,.3); }

        /* Far zoom: drop the small print so the names stay legible as shapes. */
        .hx-lod .hx-meta, .hx-lod .hx-toggle { visibility: hidden; }
        .hx-lod .hx-name { font-size: 16px; -webkit-line-clamp: 2; }
        /* Overview zoom: each node becomes a block of its category colour. */
        .hx-lod2 .hx-node > * { visibility: hidden; }
        .hx-lod2 .hx-node { background: var(--c); border-color: var(--c); box-shadow: none; }
        .hx-lod2 .hx-root { background: #1e293b; border-color: #1e293b; }
        .hx-lod2 .hx-node.hx-selected { background: #6366f1; border-color: #6366f1; }
        .hx-lod2 .hx-node.hx-match:not(.hx-dim) { background: #facc15; border-color: #eab308; }
        .hx-lod2 .hx-edge { stroke-width: 4; }

        /* ---------------------------------------------------------------- floating chrome */
        .hx-float { position: absolute; z-index: 5; background: rgba(255,255,255,.92); backdrop-filter: blur(10px); -webkit-backdrop-filter: blur(10px); border: 1px solid #e2e8f0; border-radius: 14px; box-shadow: 0 10px 30px -14px rgba(15,23,42,.3); }
        .hx-toolbar { top: 14px; left: 14px; right: 14px; display: flex; align-items: center; gap: 8px; padding: 8px; flex-wrap: wrap; pointer-events: none; background: transparent; border: 0; box-shadow: none; backdrop-filter: none; -webkit-backdrop-filter: none; }
        .hx-toolbar > * { pointer-events: auto; }
        .hx-search { position: relative; z-index: 2; width: 340px; max-width: 100%; }
        .hx-search input { width: 100%; height: 42px; border: 1px solid #e2e8f0; border-radius: 12px; padding: 0 64px 0 40px; font-size: 14px; color: #0f172a; background: rgba(255,255,255,.95); box-shadow: 0 10px 30px -14px rgba(15,23,42,.3); outline: none; transition: border-color .15s, box-shadow .15s; }
        .hx-search input:focus { border-color: #6366f1; box-shadow: 0 0 0 3px rgba(99,102,241,.18); }
        .hx-search .fa-search { position: absolute; left: 14px; top: 14px; color: #94a3b8; font-size: 14px; }
        .hx-kbd { position: absolute; right: 10px; top: 11px; font-size: 11px; color: #94a3b8; border: 1px solid #e2e8f0; border-radius: 6px; padding: 1px 6px; background: #fff; }
        .hx-clear { position: absolute; right: 8px; top: 8px; width: 26px; height: 26px; border: 0; border-radius: 8px; background: #f1f5f9; color: #64748b; cursor: pointer; display: none; }
        .hx-results { position: absolute; top: 48px; left: 0; right: 0; max-height: 360px; overflow-y: auto; padding: 6px; display: none; }
        .hx-results.hx-open { display: block; }
        .hx-res { display: flex; align-items: center; gap: 10px; padding: 8px 10px; border-radius: 10px; cursor: pointer; }
        .hx-res:hover, .hx-res.hx-kb { background: #eef2ff; }
        .hx-res .hx-dot { margin-left: auto; }
        .hx-res-name { font-size: 13px; font-weight: 600; color: #0f172a; }
        .hx-res-sub { font-size: 11px; color: #64748b; }
        .hx-res mark { background: #fef08a; color: inherit; padding: 0; border-radius: 2px; }
        .hx-empty { padding: 14px; text-align: center; color: #94a3b8; font-size: 13px; }
        .hx-seg { position: relative; display: inline-flex; padding: 4px; gap: 2px; height: 42px; align-items: center; }
        .hx-btn { height: 32px; border: 0; background: transparent; color: #475569; border-radius: 9px; padding: 0 11px; font-size: 13px; font-weight: 600; display: inline-flex; align-items: center; gap: 7px; cursor: pointer; white-space: nowrap; transition: background .15s, color .15s; }
        .hx-btn:hover { background: #f1f5f9; color: #0f172a; }
        .hx-btn.hx-on { background: #334155; color: #fff; }
        .hx-btn:focus-visible, .hx-toggle:focus-visible { outline: 2px solid #6366f1; outline-offset: 2px; }
        .hx-sep { width: 1px; height: 20px; background: #e2e8f0; margin: 0 2px; }
        .hx-zoom { right: 14px; bottom: 14px; display: flex; flex-direction: column; align-items: center; padding: 4px; gap: 2px; }
        .hx-zoom .hx-btn { width: 36px; height: 36px; padding: 0; justify-content: center; }
        .hx-zpct { font-size: 11px; font-weight: 700; color: #64748b; padding: 2px 0; width: 44px; text-align: center; cursor: pointer; border-radius: 6px; }
        .hx-zpct:hover { background: #f1f5f9; }
        .hx-mini { left: 14px; bottom: 14px; padding: 6px; }
        .hx-mini canvas { display: block; width: 200px; height: 128px; cursor: crosshair; border-radius: 9px; }
        .hx-legend { left: 236px; bottom: 14px; display: flex; align-items: center; gap: 4px; padding: 5px; }
        .hx-chip { display: inline-flex; align-items: center; gap: 6px; height: 28px; padding: 0 10px; border-radius: 8px; border: 0; background: transparent; font-size: 12px; font-weight: 600; color: #334155; cursor: pointer; }
        .hx-chip:hover { background: #f1f5f9; }
        .hx-chip.hx-off { color: #cbd5e1; text-decoration: line-through; }
        .hx-chip.hx-off .hx-dot { background: #e2e8f0; }
        .hx-hint { left: 50%; bottom: 18px; transform: translateX(-50%); padding: 8px 14px; font-size: 12px; color: #475569; border-radius: 20px; transition: opacity .6s; white-space: nowrap; pointer-events: none; }

        /* ---------------------------------------------------------------- details panel */
        .hx-panel { position: absolute; z-index: 6; top: 14px; right: 14px; bottom: 14px; width: 370px; max-width: calc(100% - 28px); background: #fff; border: 1px solid #e2e8f0; border-radius: 18px;
            box-shadow: 0 24px 60px -24px rgba(15,23,42,.45); display: flex; flex-direction: column; transform: translateX(calc(100% + 30px)); transition: transform .32s cubic-bezier(.2,.8,.2,1); overflow: hidden; }
        .hx-panel.hx-open { transform: none; }
        .hx-explorer.hx-panel-on .hx-zoom { right: 398px; }
        .hx-zoom { transition: right .32s cubic-bezier(.2,.8,.2,1); }
        .hx-panel-hero { position: relative; padding: 18px 18px 16px; background: linear-gradient(135deg, var(--cs, #f1f5f9), #fff 75%); border-bottom: 1px solid #f1f5f9; }
        .hx-panel-close { position: absolute; top: 12px; right: 12px; width: 32px; height: 32px; border-radius: 10px; border: 0; background: rgba(255,255,255,.8); color: #64748b; cursor: pointer; }
        .hx-panel-close:hover { background: #f1f5f9; color: #0f172a; }
        .hx-panel-img { width: 84px; height: 84px; border-radius: 16px; background: #fff; border: 1px solid #e2e8f0; display: flex; align-items: center; justify-content: center; overflow: hidden; color: var(--c); font-size: 26px; font-weight: 700; margin-bottom: 12px; }
        .hx-panel-img img { width: 100%; height: 100%; object-fit: contain; padding: 6px; display: block; }
        .hx-panel-name { font-size: 19px; font-weight: 700; color: #0f172a; line-height: 1.25; padding-right: 30px; margin: 0; }
        .hx-panel-alt { font-size: 13px; color: #64748b; margin-top: 3px; }
        .hx-pills { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 12px; }
        .hx-pill { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 600; padding: 3px 10px; border-radius: 20px; background: #f1f5f9; color: #334155; }
        .hx-pill-cat { background: var(--cs); color: var(--c); }
        .hx-actions { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 8px; padding: 14px 18px; border-bottom: 1px solid #f1f5f9; }
        .hx-page .hx-act { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 5px; padding: 10px 4px; border-radius: 12px; border: 1px solid #e2e8f0; background: #fff; color: #334155; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; text-decoration: none; transition: all .15s; }
        .hx-page .hx-act i { font-size: 15px; }
        .hx-page .hx-act:hover { border-color: #334155; color: #0f172a; text-decoration: none; transform: translateY(-1px); box-shadow: 0 8px 18px -10px rgba(15,23,42,.35); }
        .hx-page .hx-act-primary { background: #334155; border-color: #334155; color: #fff; }
        .hx-page .hx-act-primary:hover { background: #0f172a; color: #fff; }
        .hx-panel-body { flex: 1; overflow-y: auto; padding: 4px 18px 18px; }
        .hx-sec { margin-top: 16px; }
        .hx-sec h4 { font-size: 11px; text-transform: uppercase; letter-spacing: .08em; color: #94a3b8; font-weight: 700; margin: 0 0 8px; display: flex; align-items: center; justify-content: space-between; }
        .hx-desc { font-size: 13px; color: #334155; line-height: 1.55; white-space: pre-line; margin: 0; }
        .hx-crumbs { display: flex; flex-wrap: wrap; align-items: center; gap: 4px; font-size: 12px; }
        .hx-crumbs i { color: #cbd5e1; font-size: 9px; }
        .hx-link { border: 0; background: #f8fafc; border: 1px solid #eef2f7; color: #334155; border-radius: 8px; padding: 4px 9px; font-size: 12px; font-weight: 600; cursor: pointer; text-align: left; }
        .hx-link:hover { background: #eef2ff; border-color: #c7d2fe; color: #3730a3; }
        .hx-list { display: flex; flex-direction: column; gap: 4px; }
        .hx-page .hx-li { display: flex; align-items: center; gap: 10px; padding: 7px 9px; border-radius: 10px; border: 1px solid transparent; cursor: pointer; background: none; width: 100%; text-align: left; color: #0f172a; font-size: 13px; text-decoration: none; }
        .hx-page .hx-li:hover { background: #f8fafc; border-color: #e2e8f0; text-decoration: none; color: #0f172a; }
        .hx-li-mini { width: 28px; height: 28px; border-radius: 7px; background: var(--cs); color: var(--c); display: flex; align-items: center; justify-content: center; font-size: 11px; font-weight: 700; flex: none; overflow: hidden; }
        .hx-li-mini img { width: 100%; height: 100%; object-fit: contain; background: #fff; display: block; }
        .hx-li-name { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-weight: 600; }
        .hx-page .hx-li small { color: #94a3b8; font-size: 11px; font-weight: 600; }
        .hx-page .hx-admin a { display: block; font-size: 13px; color: #4338ca; padding: 4px 0; text-decoration: underline; }

        @media (max-width: 767px) {
            .hx-legend, .hx-hint, .hx-mini { display: none; }
            .hx-search { width: 100%; }
            .hx-explorer { height: calc(100vh - 170px); }
            .hx-stats { display: none; }
        }
    </style>

    <div class="hx-page">
        <div class="hx-wrap">
            <div class="hx-head">
                <div>
                    <a href="{{ route('dashboard') }}" class="hx-back"><i class="fas fa-arrow-left"></i> {{ Lg::t('Voltar à lista') }}</a>
                    <h1 class="hx-title"><span class="hx-title-icon"><i class="fas fa-sitemap"></i></span>{{ Lg::t('Explorador de hierarquia') }}</h1>
                    <p class="hx-sub">{{ Lg::t('Veja como os modelos de dados se relacionam: cada ramo liga um modelo aos seus subtipos.') }}</p>
                </div>
                <div class="hx-stats">
                    <div class="hx-stat"><b id="hxStatCount">{{ count($nodes) }}</b><span>{{ Lg::t('modelos') }}</span></div>
                    <div class="hx-stat"><b id="hxStatLevels">–</b><span>{{ Lg::t('níveis') }}</span></div>
                    <div class="hx-stat"><b id="hxStatCats">–</b><span>{{ Lg::t('Categorias') }}</span></div>
                </div>
            </div>

            <div class="hx-explorer" id="hx">
                <div class="hx-viewport hx-h" id="hxViewport" tabindex="0" aria-label="{{ Lg::t('Explorador de hierarquia') }}">
                    <div class="hx-world" id="hxWorld">
                        <svg class="hx-edges" id="hxEdges" xmlns="http://www.w3.org/2000/svg"></svg>
                        <div id="hxNodes"></div>
                    </div>
                </div>

                <div class="hx-float hx-toolbar">
                    <div class="hx-search">
                        <i class="fas fa-search"></i>
                        <input id="hxSearch" type="text" autocomplete="off" spellcheck="false" placeholder="{{ Lg::t('Pesquisar PDTs...') }}" aria-label="{{ Lg::t('Pesquisar PDTs...') }}">
                        <span class="hx-kbd" id="hxKbd">/</span>
                        <button class="hx-clear" id="hxClear" type="button" title="{{ Lg::t('Fechar') }}"><i class="fas fa-times"></i></button>
                        <div class="hx-float hx-results" id="hxResults"></div>
                    </div>
                    <div class="hx-float hx-seg">
                        <button class="hx-btn" id="hxGroup" type="button" title="{{ Lg::t('Agrupar por categoria') }}"><i class="fas fa-layer-group"></i><span>{{ Lg::t('Agrupar por categoria') }}</span></button>
                        <span class="hx-sep"></span>
                        <button class="hx-btn" id="hxOrientH" type="button" title="{{ Lg::t('Horizontal') }}" aria-label="{{ Lg::t('Horizontal') }}"><i class="fas fa-sitemap" style="transform: rotate(-90deg)"></i></button>
                        <button class="hx-btn" id="hxOrientV" type="button" title="{{ Lg::t('Vertical') }}" aria-label="{{ Lg::t('Vertical') }}"><i class="fas fa-sitemap"></i></button>
                        <span class="hx-sep"></span>
                        <button class="hx-btn" id="hxExpand" type="button" title="{{ Lg::t('Expandir tudo') }}"><i class="fas fa-expand-alt"></i><span>{{ Lg::t('Expandir tudo') }}</span></button>
                        <button class="hx-btn" id="hxCollapse" type="button" title="{{ Lg::t('Recolher tudo') }}"><i class="fas fa-compress-alt"></i><span>{{ Lg::t('Recolher tudo') }}</span></button>
                    </div>
                </div>

                <div class="hx-float hx-zoom">
                    <button class="hx-btn" id="hxZoomIn" type="button" title="{{ Lg::t('Aproximar') }} (+)" aria-label="{{ Lg::t('Aproximar') }}"><i class="fas fa-plus"></i></button>
                    <div class="hx-zpct" id="hxZoomPct" title="100%">100%</div>
                    <button class="hx-btn" id="hxZoomOut" type="button" title="{{ Lg::t('Afastar') }} (−)" aria-label="{{ Lg::t('Afastar') }}"><i class="fas fa-minus"></i></button>
                    <button class="hx-btn" id="hxFit" type="button" title="{{ Lg::t('Ajustar ao ecrã') }} (0)" aria-label="{{ Lg::t('Ajustar ao ecrã') }}"><i class="fas fa-compress-arrows-alt"></i></button>
                    <button class="hx-btn" id="hxFull" type="button" title="Fullscreen (F)" aria-label="Fullscreen"><i class="fas fa-expand"></i></button>
                </div>

                <div class="hx-float hx-mini"><canvas id="hxMini" width="200" height="128"></canvas></div>

                <div class="hx-float hx-legend" id="hxLegend">
                    <button class="hx-chip" data-status="Active" type="button"><span class="hx-dot hx-s-Active"></span>{{ Lg::t('Ativa') }}</button>
                    <button class="hx-chip" data-status="InActive" type="button"><span class="hx-dot hx-s-InActive"></span>{{ Lg::t('Inativa') }}</button>
                    <button class="hx-chip" data-status="Preview" type="button"><span class="hx-dot hx-s-Preview"></span>{{ Lg::t('Preview') }}</button>
                </div>

                <div class="hx-float hx-hint" id="hxHint">{{ Lg::t('Arraste para mover · roda do rato para zoom · clique num modelo para detalhes') }}</div>

                <aside class="hx-panel" id="hxPanel" aria-live="polite"></aside>
            </div>
        </div>
    </div>

    @php
        $i18n = [
            'view' => Lg::t('Ver'),
            'review' => Lg::t('Revisão'),
            'metadata' => Lg::t('Metadados'),
            'subtypeOf' => Lg::t('Subtipo de'),
            'subtypes' => Lg::t('Subtipos'),
            'hasParts' => Lg::t('Tem partes'),
            'otherVersions' => Lg::t('Outras versões'),
            'path' => Lg::t('Caminho'),
            'center' => Lg::t('Centrar'),
            'close' => Lg::t('Fechar'),
            'noResults' => Lg::t('Sem resultados'),
            'templates' => Lg::t('modelos'),
            'description' => Lg::t('Descrição'),
            'status' => ['Active' => Lg::t('Ativa'), 'InActive' => Lg::t('Inativa'), 'Preview' => Lg::t('Preview')],
        ];
    @endphp
    <script>
    (function () {
        'use strict';

        const RAW = @json($nodes);
        const T = @json($i18n);

        // ------------------------------------------------------------------ geometry
        const NODE = { w: 264, h: 68 }, GROUP = { w: 240, h: 46 };
        const H = { level: 360, nodeSlot: 82, groupSlot: 60, block: 26 };   // horizontal
        const V = { level: 150, nodeSlot: 284, groupSlot: 260, block: 30 }; // vertical
        const MIN_K = 0.08, MAX_K = 2.5, TWEEN_MS = 380;
        const GROUP_MIN_CHILDREN = 6;

        // ------------------------------------------------------------------ data
        const byGuid = new Map(RAW.map(n => [n.guid, n]));
        const kidsOf = new Map();
        const roots = [];
        const collator = new Intl.Collator(document.documentElement.lang || 'pt', { sensitivity: 'base', numeric: true });
        RAW.forEach(n => {
            if (n.parent && byGuid.has(n.parent)) {
                if (!kidsOf.has(n.parent)) kidsOf.set(n.parent, []);
                kidsOf.get(n.parent).push(n);
            } else roots.push(n);
        });
        const byName = (a, b) => collator.compare(a.name, b.name);
        kidsOf.forEach(list => list.sort(byName));
        // Templates with subtypes first, then alphabetical: the trunk reads before the leaves.
        roots.sort((a, b) => (kidsOf.has(b.guid) - kidsOf.has(a.guid)) || byName(a, b));

        const cats = [...new Set(RAW.map(n => n.category))].sort((a, b) => collator.compare(a, b));
        const catColor = new Map(cats.map((c, i) => {
            const h = Math.round((i * 137.508 + 225) % 360);
            return [c, { c: `hsl(${h} 62% 46%)`, cs: `hsl(${h} 75% 96%)` }];
        }));
        const colorOf = cat => catColor.get(cat) || { c: '#64748b', cs: '#f1f5f9' };
        const catLabel = new Map(RAW.map(n => [n.category, n.categoryLabel]));

        const fold = s => (s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
        RAW.forEach(n => { n._hay = fold([n.name, n.altName, n.categoryLabel, n.version].join(' ')); });

        const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const initials = name => (name || '?').split(/[\s\-–/]+/).filter(Boolean).slice(0, 2).map(w => w[0]).join('').toUpperCase();

        // ------------------------------------------------------------------ state
        const store = (() => { try { return JSON.parse(localStorage.getItem('hx.prefs') || '{}'); } catch (e) { return {}; } })();
        const S = {
            group: store.group !== false,
            orient: store.orient === 'v' ? 'v' : 'h',
            collapsed: new Set(),
            selected: null,
            hover: null,
            query: '',
            statusOff: new Set(),
            cam: { x: 0, y: 0, k: 1 },
            view: new Map(),      // id -> view node (current tree)
            target: new Map(),    // id -> {x,y} after layout
            pos: new Map(),       // id -> {x,y,o} as drawn
            els: new Map(),       // id -> {el, edge, v}
            leaving: [],
        };
        const savePrefs = () => { try { localStorage.setItem('hx.prefs', JSON.stringify({ group: S.group, orient: S.orient })); } catch (e) {} };

        const $ = id => document.getElementById(id);
        const vp = $('hxViewport'), world = $('hxWorld'), edgesSvg = $('hxEdges'), nodesLayer = $('hxNodes');
        const panel = $('hxPanel'), searchInput = $('hxSearch'), results = $('hxResults');

        // ------------------------------------------------------------------ view tree
        // Real templates plus, when grouping, one virtual node per category under any
        // template whose subtypes are many and span several categories.
        function buildView() {
            const view = new Map();
            const root = { id: '__root', kind: 'root', children: [], parent: null, depth: -1 };
            view.set(root.id, root);
            const make = (n, parent) => {
                const v = { id: n.guid, kind: 'pdt', n, parent, children: [], depth: parent.depth + 1 };
                view.set(v.id, v);
                parent.children.push(v);
                const kids = kidsOf.get(n.guid) || [];
                const kidCats = new Set(kids.map(k => k.category));
                if (S.group && kids.length >= GROUP_MIN_CHILDREN && kidCats.size > 1) {
                    [...kidCats].sort((a, b) => collator.compare(catLabel.get(a), catLabel.get(b))).forEach(cat => {
                        const g = { id: 'g:' + n.guid + ':' + cat, kind: 'group', cat, label: catLabel.get(cat), parent: v, children: [], depth: v.depth + 1 };
                        view.set(g.id, g);
                        v.children.push(g);
                        kids.filter(k => k.category === cat).forEach(k => make(k, g));
                    });
                } else kids.forEach(k => make(k, v));
                return v;
            };
            roots.forEach(r => make(r, root));
            const count = v => (v.total = v.children.reduce((s, c) => s + (c.kind === 'pdt' ? 1 : 0) + count(c), 0));
            count(root);
            return view;
        }

        const isOpen = v => v.kind === 'root' || !S.collapsed.has(v.id);
        const sizeOf = v => v.kind === 'group' ? GROUP : NODE;

        function layout() {
            const G = S.orient === 'h' ? H : V;
            const out = new Map();
            let cursor = 0, lastParent = null;
            const rec = v => {
                const kids = isOpen(v) ? v.children : [];
                let c;
                if (!kids.length) {
                    if (lastParent && lastParent !== v.parent) cursor += G.block;
                    const s = v.kind === 'group' ? G.groupSlot : G.nodeSlot;
                    c = cursor + s / 2; cursor += s; lastParent = v.parent;
                } else {
                    const cs = kids.map(rec);
                    c = (cs[0] + cs[cs.length - 1]) / 2;
                }
                if (v.kind !== 'root') {
                    const d = v.depth * G.level;
                    out.set(v.id, S.orient === 'h' ? { x: d, y: c } : { x: c, y: d });
                }
                return c;
            };
            rec(S.view.get('__root'));
            return out;
        }

        // ------------------------------------------------------------------ DOM
        function nodeHtml(v) {
            if (v.kind === 'group') {
                return `<span class="hx-gicon"><i class="fas fa-layer-group"></i></span><span class="hx-gname">${esc(v.label)}</span>`
                     + `<button class="hx-toggle" type="button" tabindex="-1"></button>`;
            }
            const n = v.n;
            const thumb = n.image ? `<img src="${esc(n.image)}" alt="" loading="lazy">` : esc(initials(n.name));
            return `<div class="hx-thumb">${thumb}</div>`
                 + `<div class="hx-body"><div class="hx-name" title="${esc(n.name)}">${esc(n.name)}</div>`
                 + `<div class="hx-meta"><span class="hx-ver">${esc(n.version)}</span><span class="hx-dot hx-s-${esc(n.status)}" title="${esc(T.status[n.status] || n.status)}"></span><span class="hx-cat">${esc(n.categoryLabel)}</span></div></div>`
                 + `<button class="hx-toggle" type="button" tabindex="-1"></button>`;
        }

        function ensureEl(v) {
            let rec = S.els.get(v.id);
            if (rec) { rec.v = v; return rec; }
            const el = document.createElement('div');
            const col = colorOf(v.kind === 'group' ? v.cat : v.n.category);
            el.className = 'hx-node' + (v.kind === 'group' ? ' hx-group' : '') + (v.kind === 'pdt' && v.depth === 0 ? ' hx-root' : '');
            el.style.setProperty('--c', col.c);
            el.style.setProperty('--cs', col.cs);
            el.dataset.id = v.id;
            el.setAttribute('role', 'treeitem');
            el.innerHTML = nodeHtml(v);
            nodesLayer.appendChild(el);
            const edge = document.createElementNS('http://www.w3.org/2000/svg', 'path');
            edge.setAttribute('class', 'hx-edge');
            edgesSvg.appendChild(edge);
            rec = { el, edge, v };
            S.els.set(v.id, rec);
            return rec;
        }

        function removeEl(id) {
            const rec = S.els.get(id);
            if (!rec) return;
            rec.el.remove(); rec.edge.remove();
            S.els.delete(id);
        }

        function refreshNodeChrome() {
            S.els.forEach(({ el, v }) => {
                const t = el.querySelector('.hx-toggle');
                if (!t) return;
                const has = v.children.length > 0;
                t.style.display = has ? '' : 'none';
                if (!has) return;
                const open = isOpen(v);
                t.classList.toggle('hx-closed', !open);
                t.innerHTML = open ? '<i class="fas fa-minus" style="font-size:9px"></i>' : esc(v.total);
                t.title = open ? '' : v.total + ' ' + T.templates;
                el.setAttribute('aria-expanded', open ? 'true' : 'false');
            });
        }

        function drawFrame() {
            const all = new Map(S.pos);
            S.leaving.forEach(l => all.set(l.id, l.cur));
            all.forEach((p, id) => {
                const rec = S.els.get(id);
                if (!rec) return;
                const sz = sizeOf(rec.v);
                rec.el.style.transform = `translate(${p.x - sz.w / 2}px, ${p.y - sz.h / 2}px)`;
                rec.el.style.opacity = p.o;
                const par = rec.v.parent;
                const pp = par && all.get(par.id);
                if (!pp) { rec.edge.setAttribute('d', ''); return; }
                const ps = sizeOf(par);
                let d;
                if (S.orient === 'h') {
                    const x1 = pp.x + ps.w / 2, y1 = pp.y, x2 = p.x - sz.w / 2, y2 = p.y, m = (x2 - x1) / 2;
                    d = `M${x1},${y1} C${x1 + m},${y1} ${x2 - m},${y2} ${x2},${y2}`;
                } else {
                    const x1 = pp.x, y1 = pp.y + ps.h / 2, x2 = p.x, y2 = p.y - sz.h / 2, m = (y2 - y1) / 2;
                    d = `M${x1},${y1} C${x1},${y1 + m} ${x2},${y2 - m} ${x2},${y2}`;
                }
                rec.edge.setAttribute('d', d);
                rec.edge.style.opacity = Math.min(p.o, pp.o);
            });
            scheduleMini();
        }

        // ------------------------------------------------------------------ relayout + tween
        let tween = null;
        const ease = t => t < .5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2;

        function relayout({ anchor = null, animate = true } = {}) {
            const prevView = S.view;
            S.view = buildView();
            const target = layout();
            S.target = target;

            // Finish any exit still running from the previous relayout.
            S.leaving.forEach(l => removeEl(l.id));
            S.leaving = [];

            const from = new Map();
            target.forEach((t, id) => {
                const v = S.view.get(id);
                ensureEl(v);
                if (S.pos.has(id)) { from.set(id, { ...S.pos.get(id) }); return; }
                let a = v.parent;
                while (a && !S.pos.has(a.id)) a = a.parent;
                const p = a ? S.pos.get(a.id) : t;
                from.set(id, { x: p.x, y: p.y, o: 0 });
            });
            const leaving = [];
            S.pos.forEach((p, id) => {
                if (target.has(id)) return;
                let a = (prevView.get(id) || {}).parent;
                while (a && !target.has(a.id)) a = a.parent;
                const to = a ? target.get(a.id) : p;
                leaving.push({ id, from: { ...p }, to: { x: to.x, y: to.y, o: 0 }, cur: { ...p } });
            });
            S.leaving = leaving;
            S.pos = new Map(from);
            refreshNodeChrome();
            applyFilters();
            applyHighlights();

            // Keep the toggled node still on screen while the tree reflows around it.
            const cam0 = { ...S.cam };
            let camShift = null;
            if (anchor && from.has(anchor) && target.has(anchor)) {
                const a0 = from.get(anchor), a1 = target.get(anchor);
                camShift = { dx: (a1.x - a0.x) * S.cam.k, dy: (a1.y - a0.y) * S.cam.k };
            }

            if (tween) cancelAnimationFrame(tween);
            const finish = () => {
                target.forEach((t, id) => S.pos.set(id, { x: t.x, y: t.y, o: 1 }));
                S.leaving.forEach(l => removeEl(l.id));
                S.leaving = [];
                if (camShift) setCam({ x: cam0.x - camShift.dx, y: cam0.y - camShift.dy, k: cam0.k });
                drawFrame();
                tween = null;
            };
            if (!animate || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return finish();
            stopCamAnim();
            const t0 = performance.now();
            const step = now => {
                const r = Math.min(1, (now - t0) / TWEEN_MS), e = ease(r);
                target.forEach((t, id) => {
                    const f = from.get(id);
                    S.pos.set(id, { x: f.x + (t.x - f.x) * e, y: f.y + (t.y - f.y) * e, o: f.o + (1 - f.o) * e });
                });
                S.leaving.forEach(l => {
                    l.cur = { x: l.from.x + (l.to.x - l.from.x) * e, y: l.from.y + (l.to.y - l.from.y) * e, o: l.from.o * (1 - e) };
                });
                if (camShift) setCam({ x: cam0.x - camShift.dx * e, y: cam0.y - camShift.dy * e, k: cam0.k });
                drawFrame();
                if (r < 1) tween = requestAnimationFrame(step); else finish();
            };
            tween = requestAnimationFrame(step);
        }

        // ------------------------------------------------------------------ camera
        const zoomPct = $('hxZoomPct');
        function setCam(c) {
            S.cam.k = Math.max(MIN_K, Math.min(MAX_K, c.k));
            S.cam.x = c.x; S.cam.y = c.y;
            world.style.transform = `translate(${S.cam.x}px, ${S.cam.y}px) scale(${S.cam.k})`;
            let g = 22 * S.cam.k;
            while (g < 14) g *= 2;
            while (g > 44) g /= 2;
            vp.style.backgroundSize = `${g}px ${g}px`;
            vp.style.backgroundPosition = `${S.cam.x}px ${S.cam.y}px`;
            vp.classList.toggle('hx-lod', S.cam.k < 0.5);
            vp.classList.toggle('hx-lod2', S.cam.k < 0.2);
            zoomPct.textContent = Math.round(S.cam.k * 100) + '%';
            scheduleMini();
        }
        let camAnim = null;
        const stopCamAnim = () => { if (camAnim) { cancelAnimationFrame(camAnim); camAnim = null; } };
        function animateCam(to, ms = 450) {
            stopCamAnim();
            const from = { ...S.cam }, t0 = performance.now();
            if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return setCam(to);
            const step = now => {
                const r = Math.min(1, (now - t0) / ms), e = ease(r);
                setCam({ x: from.x + (to.x - from.x) * e, y: from.y + (to.y - from.y) * e, k: from.k + (to.k - from.k) * e });
                camAnim = r < 1 ? requestAnimationFrame(step) : null;
            };
            camAnim = requestAnimationFrame(step);
        }
        function zoomAt(factor, sx, sy, animated) {
            const k = Math.max(MIN_K, Math.min(MAX_K, S.cam.k * factor));
            const wx = (sx - S.cam.x) / S.cam.k, wy = (sy - S.cam.y) / S.cam.k;
            const to = { k, x: sx - wx * k, y: sy - wy * k };
            animated ? animateCam(to, 250) : setCam(to);
        }
        function bounds(ids) {
            let x0 = Infinity, y0 = Infinity, x1 = -Infinity, y1 = -Infinity;
            (ids || [...S.target.keys()]).forEach(id => {
                const p = S.target.get(id), v = S.view.get(id);
                if (!p || !v) return;
                const s = sizeOf(v);
                x0 = Math.min(x0, p.x - s.w / 2); x1 = Math.max(x1, p.x + s.w / 2);
                y0 = Math.min(y0, p.y - s.h / 2); y1 = Math.max(y1, p.y + s.h / 2);
            });
            return isFinite(x0) ? { x0, y0, x1, y1 } : { x0: 0, y0: 0, x1: 1, y1: 1 };
        }
        function fitCam(b, maxK = 1.1) {
            const W = vp.clientWidth, Hh = vp.clientHeight;
            const pad = { t: 80, b: 60, l: 40, r: panel.classList.contains('hx-open') ? 400 : 70 };
            const k = Math.max(MIN_K, Math.min(maxK, (W - pad.l - pad.r) / (b.x1 - b.x0), (Hh - pad.t - pad.b) / (b.y1 - b.y0)));
            return {
                k,
                x: pad.l + (W - pad.l - pad.r - (b.x1 - b.x0) * k) / 2 - b.x0 * k,
                y: pad.t + (Hh - pad.t - pad.b - (b.y1 - b.y0) * k) / 2 - b.y0 * k,
            };
        }
        const fit = (animated = true) => { const c = fitCam(bounds()); animated ? animateCam(c) : setCam(c); };
        // The trunk (first root) at a legible zoom: the opening view of a large tree.
        function trunkCam(k) {
            const root = S.view.get('__root').children[0];
            const p = root && S.target.get(root.id);
            if (!p) return fitCam(bounds());
            return S.orient === 'h'
                ? { k, x: 60 + NODE.w / 2 * k - p.x * k, y: vp.clientHeight / 2 - p.y * k }
                : { k, x: vp.clientWidth / 2 - p.x * k, y: 110 - p.y * k };
        }
        // Fit when the result is still readable, otherwise frame the trunk.
        function smartFit(animated = true) {
            let c = fitCam(bounds());
            if (c.k < 0.45) c = trunkCam(0.6);
            animated ? animateCam(c) : setCam(c);
        }
        function centerOn(id, k) {
            const p = S.target.get(id);
            if (!p) return;
            k = k || Math.max(S.cam.k, 0.85);
            const W = vp.clientWidth - (panel.classList.contains('hx-open') ? 390 : 0), Hh = vp.clientHeight;
            animateCam({ k, x: W / 2 - p.x * k, y: Hh / 2 - p.y * k });
        }
        function ensureVisible(id) {
            const p = S.target.get(id);
            if (!p) return;
            const sx = S.cam.x + p.x * S.cam.k, sy = S.cam.y + p.y * S.cam.k;
            const right = vp.clientWidth - (panel.classList.contains('hx-open') ? 400 : 60);
            if (sx < 160 || sx > right - 140 || sy < 100 || sy > vp.clientHeight - 80 || S.cam.k < 0.5) centerOn(id);
        }

        // ------------------------------------------------------------------ filters & highlights
        const matches = n => !S.query || n._hay.includes(S.query);
        const pdtsUnder = v => v.children.flatMap(c => (c.kind === 'pdt' ? [c] : []).concat(pdtsUnder(c)));
        function applyFilters() {
            S.els.forEach(({ el, edge, v }) => {
                let dim, hits = 0;
                if (v.kind === 'pdt') {
                    dim = !matches(v.n) || S.statusOff.has(v.n.status);
                } else {
                    const under = pdtsUnder(v);
                    dim = !under.some(c => matches(c.n) && !S.statusOff.has(c.n.status));
                }
                if (S.query && !isOpen(v)) hits = pdtsUnder(v).filter(c => matches(c.n)).length;
                el.classList.toggle('hx-dim', dim);
                el.classList.toggle('hx-match', !!S.query && v.kind === 'pdt' && matches(v.n));
                edge.classList.toggle('hx-dim', dim);
                let badge = el.querySelector('.hx-hits');
                if (hits) {
                    if (!badge) { badge = document.createElement('span'); badge.className = 'hx-hits'; el.appendChild(badge); }
                    badge.textContent = hits;
                } else if (badge) badge.remove();
            });
        }
        function applyHighlights() {
            const onPath = new Set();
            [S.selected, S.hover].forEach(id => {
                let v = id && S.view.get(id);
                while (v && v.kind !== 'root') { onPath.add(v.id); v = v.parent; }
            });
            S.els.forEach(({ el, edge, v }) => {
                el.classList.toggle('hx-selected', v.id === S.selected);
                el.classList.toggle('hx-onpath', onPath.has(v.id));
                edge.classList.toggle('hx-active', onPath.has(v.id) && v.parent && onPath.has(v.parent.id));
            });
            // Draw highlighted edges last so they sit above the grey ones.
            S.els.forEach(({ edge }) => { if (edge.classList.contains('hx-active')) edgesSvg.appendChild(edge); });
        }

        // ------------------------------------------------------------------ actions
        function toggle(id) {
            const v = S.view.get(id);
            if (!v || !v.children.length) return;
            S.collapsed.has(id) ? S.collapsed.delete(id) : S.collapsed.add(id);
            relayout({ anchor: id });
        }
        function reveal(id) {
            let v = S.view.get(id), changed = false;
            for (let a = v && v.parent; a; a = a.parent) if (S.collapsed.delete(a.id)) changed = true;
            if (changed) relayout({ animate: false });
        }
        function select(id, { focus = false, open = true } = {}) {
            S.selected = id;
            applyHighlights();
            if (id && open) renderPanel(id); else closePanel(false);
            if (id && focus) ensureVisible(id);
            const url = new URL(location.href);
            const v = id && S.view.get(id);
            if (v && v.kind === 'pdt') url.searchParams.set('pdt', v.n.guid); else url.searchParams.delete('pdt');
            history.replaceState(null, '', url);
        }
        function goTo(guid) {
            reveal(guid);
            select(guid);
            centerOn(guid);
        }
        function collapseAll() {
            S.collapsed.clear();
            S.view.forEach(v => { if (v.kind !== 'root' && v.children.length && !(v.kind === 'pdt' && v.depth === 0)) S.collapsed.add(v.id); });
            relayout({ animate: true });
            setTimeout(() => smartFit(), TWEEN_MS + 20);
        }
        function expandAll() {
            S.collapsed.clear();
            relayout({ animate: true });
            setTimeout(() => smartFit(), TWEEN_MS + 20);
        }

        // ------------------------------------------------------------------ panel
        function miniThumb(n) {
            const c = colorOf(n.category);
            return `<span class="hx-li-mini" style="--c:${c.c};--cs:${c.cs}">${n.image ? `<img src="${esc(n.image)}" alt="">` : esc(initials(n.name))}</span>`;
        }
        function liBtn(n) {
            return `<button class="hx-li" type="button" data-go="${esc(n.guid)}">${miniThumb(n)}<span class="hx-li-name">${esc(n.name)}</span><small>${esc(n.version)}</small><span class="hx-dot hx-s-${esc(n.status)}"></span></button>`;
        }
        function renderPanel(id) {
            const v = S.view.get(id);
            if (!v) return;
            if (v.kind === 'group') {
                const col = colorOf(v.cat), list = pdtsUnder(v).map(c => c.n);
                const parent = v.parent.n;
                panel.style.setProperty('--c', col.c); panel.style.setProperty('--cs', col.cs);
                panel.innerHTML = `
                    <div class="hx-panel-hero">
                        <button class="hx-panel-close" type="button" data-close title="${esc(T.close)}"><i class="fas fa-times"></i></button>
                        <div class="hx-panel-img"><i class="fas fa-layer-group"></i></div>
                        <h3 class="hx-panel-name">${esc(v.label)}</h3>
                        <div class="hx-pills"><span class="hx-pill hx-pill-cat">${list.length} ${esc(T.templates)}</span></div>
                    </div>
                    <div class="hx-panel-body">
                        <div class="hx-sec"><h4>${esc(T.subtypeOf)}</h4><div class="hx-list">${liBtn(parent)}</div></div>
                        <div class="hx-sec"><h4>${esc(T.subtypes)} <span>${list.length}</span></h4><div class="hx-list">${list.map(liBtn).join('')}</div></div>
                    </div>`;
                openPanel();
                return;
            }
            const n = v.n, col = colorOf(n.category);
            const ancestors = [];
            for (let a = v.parent; a && a.kind !== 'root'; a = a.parent) if (a.kind === 'pdt') ancestors.unshift(a.n);
            const children = (kidsOf.get(n.guid) || []);
            const parts = (n.parts || []).map(g => byGuid.get(g)).filter(Boolean);
            const st = T.status[n.status] || n.status;
            panel.style.setProperty('--c', col.c); panel.style.setProperty('--cs', col.cs);
            panel.innerHTML = `
                <div class="hx-panel-hero">
                    <button class="hx-panel-close" type="button" data-close title="${esc(T.close)} (Esc)"><i class="fas fa-times"></i></button>
                    <div class="hx-panel-img">${n.image ? `<img src="${esc(n.image)}" alt="">` : esc(initials(n.name))}</div>
                    <h3 class="hx-panel-name">${esc(n.name)}</h3>
                    ${n.altName && n.altName !== n.name ? `<div class="hx-panel-alt">${esc(n.altName)}</div>` : ''}
                    <div class="hx-pills">
                        <span class="hx-pill">${esc(n.version)}</span>
                        <span class="hx-pill"><span class="hx-dot hx-s-${esc(n.status)}"></span>${esc(st)}</span>
                        <span class="hx-pill hx-pill-cat">${esc(n.categoryLabel)}</span>
                    </div>
                </div>
                <div class="hx-actions">
                    <a class="hx-act hx-act-primary" href="${esc(n.urls.view)}"><i class="fas fa-eye"></i>${esc(T.view)}</a>
                    <a class="hx-act" href="${esc(n.urls.review)}"><i class="fas fa-clipboard-check"></i>${esc(T.review)}</a>
                    <a class="hx-act" href="${esc(n.urls.metadata)}"><i class="fas fa-info-circle"></i>${esc(T.metadata)}</a>
                </div>
                <div class="hx-panel-body">
                    ${ancestors.length ? `<div class="hx-sec"><h4>${esc(T.path)} <button class="hx-link" type="button" data-center><i class="fas fa-crosshairs"></i> ${esc(T.center)}</button></h4>
                        <div class="hx-crumbs">${ancestors.map(a => `<button class="hx-link" type="button" data-go="${esc(a.guid)}">${esc(a.name)}</button><i class="fas fa-chevron-right"></i>`).join('')}<span style="font-weight:700;color:#0f172a">${esc(n.name)}</span></div></div>` : ''}
                    ${n.description ? `<div class="hx-sec"><h4>${esc(T.description)}</h4><p class="hx-desc">${esc(n.description)}</p></div>` : ''}
                    ${children.length ? `<div class="hx-sec"><h4>${esc(T.subtypes)} <span>${children.length}</span></h4><div class="hx-list">${children.map(liBtn).join('')}</div></div>` : ''}
                    ${parts.length ? `<div class="hx-sec"><h4>${esc(T.hasParts)}</h4><div class="hx-list">${parts.map(liBtn).join('')}</div></div>` : ''}
                    ${n.otherVersions.length ? `<div class="hx-sec"><h4>${esc(T.otherVersions)}</h4><div class="hx-list">${n.otherVersions.map(o => `<a class="hx-li" href="${esc(o.url)}"><span class="hx-li-name">${esc(o.label)}</span><span class="hx-dot hx-s-${esc(o.status)}"></span><small>${esc(T.status[o.status] || o.status)}</small></a>`).join('')}</div></div>` : ''}
                    ${n.admin.length ? `<div class="hx-sec hx-admin"><h4>Admin</h4>${n.admin.map(a => `<a href="${esc(a.url)}">${esc(a.label)}</a>`).join('')}</div>` : ''}
                </div>`;
            openPanel();
        }
        function openPanel() { panel.classList.add('hx-open'); $('hx').classList.add('hx-panel-on'); }
        function closePanel(clearSel = true) {
            panel.classList.remove('hx-open');
            $('hx').classList.remove('hx-panel-on');
            if (clearSel && S.selected) select(null, { open: false });
        }
        panel.addEventListener('click', e => {
            const go = e.target.closest('[data-go]');
            if (go) return goTo(go.dataset.go);
            if (e.target.closest('[data-close]')) return closePanel();
            if (e.target.closest('[data-center]') && S.selected) return centerOn(S.selected);
        });

        // ------------------------------------------------------------------ pointer: pan / pinch / click
        const pointers = new Map();
        let drag = null, pinch = null;
        vp.addEventListener('pointerdown', e => {
            if (e.button !== 0 && e.pointerType === 'mouse') return;
            stopCamAnim();
            pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
            if (pointers.size === 2) {
                const [a, b] = [...pointers.values()];
                pinch = { d: Math.hypot(a.x - b.x, a.y - b.y), k: S.cam.k, cx: (a.x + b.x) / 2, cy: (a.y + b.y) / 2, cam: { ...S.cam } };
                drag = null;
                return;
            }
            drag = { x: e.clientX, y: e.clientY, cam: { ...S.cam }, moved: false, target: e.target, id: e.pointerId };
        });
        vp.addEventListener('pointermove', e => {
            if (pointers.has(e.pointerId)) pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
            if (pinch && pointers.size === 2) {
                const [a, b] = [...pointers.values()];
                const r = vp.getBoundingClientRect();
                const k = Math.max(MIN_K, Math.min(MAX_K, pinch.k * Math.hypot(a.x - b.x, a.y - b.y) / pinch.d));
                const cx = (a.x + b.x) / 2 - r.left, cy = (a.y + b.y) / 2 - r.top;
                const wx = (pinch.cx - r.left - pinch.cam.x) / pinch.cam.k, wy = (pinch.cy - r.top - pinch.cam.y) / pinch.cam.k;
                setCam({ k, x: cx - wx * k, y: cy - wy * k });
                return;
            }
            if (drag) {
                const dx = e.clientX - drag.x, dy = e.clientY - drag.y;
                if (!drag.moved && Math.hypot(dx, dy) > 4) {
                    drag.moved = true;
                    vp.classList.add('hx-panning');
                    try { vp.setPointerCapture(drag.id); } catch (err) {}
                }
                if (drag.moved) setCam({ x: drag.cam.x + dx, y: drag.cam.y + dy, k: drag.cam.k });
                return;
            }
            const nodeEl = e.target.closest && e.target.closest('.hx-node');
            const hid = nodeEl ? nodeEl.dataset.id : null;
            if (hid !== S.hover) { S.hover = hid; applyHighlights(); }
        });
        const endPointer = e => {
            pointers.delete(e.pointerId);
            if (pinch) { if (pointers.size < 2) pinch = null; return; }
            if (!drag) return;
            const d = drag; drag = null;
            vp.classList.remove('hx-panning');
            if (d.moved || e.type === 'pointercancel') return;
            const tog = d.target.closest('.hx-toggle');
            const nodeEl = d.target.closest('.hx-node');
            if (tog && nodeEl) return toggle(nodeEl.dataset.id);
            if (nodeEl) {
                const id = nodeEl.dataset.id, v = S.view.get(id);
                if (v.kind === 'group') { toggle(id); select(id); }
                else select(id);
                return;
            }
            if (S.selected) closePanel();
        };
        vp.addEventListener('pointerup', endPointer);
        vp.addEventListener('pointercancel', endPointer);
        vp.addEventListener('pointerleave', () => { if (S.hover && !drag) { S.hover = null; applyHighlights(); } });
        vp.addEventListener('dblclick', e => {
            const nodeEl = e.target.closest('.hx-node');
            if (e.target.closest('.hx-toggle')) return;
            if (nodeEl) {
                const v = S.view.get(nodeEl.dataset.id);
                if (v && v.kind === 'pdt') window.location.href = v.n.urls.view;
                return;
            }
            const r = vp.getBoundingClientRect();
            zoomAt(1.6, e.clientX - r.left, e.clientY - r.top, true);
        });
        vp.addEventListener('wheel', e => {
            e.preventDefault();
            stopCamAnim();
            const r = vp.getBoundingClientRect();
            const unit = e.deltaMode === 1 ? 16 : e.deltaMode === 2 ? 400 : 1;
            const dy = e.deltaY * unit;
            // Trackpad pinch arrives as ctrl+wheel with small deltas: make it more responsive.
            const factor = Math.exp(-dy * (e.ctrlKey ? 0.01 : 0.0018));
            zoomAt(factor, e.clientX - r.left, e.clientY - r.top, false);
        }, { passive: false });

        // ------------------------------------------------------------------ keyboard
        function siblingsOf(v) { return v.parent ? v.parent.children : []; }
        document.addEventListener('keydown', e => {
            const inField = /^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement.tagName);
            if (e.key === '/' && !inField) { e.preventDefault(); searchInput.focus(); searchInput.select(); return; }
            if (inField) return;
            if ((e.key === 'Enter' || e.key === ' ') && /^(BUTTON|A)$/.test(document.activeElement.tagName)) return;
            if (e.ctrlKey || e.metaKey || e.altKey) return;
            const c = { x: vp.clientWidth / 2, y: vp.clientHeight / 2 };
            switch (e.key) {
                case '+': case '=': zoomAt(1.25, c.x, c.y, true); break;
                case '-': case '_': zoomAt(0.8, c.x, c.y, true); break;
                case '0': fit(); break;
                case 'f': case 'F': toggleFullscreen(); break;
                case 'Escape': if (S.selected) closePanel(); break;
                case 'ArrowLeft': case 'ArrowRight': case 'ArrowUp': case 'ArrowDown': {
                    if (!S.selected || !S.view.get(S.selected)) {
                        const first = S.view.get('__root').children[0];
                        if (first) { e.preventDefault(); select(first.id, { focus: true }); }
                        return;
                    }
                    e.preventDefault();
                    const v = S.view.get(S.selected);
                    const h = S.orient === 'h';
                    const toParent = h ? 'ArrowLeft' : 'ArrowUp', toChild = h ? 'ArrowRight' : 'ArrowDown';
                    const prev = h ? 'ArrowUp' : 'ArrowLeft';
                    let next = null;
                    if (e.key === toParent) next = v.parent && v.parent.kind !== 'root' ? v.parent : null;
                    else if (e.key === toChild) {
                        if (v.children.length && !isOpen(v)) { toggle(v.id); return; }
                        next = v.children[0] || null;
                    } else {
                        const sib = siblingsOf(v), i = sib.indexOf(v);
                        next = sib[i + (e.key === prev ? -1 : 1)] || null;
                    }
                    if (next) select(next.id, { focus: true });
                    break;
                }
                case 'Enter': {
                    const v = S.selected && S.view.get(S.selected);
                    if (v && v.kind === 'pdt') window.location.href = v.n.urls.view;
                    else if (v) toggle(v.id);
                    break;
                }
                case ' ': {
                    const v = S.selected && S.view.get(S.selected);
                    if (v) { e.preventDefault(); toggle(v.id); }
                    break;
                }
            }
        });

        // ------------------------------------------------------------------ search
        let kb = -1, hits = [];
        function highlight(text, q) {
            if (!q) return esc(text);
            const f = fold(text), i = f.indexOf(q);
            if (i < 0) return esc(text);
            return esc(text.slice(0, i)) + '<mark>' + esc(text.slice(i, i + q.length)) + '</mark>' + esc(text.slice(i + q.length));
        }
        function renderResults() {
            if (!S.query) { results.classList.remove('hx-open'); return; }
            hits = RAW.filter(matches).sort((a, b) => (a._hay.indexOf(S.query) - b._hay.indexOf(S.query)) || byName(a, b)).slice(0, 30);
            kb = hits.length ? 0 : -1;
            results.innerHTML = hits.length
                ? hits.map((n, i) => `<div class="hx-res${i === kb ? ' hx-kb' : ''}" data-i="${i}">${miniThumb(n)}<div style="min-width:0"><div class="hx-res-name">${highlight(n.name, S.query)}</div><div class="hx-res-sub">${esc(n.categoryLabel)} · ${esc(n.version)}</div></div><span class="hx-dot hx-s-${esc(n.status)}"></span></div>`).join('')
                : `<div class="hx-empty">${esc(T.noResults)}</div>`;
            results.classList.add('hx-open');
        }
        function setKb(i) {
            kb = Math.max(0, Math.min(hits.length - 1, i));
            results.querySelectorAll('.hx-res').forEach((el, j) => el.classList.toggle('hx-kb', j === kb));
            const cur = results.querySelector('.hx-kb');
            if (cur) cur.scrollIntoView({ block: 'nearest' });
        }
        function pickResult(i) {
            const n = hits[i];
            if (!n) return;
            results.classList.remove('hx-open');
            searchInput.blur();
            goTo(n.guid);
        }
        searchInput.addEventListener('input', () => {
            S.query = fold(searchInput.value.trim());
            $('hxClear').style.display = searchInput.value ? 'block' : 'none';
            $('hxKbd').style.display = searchInput.value ? 'none' : '';
            renderResults();
            applyFilters();
        });
        searchInput.addEventListener('keydown', e => {
            if (e.key === 'ArrowDown') { e.preventDefault(); setKb(kb + 1); }
            else if (e.key === 'ArrowUp') { e.preventDefault(); setKb(kb - 1); }
            else if (e.key === 'Enter') { e.preventDefault(); pickResult(kb); }
            else if (e.key === 'Escape') { if (searchInput.value) { searchInput.value = ''; searchInput.dispatchEvent(new Event('input')); } else searchInput.blur(); }
        });
        searchInput.addEventListener('focus', () => { if (S.query) renderResults(); });
        results.addEventListener('mousedown', e => {
            const r = e.target.closest('.hx-res');
            if (r) { e.preventDefault(); pickResult(+r.dataset.i); }
        });
        document.addEventListener('mousedown', e => { if (!e.target.closest('.hx-search')) results.classList.remove('hx-open'); });
        $('hxClear').addEventListener('click', () => { searchInput.value = ''; searchInput.dispatchEvent(new Event('input')); searchInput.focus(); });

        // ------------------------------------------------------------------ toolbar
        const groupBtn = $('hxGroup'), hBtn = $('hxOrientH'), vBtn = $('hxOrientV');
        function syncToolbar() {
            groupBtn.classList.toggle('hx-on', S.group);
            groupBtn.setAttribute('aria-pressed', S.group);
            hBtn.classList.toggle('hx-on', S.orient === 'h');
            vBtn.classList.toggle('hx-on', S.orient === 'v');
            vp.classList.toggle('hx-h', S.orient === 'h');
            vp.classList.toggle('hx-v', S.orient === 'v');
        }
        groupBtn.addEventListener('click', () => {
            S.group = !S.group; savePrefs(); syncToolbar();
            if (S.group) collapseGroups();
            if (S.selected && S.selected.startsWith('g:')) select(null, { open: false });
            relayout();
            setTimeout(() => smartFit(), TWEEN_MS + 20);
        });
        const setOrient = o => {
            if (S.orient === o) return;
            S.orient = o; savePrefs(); syncToolbar();
            relayout();
            setTimeout(() => (S.selected ? centerOn(S.selected) : smartFit()), TWEEN_MS + 20);
        };
        hBtn.addEventListener('click', () => setOrient('h'));
        vBtn.addEventListener('click', () => setOrient('v'));
        $('hxExpand').addEventListener('click', expandAll);
        $('hxCollapse').addEventListener('click', collapseAll);
        $('hxZoomIn').addEventListener('click', () => zoomAt(1.25, vp.clientWidth / 2, vp.clientHeight / 2, true));
        $('hxZoomOut').addEventListener('click', () => zoomAt(0.8, vp.clientWidth / 2, vp.clientHeight / 2, true));
        $('hxFit').addEventListener('click', () => fit());
        zoomPct.addEventListener('click', () => zoomAt(1 / S.cam.k, vp.clientWidth / 2, vp.clientHeight / 2, true));
        function toggleFullscreen() {
            const box = $('hx');
            if (document.fullscreenElement) document.exitFullscreen();
            else if (box.requestFullscreen) box.requestFullscreen();
        }
        $('hxFull').addEventListener('click', toggleFullscreen);
        document.addEventListener('fullscreenchange', () => {
            $('hxFull').innerHTML = document.fullscreenElement ? '<i class="fas fa-compress"></i>' : '<i class="fas fa-expand"></i>';
            setTimeout(scheduleMini, 60);
        });
        $('hxLegend').addEventListener('click', e => {
            const chip = e.target.closest('[data-status]');
            if (!chip) return;
            const s = chip.dataset.status;
            S.statusOff.has(s) ? S.statusOff.delete(s) : S.statusOff.add(s);
            chip.classList.toggle('hx-off', S.statusOff.has(s));
            applyFilters();
        });

        // ------------------------------------------------------------------ minimap
        const mini = $('hxMini'), mctx = mini.getContext('2d');
        let miniQueued = false, miniXf = null;
        const dpr = Math.max(1, window.devicePixelRatio || 1);
        mini.width = 200 * dpr; mini.height = 128 * dpr;
        function scheduleMini() {
            if (miniQueued) return;
            miniQueued = true;
            requestAnimationFrame(() => { miniQueued = false; drawMini(); });
        }
        function drawMini() {
            const W = 200, Hh = 128, pad = 8;
            mctx.setTransform(dpr, 0, 0, dpr, 0, 0);
            mctx.clearRect(0, 0, W, Hh);
            mctx.fillStyle = '#f8fafc';
            mctx.fillRect(0, 0, W, Hh);
            const b = bounds();
            const s = Math.min((W - pad * 2) / (b.x1 - b.x0), (Hh - pad * 2) / (b.y1 - b.y0));
            const ox = pad + (W - pad * 2 - (b.x1 - b.x0) * s) / 2 - b.x0 * s;
            const oy = pad + (Hh - pad * 2 - (b.y1 - b.y0) * s) / 2 - b.y0 * s;
            miniXf = { s, ox, oy };
            S.pos.forEach((p, id) => {
                const rec = S.els.get(id);
                if (!rec) return;
                const sz = sizeOf(rec.v);
                const col = rec.v.kind === 'pdt' && rec.v.depth === 0 ? { c: '#1e293b' } : colorOf(rec.v.kind === 'group' ? rec.v.cat : rec.v.n.category);
                mctx.globalAlpha = (rec.el.classList.contains('hx-dim') ? 0.25 : 0.9) * p.o;
                mctx.fillStyle = id === S.selected ? '#6366f1' : col.c;
                mctx.fillRect(ox + (p.x - sz.w / 2) * s, oy + (p.y - sz.h / 2) * s, Math.max(1.5, sz.w * s), Math.max(1.5, sz.h * s));
            });
            mctx.globalAlpha = 1;
            const vx = (-S.cam.x / S.cam.k) * s + ox, vy = (-S.cam.y / S.cam.k) * s + oy;
            const vw = vp.clientWidth / S.cam.k * s, vh = vp.clientHeight / S.cam.k * s;
            mctx.fillStyle = 'rgba(99,102,241,.08)';
            mctx.fillRect(vx, vy, vw, vh);
            mctx.strokeStyle = '#6366f1';
            mctx.lineWidth = 1.5;
            mctx.strokeRect(vx, vy, vw, vh);
        }
        let miniDrag = false;
        const miniGo = e => {
            if (!miniXf) return;
            const r = mini.getBoundingClientRect();
            const wx = (e.clientX - r.left - miniXf.ox) / miniXf.s, wy = (e.clientY - r.top - miniXf.oy) / miniXf.s;
            setCam({ k: S.cam.k, x: vp.clientWidth / 2 - wx * S.cam.k, y: vp.clientHeight / 2 - wy * S.cam.k });
        };
        mini.addEventListener('pointerdown', e => { miniDrag = true; stopCamAnim(); mini.setPointerCapture(e.pointerId); miniGo(e); });
        mini.addEventListener('pointermove', e => { if (miniDrag) miniGo(e); });
        mini.addEventListener('pointerup', () => { miniDrag = false; });
        window.addEventListener('resize', scheduleMini);

        // ------------------------------------------------------------------ boot
        function collapseGroups() {
            buildView().forEach(v => { if (v.kind === 'group') S.collapsed.add(v.id); });
        }
        syncToolbar();
        collapseGroups();
        relayout({ animate: false });

        const depthMax = Math.max(0, ...[...buildView().values()].filter(v => v.kind === 'pdt').map(v => {
            let d = 0; for (let a = v.parent; a && a.kind !== 'root'; a = a.parent) if (a.kind === 'pdt') d++; return d;
        }));
        $('hxStatLevels').textContent = RAW.length ? depthMax + 1 : 0;
        $('hxStatCats').textContent = cats.length;

        const start = new URL(location.href).searchParams.get('pdt');
        if (start && byGuid.has(start)) {
            reveal(start);
            select(start);
            const p = S.target.get(start);
            const k = 0.95, W = vp.clientWidth - 390;
            setCam({ k, x: W / 2 - p.x * k, y: vp.clientHeight / 2 - p.y * k });
        } else {
            const c = fitCam(bounds());
            // Too much to read at once: open on the trunk at a legible zoom instead.
            setCam(c.k < 0.55 ? trunkCam(0.75) : c);
        }
        drawFrame();
        if (!RAW.length) $('hxHint').textContent = T.noResults;
        setTimeout(() => { $('hxHint').style.opacity = 0; }, 7000);
    })();
    </script>
</x-app-layout>
