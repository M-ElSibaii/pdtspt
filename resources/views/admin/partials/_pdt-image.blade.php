{{-- A template's picture box. Needs $pdt; optional $img, $compact. See _entity-image. --}}
@include('admin.partials._entity-image', ['kind' => 'pdt', 'record' => $pdt, 'img' => $img ?? null, 'compact' => $compact ?? false])
