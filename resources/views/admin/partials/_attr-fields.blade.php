{{--
  Schema-driven attribute form for one element.
  Expects:
    $fields  - SchemaAttributeService::describe($table) descriptors
    $values  - associative current values (or [])
    $prefix  - form field-name prefix (inputs are name="{prefix}[{field}]")
    $idAttr  - optional html id prefix (defaults to $prefix)
  System/lineage fields are shown read-only (auto-managed). Mandatory fields are marked *
  and carry the js-mandatory class for inline blocking. Primary (name/description/
  definition) show outside the expander; everything else is collapsed.
--}}
@php
    $values = $values ?? [];
    $idAttr = $idAttr ?? $prefix;
    $enums  = $enums ?? [];   // optional [fieldName => [allowed values]] (e.g. bSDD dataType/units)
    // $editableOverride: null = default (system fields locked, rest editable). An array =
    // ONLY those field names are editable; everything else is shown read-only (Mode 2).
    $editableOverride = $editableOverride ?? null;
    // $lockedFields: field names shown read-only on top of the system fields (e.g. the
    // object type of a new-version draft, which keeps its template's object type).
    $lockedFields = $lockedFields ?? [];
    $primary = collect($fields)->filter(fn($f) => $f['primary'] && !$f['system']);
    $rest    = collect($fields)->reject(fn($f) => $f['primary'] && !$f['system']);

    if (!function_exists('_peField')) {
        /** Render one schema field as an input/select/textarea (locked => read-only). */
        function _peField(array $f, string $prefix, string $idAttr, array $values, array $enums = [], ?array $editableOverride = null, array $lockedFields = []): string
        {
            $name = $f['name'];
            $val = $values[$name] ?? '';
            $inputName = $prefix . '[' . $name . ']';
            $id = $idAttr . '_' . $name;

            // physicalQuantity & dimension are AUTO-DERIVED from the selected unit and must
            // never be user-editable (ISO 23387 reference layer). Render read-only but still
            // collectable/submittable (readonly, NOT disabled; keeps js-attr) so the value the
            // autofill script writes is persisted. See _units-autofill.
            if ($name === 'physicalQuantity' || $name === 'dimension') {
                $autoCls = ($name === 'physicalQuantity' ? 'js-auto-pq' : 'js-auto-dim')
                    . ' js-attr w-full border rounded p-2 text-sm bg-gray-100 text-gray-600';
                return '<input type="text" class="' . $autoCls . '" id="' . e($id) . '" name="' . e($inputName)
                    . '" data-field="' . e($name) . '" data-original="' . e($val) . '" value="' . e($val)
                    . '" readonly title="Auto-filled from the selected unit (not editable)" '
                    . 'placeholder="' . ($name === 'physicalQuantity' ? 'set from unit' : 'set from unit (if any)') . '">';
            }

            // Locked = system field, or (in override mode) not on the allow-list.
            $locked = $f['system'] || ($editableOverride !== null && !in_array($name, $editableOverride, true))
                || in_array($name, $lockedFields, true);
            if ($locked) {
                $ph = $f['system'] ? 'auto-managed' : 'read-only';
                $shown = match (true) {
                    $f['inputKind'] === 'category' && $val !== '' => \App\Support\PdtCategory::display($val),
                    $name === 'constructionObjectGUID' => \App\Services\ConObjs::label($val) ?? $val,
                    default => $val,
                };
                return '<input class="w-full border rounded p-2 text-sm bg-gray-100 text-gray-500" value="'
                    . e($shown) . '" placeholder="' . $ph . '" readonly disabled>';
            }

            $req = $f['mandatory'] ? 'required' : '';
            // js-attr: collectable by the editor's AJAX (data-field); js-mandatory: blocking.
            // data-original: current value, so staged editors (Mode 4) can diff client-side.
            $cls = 'js-attr ' . ($f['mandatory'] ? 'js-mandatory ' : '') . 'w-full border rounded p-2 text-sm';
            $common = 'class="' . $cls . '" id="' . e($id) . '" name="' . e($inputName)
                . '" data-field="' . e($name) . '" data-original="' . e($val) . '" ' . $req;

            // Shared SEARCHABLE lookup for referenceDocumentGUID and constructionObjectGUID.
            // A text input (type-to-filter via datalist) shows the label; a hidden .js-attr
            // carries the GUID. min-width:0 keeps the flex row from overflowing the screen.
            // Ref-doc gets an inline "+ new"; construction object is select-only.
            if ($name === 'referenceDocumentGUID' || $name === 'constructionObjectGUID') {
                $isRef = $name === 'referenceDocumentGUID';
                $opts = $isRef ? \App\Services\RefDocs::all() : \App\Services\ConObjs::all();
                // One shared list per page (see AttrDatalists), not one per field.
                $listId = $isRef ? \App\Support\AttrDatalists::REFDOCS : \App\Support\AttrDatalists::CONOBJS;
                $curLabel = '';
                foreach ($opts as $o) {
                    if ((string) $o->GUID === (string) $val) { $curLabel = $o->label; break; }
                }
                if ($curLabel === '' && !$isRef) { $curLabel = (string) \App\Services\ConObjs::label($val); }
                if ($curLabel === '' && $val !== '' && $val !== 'n/a') { $curLabel = $val; }
                $dl = \App\Support\AttrDatalists::lookup($isRef);
                $search = '<input type="text" class="js-lookup-search w-full border rounded p-2 text-sm" list="' . e($listId)
                    . '" data-for="' . e($id) . '" value="' . e($curLabel) . '" placeholder="type to search…" autocomplete="off" style="min-width:0">';
                $hidden = '<input type="hidden" class="js-attr" id="' . e($id) . '" name="' . e($inputName)
                    . '" data-field="' . e($name) . '" data-original="' . e($val) . '" value="' . e($val) . '">';
                $newBtn = $isRef ? '<button type="button" class="btn btn-secondary js-refdoc-new" title="Add a new reference document">+</button>' : '';
                return '<div class="flex items-center gap-1" style="min-width:0">' . $search . $hidden . $newBtn . '</div>' . $dl;
            }

            // Controlled bSDD vocabulary override (independent of the DB column type).
            if (isset($enums[$name])) {
                $opts = $enums[$name];
                if (count($opts) > 20) {
                    // Big list (units ~600): type-to-filter via a shared native datalist.
                    $listId = \App\Support\AttrDatalists::enumId($name);
                    $dl = \App\Support\AttrDatalists::enum($name, $opts);
                    return '<input type="text" list="' . e($listId) . '" ' . $common
                        . ' value="' . e($val) . '" placeholder="type to filter…">' . $dl;
                }
                $html = '<select ' . $common . '>';
                $html .= $f['mandatory'] ? '' : '<option value=""></option>';
                foreach ($opts as $o) {
                    $sel = ((string) $val === (string) $o) ? 'selected' : '';
                    $html .= '<option value="' . e($o) . '" ' . $sel . '>' . e($o) . '</option>';
                }
                return $html . '</select>';
            }

            switch ($f['inputKind']) {
                case 'category':
                    // PDT category: "code – label" in the page language, grouped
                    // 00 / 01-36 CPR / 37-40 platform. Blank means General (00).
                    $cur = (string) ($val === '' || $val === null ? \App\Support\PdtCategory::DEFAULT : $val);
                    $html = '<select ' . $common . '>';
                    if (!\App\Support\PdtCategory::isValid($cur)) {
                        $html .= '<option value="' . e($cur) . '" selected>' . e($cur) . ' (not a valid category)</option>';
                    }
                    foreach (\App\Support\PdtCategory::groupedOptions() as $group => $opts) {
                        $html .= '<optgroup label="' . e($group) . '">';
                        foreach ($opts as $code => $text) {
                            $sel = $cur === (string) $code ? ' selected' : '';
                            $html .= '<option value="' . e($code) . '"' . $sel . '>' . e($text) . '</option>';
                        }
                        $html .= '</optgroup>';
                    }
                    return $html . '</select>';
                case 'select':
                    $opts = $f['mandatory'] ? '' : '<option value=""></option>';
                    foreach (($f['enum'] ?? []) as $o) {
                        $sel = ((string) $val === (string) $o) ? 'selected' : '';
                        $opts .= '<option value="' . e($o) . '" ' . $sel . '>' . e($o) . '</option>';
                    }
                    return '<select ' . $common . '>' . $opts . '</select>';
                case 'textarea':
                    return '<textarea ' . $common . ' rows="2">' . e($val) . '</textarea>';
                case 'int':
                    return '<input type="number" ' . $common . ' value="' . e($val) . '">';
                case 'date':
                    return '<input type="date" ' . $common . ' value="' . e($val) . '">';
                default:
                    return '<input type="text" ' . $common . ' value="' . e($val) . '">';
            }
        }
    }
