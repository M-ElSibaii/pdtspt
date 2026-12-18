{{-- A record's picture with upload / replace / remove controls.
     $kind    'pdt' (a productdatatemplates row) or 'property' (a propertiesdatadictionaries row)
     $record  the row (Id, GUID, name)
     $compact one-row layout for the image lists
     $img     optional precomputed EntityImageService::info()
     $notice  optional confirmation shown under the box (after a background upload)
     The forms work as plain posts (redirect back here); with JavaScript they post in the
     background and swap in the re-rendered box (see _entity-image-assets), so editor pages
     keep their unsaved edits. --}}
@php
    $isPdt = $kind === 'pdt';
    $imgSvc = app($isPdt ? \App\Services\PdtImageService::class : \App\Services\PropertyImageService::class);
    $img = $img ?? $imgSvc->info($record);
    $compact = $compact ?? false;
    $name = (string) ($isPdt ? $record->pdtNameEn : $record->nameEn);
    $routeBase = $isPdt ? 'admin.pdtImages' : 'admin.propertyImages';
    $uid = $kind . 'img-' . $record->Id;
    $notice = $notice ?? ((string) session('img_done') === $uid ? session('success') : null);
@endphp
@include('admin.partials._entity-image-assets')
<div class="pdtimg js-img-box {{ $compact ? 'is-compact' : '' }}" id="{{ $uid }}">
    <div class="pdtimg-thumb">
        @if ($img['url'])
            <a href="{{ $img['url'] }}" target="_blank" rel="noopener" title="Open full size"><img src="{{ $img['url'] }}" alt="{{ $name }}" loading="lazy"></a>
        @else
            <span class="adm-muted adm-small">No image</span>
        @endif
    </div>
    <div class="pdtimg-body">
        @unless ($compact)
            <div class="adm-small adm-muted" style="margin-bottom:6px;">
                @if ($isPdt)
                    One picture for every version of this template. Changing it does not create a new version and is visible on the public site straight away.
                @else
                    One picture for this property, in every version and every template that shows its visual representation. Changing it does not create a new version and is visible on the public site straight away.
                @endif
            </div>
        @endunless
        <div class="adm-small" style="margin-bottom:6px;">
            @if ($img['source'] === 'upload')
                <span class="adm-pill is-active">Uploaded</span>
                @if ($img['repository'])<span class="adm-muted">replaces the image in the repository</span>@endif
            @elseif ($img['source'] === 'repository')
                <span class="adm-pill is-neutral">From repository</span>
                <span class="adm-muted adm-mono">public/{{ $imgSvc->repoPath($record) }}</span>
            @elseif ($img['hidden'])
                <span class="adm-pill is-inactive">Hidden</span> <span class="adm-muted">the repository image is hidden</span>
            @else
                <span class="adm-pill is-inactive">None</span>
            @endif
        </div>

        <form method="POST" action="{{ route($routeBase . '.store', $record->Id) }}" enctype="multipart/form-data" class="pdtimg-form js-img-form">
            @csrf
            <input type="hidden" name="img_for" value="{{ $uid }}">
            @if ($compact)<input type="hidden" name="compact" value="1">@endif
            <input type="file" name="image" accept="image/png,image/jpeg,image/gif,image/webp" required class="adm-small" aria-label="Choose an image for {{ $name }}">
            <button type="submit" class="adm-btn is-sm">{{ $img['url'] ? 'Replace' : 'Upload' }}</button>
        </form>
        @if ($notice)
            <div class="adm-small js-img-msg" style="color:var(--ok, #15803d); margin-top:4px;">✓ {{ $notice }}</div>
        @endif
        @if ((string) old('img_for') === $uid)
            @error('image')<div class="adm-small" style="color:var(--bad, #b91c1c); margin-top:4px;">{{ $message }}</div>@enderror
        @endif

        <div class="adm-actions" style="margin-top:6px;">
            @if ($img['source'] === 'upload')
                <form method="POST" action="{{ route($routeBase . '.remove', $record->Id) }}" class="js-img-form"
                      data-confirm="Remove the uploaded image?{{ $img['repository'] ? ' The image from the repository will show again.' : '' }}">
                    @csrf
                    @if ($compact)<input type="hidden" name="compact" value="1">@endif
                    <button type="submit" class="adm-btn is-sm is-danger">Remove upload</button>
                </form>
                @if ($img['repository'])
                    <form method="POST" action="{{ route($routeBase . '.remove', $record->Id) }}" class="js-img-form"
                          data-confirm="Remove the upload and hide the repository image too, so no picture is shown?">
                        @csrf
                        @if ($compact)<input type="hidden" name="compact" value="1">@endif
                        <input type="hidden" name="hide_repository" value="1">
                        <button type="submit" class="adm-btn is-sm is-ghost">Remove all (no picture)</button>
                    </form>
                @endif
            @elseif ($img['source'] === 'repository')
                <form method="POST" action="{{ route($routeBase . '.remove', $record->Id) }}" class="js-img-form"
                      data-confirm="Hide this image? The file stays in the repository; you can show it again later.">
                    @csrf
                    @if ($compact)<input type="hidden" name="compact" value="1">@endif
                    <input type="hidden" name="hide_repository" value="1">
                    <button type="submit" class="adm-btn is-sm is-danger">Hide image</button>
                </form>
            @elseif ($img['hidden'])
                <form method="POST" action="{{ route($routeBase . '.unhide', $record->Id) }}" class="js-img-form">
                    @csrf
                    @if ($compact)<input type="hidden" name="compact" value="1">@endif
                    <button type="submit" class="adm-btn is-sm is-ghost">Show repository image again</button>
                </form>
            @endif
        </div>
        @unless ($compact)
            <div class="adm-small adm-muted" style="margin-top:6px;">PNG, JPG, GIF or WebP, up to 8 MB. Large pictures are scaled down to 1600&nbsp;px.</div>
        @endunless
    </div>
</div>
