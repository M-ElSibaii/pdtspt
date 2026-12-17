{{-- A template's picture with upload / replace / remove controls. Needs $pdt (a
     productdatatemplates row); $compact gives the one-row layout used in the images list.
     Each form posts back to the page it is on. --}}
@php
    $img = $img ?? app(\App\Services\PdtImageService::class)->info($pdt);
    $compact = $compact ?? false;
    $uid = 'pdtimg-' . $pdt->Id;
@endphp
<div class="pdtimg {{ $compact ? 'is-compact' : '' }}" id="{{ $uid }}">
    <div class="pdtimg-thumb">
        @if ($img['url'])
            <a href="{{ $img['url'] }}" target="_blank" rel="noopener" title="Open full size"><img src="{{ $img['url'] }}" alt="{{ $pdt->pdtNameEn }}" loading="lazy"></a>
        @else
            <span class="adm-muted adm-small">No image</span>
        @endif
    </div>
    <div class="pdtimg-body">
        @unless ($compact)
            <div class="adm-small adm-muted" style="margin-bottom:6px;">
                One picture for every version of this template. Changing it does not create a new version and is visible on the public site straight away.
            </div>
        @endunless
        <div class="adm-small" style="margin-bottom:6px;">
            @if ($img['source'] === 'upload')
                <span class="adm-pill is-active">Uploaded</span>
                @if ($img['repository'])<span class="adm-muted">replaces the image in the repository</span>@endif
            @elseif ($img['source'] === 'repository')
                <span class="adm-pill is-neutral">From repository</span>
                <span class="adm-muted adm-mono">public/img/{{ $pdt->pdtNameEn }}.png</span>
            @elseif ($img['hidden'])
                <span class="adm-pill is-inactive">Hidden</span> <span class="adm-muted">the repository image is hidden</span>
            @else
                <span class="adm-pill is-inactive">None</span>
            @endif
        </div>

        <form method="POST" action="{{ route('admin.pdtImages.store', ['pdt' => $pdt->Id]) }}" enctype="multipart/form-data" class="pdtimg-form">
            @csrf
            <input type="hidden" name="pdtimg_for" value="{{ $pdt->Id }}">
            <input type="file" name="image" accept="image/png,image/jpeg,image/gif,image/webp" required class="adm-small" aria-label="Choose an image for {{ $pdt->pdtNameEn }}">
            <button type="submit" class="adm-btn is-sm">{{ $img['url'] ? 'Replace' : 'Upload' }}</button>
        </form>
        @if ((string) session('pdtimg_done') === (string) $pdt->Id)
            <div class="adm-small" style="color:var(--ok, #15803d); margin-top:4px;">✓ {{ session('success') }}</div>
        @endif
        @if ((string) old('pdtimg_for') === (string) $pdt->Id)
            @error('image')<div class="adm-small" style="color:var(--bad, #b91c1c); margin-top:4px;">{{ $message }}</div>@enderror
        @endif

        <div class="adm-actions" style="margin-top:6px;">
            @if ($img['source'] === 'upload')
                <form method="POST" action="{{ route('admin.pdtImages.remove', ['pdt' => $pdt->Id]) }}"
                      onsubmit="return confirm('Remove the uploaded image?{{ $img['repository'] ? ' The image from the repository will show again.' : '' }}');">
                    @csrf
                    <button type="submit" class="adm-btn is-sm is-danger">Remove upload</button>
                </form>
                @if ($img['repository'])
                    <form method="POST" action="{{ route('admin.pdtImages.remove', ['pdt' => $pdt->Id]) }}"
                          onsubmit="return confirm('Remove the upload and hide the repository image too, so the template shows no picture?');">
                        @csrf
                        <input type="hidden" name="hide_repository" value="1">
                        <button type="submit" class="adm-btn is-sm is-ghost">Remove all (no picture)</button>
                    </form>
                @endif
            @elseif ($img['source'] === 'repository')
                <form method="POST" action="{{ route('admin.pdtImages.remove', ['pdt' => $pdt->Id]) }}"
                      onsubmit="return confirm('Hide this image? The file stays in the repository; you can show it again later.');">
                    @csrf
                    <input type="hidden" name="hide_repository" value="1">
                    <button type="submit" class="adm-btn is-sm is-danger">Hide image</button>
                </form>
            @elseif ($img['hidden'])
                <form method="POST" action="{{ route('admin.pdtImages.unhide', ['pdt' => $pdt->Id]) }}">
                    @csrf
                    <button type="submit" class="adm-btn is-sm is-ghost">Show repository image again</button>
                </form>
            @endif
        </div>
        @unless ($compact)
            <div class="adm-small adm-muted" style="margin-top:6px;">PNG, JPG, GIF or WebP, up to 8 MB. Large pictures are scaled down to 1600&nbsp;px.</div>
        @endunless
    </div>
</div>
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
    </style>
@endonce