@endphp

<div class="grid grid-cols-1 md:grid-cols-2 gap-3">
    @foreach ($primary as $f)
        <div class="{{ $f['inputKind'] === 'textarea' ? 'md:col-span-2' : '' }}">
            <label class="block text-xs font-semibold mb-1">
                {{ $f['label'] }}@if($f['mandatory']) <span class="text-red-600">*</span>@endif
            </label>
            {!! _peField($f, $prefix, $idAttr, $values, $enums, $editableOverride, $lockedFields) !!}
        </div>
    @endforeach
</div>

<details class="mt-3">
    <summary class="cursor-pointer text-xs font-semibold text-gray-700">All attributes ({{ $rest->count() }}) — expand</summary>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mt-2">
        @foreach ($rest as $f)
            <div class="{{ $f['inputKind'] === 'textarea' ? 'md:col-span-2' : '' }}">
                <label class="block text-xs mb-1">
                    {{ $f['label'] }}@if($f['mandatory']) <span class="text-red-600">*</span>@endif
                    @if($f['system'])<span class="text-xs text-gray-400">(auto)</span>@endif
                </label>
                {!! _peField($f, $prefix, $idAttr, $values, $enums, $editableOverride, $lockedFields) !!}
            </div>
        @endforeach
    </div>
</details>
