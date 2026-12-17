{{-- Compact pager for a LengthAwarePaginator ($paginator). Plain CSS, wraps on narrow
     screens. Laravel's default view assumes Tailwind's mobile-first breakpoints, which this
     project inverts (sm: means phones), so it showed the full page list on phones. --}}
@if ($paginator->hasPages())
    @php
        $cur = $paginator->currentPage();
        $last = $paginator->lastPage();
        $pages = collect([1, $cur - 1, $cur, $cur + 1, $last])->filter(fn($p) => $p >= 1 && $p <= $last)->unique()->sort()->values();
    @endphp
    <nav class="adm-pager" role="navigation" aria-label="Pagination">
        @if ($paginator->onFirstPage())
            <span class="is-off">‹</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Previous">‹</a>
        @endif
        @foreach ($pages as $i => $p)
            @if ($i > 0 && $p - $pages[$i - 1] > 1)<span class="is-gap">…</span>@endif
            @if ($p == $cur)
                <span class="is-cur" aria-current="page">{{ $p }}</span>
            @else
                <a href="{{ $paginator->url($p) }}">{{ $p }}</a>
            @endif
        @endforeach
        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Next">›</a>
        @else
            <span class="is-off">›</span>
        @endif
    </nav>
    @once
        <style>
            .adm-pager { display:flex; flex-wrap:wrap; gap:4px; align-items:center; }
            .adm-pager a, .adm-pager span { min-width:32px; height:32px; padding:0 8px; display:inline-flex; align-items:center; justify-content:center;
                border:1px solid #cbd5e1; border-radius:6px; font-size:13px; text-decoration:none; color:#334155; background:#fff; }
            .adm-pager a:hover { background:#f1f5f9; }
            .adm-pager .is-cur { background:#334155; border-color:#334155; color:#fff; font-weight:700; }
            .adm-pager .is-off { opacity:.4; }
            .adm-pager .is-gap { border:0; background:none; min-width:auto; }
        </style>
    @endonce
@endif
