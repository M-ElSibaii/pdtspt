<x-app-layout>
    @php
    $isPt = app()->getLocale() === 'pt';
        // A property's bSDD link, if its relationToOtherDataDictionaries names one.
        $bsddLink = function ($property) {
            if (is_null($property->relationToOtherDataDictionaries)) return null;
            foreach (explode('),(', trim($property->relationToOtherDataDictionaries, '()')) as $relation) {
                $parts = explode(', ', $relation);
                if (isset($parts[1]) && trim($parts[1]) === 'bsdd.buildingsmart.org') {
                    return trim($parts[0]);
                }
            }
            return null;
        };
        $pdtName = Lg::f($pdt, 'pdtName');
        $fileStem = $pdtName . '_V' . $pdt->versionNumber . '.' . $pdt->revisionNumber;
    @endphp
    <div style="background-color: white;">
        <div class="container sm:max-w-full py-4">
            <h3>{{ Lg::t('Modelo de Dados do Produto baseado na EN ISO 23387') }}</h3>
            <div>
                <div class="flex flex-row flex-wrap" style="column-gap:12px;">
                    <div class="grow block py-2">
                        <div class="flex-none inline">
                            <h1 class="flex-none inline"><a href="{{ Uri::buildLink('dt', $pdt) }}">{{ $pdtName }}</a></h1>
                            <p class="flex-none inline"> - V{{ $pdt->versionNumber }}.{{ $pdt->revisionNumber }}</p>
                            <x-status-badge :status="$pdt->status" />
                        </div>
                    </div>
                    <div class="flex flex-row flex-wrap gap-2 py-2">
                        <x-secondary-button id="json" class="btn">
                            <i class="fa fa-download"></i>&nbsp;JSON
                        </x-secondary-button>
                        <x-secondary-button id="xml" class="btn">
                            <i class="fa fa-download"></i>&nbsp;XML
                        </x-secondary-button>
                        <x-secondary-button id="csv" class="btn">
                            <i class="fa fa-download"></i>&nbsp;CSV/XLS
                        </x-secondary-button>
                    </div>
                </div>
                <p class="text-end" style="font-size:0.8rem; color:#475569; margin:0 0 6px;">{{ Lg::t('As transferências (XLSX, XML, JSON) e a API incluem sempre todas as propriedades, qualquer que seja o filtro.') }}</p>
                <x-origin-filter :filter="$originFilter">
                <div class="overflow-auto" style="overflow-y: auto; max-height: calc(100vh - 300px); border: #cbd5e1 1px Solid;">
                    <table class="table-auto" id="tblpdts" cellpadding="0" cellspacing="0">
                        <thead class="sticky top-0 z-50">
                            <tr>
                                <th>{{ Lg::t('Propriedade') }}</th>
                                <th>{{ Lg::t('Unidade') }}</th>
                                <th>{{ Lg::t('Descrição') }}</th>
                                <th>{{ Lg::t('Documento de referência') }}</th>
                            </tr>
                        </thead>
                        @foreach($sorted_combined_groups as $group)
                        @php $headingOrigins = collect($group)->map(fn($g) => $originFilter['groupOrigin'][$g->Id] ?? 'own')->unique()->implode(' '); @endphp
                        <tbody data-origins="{{ $headingOrigins }}">
                            <tr>
                                <td class="text-left content-start bg-slate-300 p-3" colspan="5">
                                    <input class="text-left expand" type="checkbox" name="{{ $group[0]->gopNamePt }}" id="{{ $group[0]->gopNamePt }}" data-toggle="toggle">
                                    <label class="my-auto text-left cursor-pointer" for="{{ $group[0]->gopNamePt }}">{{ Lg::t('Grupo de propriedades') }} -
                                        <a href="{{ Uri::buildLink('gop', $group[0]) }}">
                                            {{ Lg::f($group[0], 'gopName') }}
                                        </a>
                                    </label>
                                </td>
                            </tr>
                        </tbody>

                        <tbody class="hide" data-origins="{{ $headingOrigins }}">
                            @foreach($group as $propertyGroup)
                            @foreach($joined_properties as $property)
                            @if($property->gopID == $propertyGroup->Id)
                            @php
                                $bsdd = $bsddLink($property);
                                $referenceDoc = $referenceDocument->where('GUID', $property->referenceDocumentGUID)->first();
                            @endphp
                            <!-- Row colour-coded by inheritance source (IsSubtypeOf chain); see legend under the table -->
                            <tr data-origin="{{ $originFilter['groupOrigin'][$property->gopID] ?? 'own' }}" @if($property->is_inherited && isset($sourceColors[$property->inherited_from])) style="background-color: {{ $sourceColors[$property->inherited_from] }};" @endif>
                                <td class="p-1.5 property-td">
                                    @if($bsdd)
                                        {{-- A property mapped into bSDD is shown under BOTH names, since bSDD
                                             and IFC know it by its English one. Order is the same in either
                                             language: English name, the bSDD link, then the Portuguese name. --}}
                                       <a href="{{ Uri::buildLink('classprop', $property) }}">{{ $property->nameEn }}</a>
    <a href="{{ $bsdd }}" target="_blank" title="buildingSMART Data Dictionary">
        <img src="{{ asset('img/IFCBSDD.png') }}" alt="IFC Logo" style="width:40px; height:auto; margin-left:10px;">
    </a>
    @if($isPt)
        <a href="{{ Uri::buildLink('classprop', $property) }}">{{ $property->namePt }}</a>
    @endif
@else
    <a href="{{ Uri::buildLink('classprop', $property) }}">{{ Lg::f($property, 'name') }}</a>
@endif
                                    @if($property->status == 'InActive')
                                        <span class="status-tag status-tag-inactive">{{ Lg::t('Inativa') }}</span>
                                    @endif
                                </td>
                                <td class="p-1.5"><x-reference-link type="unit" :value="$property->units" placeholder="Sem unidade" /></td>
                                <td class="p-1.5">
                                    <div class="flex flex-col">
                                        <p><span style="color: darkgrey;"> {{ Lg::fSc($property, 'name') }}:</span><br>{{ Lg::f($property, 'description') }}</p>
                                        @if(strtoupper((string) $property->visualRepresentation) === "TRUE" && ($propImg = app(\App\Services\PropertyImageService::class)->url($property)))
                                        <div class="col-sm">
                                            <img src="{{ $propImg }}" alt='{{$property->nameEn}}' class="property-image" loading="lazy">
                                        </div>
                                        @endif
                                    </div>
                                </td>
                                <td class="p-1.5">
                                    @if (!$referenceDoc || $referenceDoc->rdName == 'n/a' || !$referenceDoc->rdName)
                                        <a>n/a</a>
                                    @else
                                        <a href="{{ Uri::buildLink('doc', $referenceDoc) }}">
                                            <p title="{{ $referenceDoc->title }}">{{ $referenceDoc->rdName }}</p>
                                        </a>
                                    @endif
                                </td>
                            </tr>
                            @endif
                            @endforeach
                            @endforeach
                        </tbody>
                        @endforeach
                    </table>
                </div>
                </x-origin-filter>
                @if(!empty($inheritedFrom))
                <div style="padding-top: 8px; font-size: 0.85rem;">
                    <strong>{{ Lg::t('Código de cores — origem das propriedades (relação IsSubtypeOf):') }}</strong>
                    <div style="display:flex; flex-wrap:wrap; gap:14px; margin-top:6px; align-items:center;">
                        <span><span style="display:inline-block; width:16px; height:16px; border:1px solid #cbd5e1; background:#ffffff; vertical-align:middle; margin-right:4px;"></span>{{ Lg::t('Próprio (deste modelo)') }}</span>
                        @foreach($inheritedFrom as $src)
                        <span><span style="display:inline-block; width:16px; height:16px; border:1px solid #cbd5e1; background:{{ $sourceColors[$src] }}; vertical-align:middle; margin-right:4px;"></span>{{ Lg::t('Herdado de: :source', ['source' => $inheritedFromLabels[$src] ?? $src]) }}</span>
                        @endforeach
                    </div>
                </div>
                @else
                <h6 style="padding-top: 5px">{{ Lg::t('Nota: Este modelo de dados não herda propriedades de supertipos.') }}</h6>
                @endif

                <div class="my-6 text-end">
                    <a href="{{ route('dashboard') }}">
                        <x-secondary-button id="backButton" type="button">
                            {{ Lg::t('Anterior') }}
                        </x-secondary-button>
                    </a>
                </div>
            </div>
        </div>

        {{-- Flat table behind the CSV/XLS download — same language as the page. --}}
       <table hidden id="tblpdtsh">
    <tr>
        <th>{{ Lg::t('Grupo de propriedades') }} (EN)</th>
        <th>{{ Lg::t('Grupo de propriedades') }} (PT)</th>
        <th>Name (EN)</th>
        <th>Nome (PT)</th>
        <th>{{ Lg::t('Unidade') }}</th>
        <th>Description (EN)</th>
        <th>Descrição (PT)</th>
        <th>{{ Lg::t('Documento de referência') }}</th>
        <th>{{ Lg::t('Origem') }}</th>
        <th>URI</th>
        <th>bSDD URI</th>
    </tr>
    @foreach($sorted_combined_groups as $group)
    @foreach($group as $propertyGroup)
    @foreach($joined_properties as $property)
    @if($property->gopID == $propertyGroup->Id)
        @php $referenceDoc = $referenceDocument->where('GUID', $property->referenceDocumentGUID)->first(); @endphp
        <tr>
            <td>{{ $propertyGroup->gopNameEn }}</td>
            <td>{{ $propertyGroup->gopNamePt }}</td>
            <td>{{ $property->nameEn }}</td>
            <td>{{ $property->namePt }}</td>
            <td>{{ $property->units }}</td>
            <td>{{ $property->descriptionEn }}</td>
            <td>{{ $property->descriptionPt }}</td>
            <td>{{ $referenceDoc ? $referenceDoc->rdName : 'n/a' }}</td>
            <td>{{ $property->is_inherited ? Lg::t('Herdado de: :source', ['source' => $inheritedFromLabels[$property->inherited_from] ?? $property->inherited_from]) : Lg::t('Próprio') }}</td>
            <td>{{ Uri::build('classprop', $property) }}</td>
            <td>{{ $bsddLink($property) }}</td>
        </tr>
    @endif
    @endforeach
    @endforeach
    @endforeach
</table>

        <script src="https://code.jquery.com/jquery-3.3.1.slim.min.js" integrity="sha384-q8i/X+965DzO0rT7abK41JStQIAqVgRVzpbzo5smXKp4YfRvH+8abtTE1Pi6jizo" crossorigin="anonymous"></script>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/1.4.1/jspdf.min.js"></script>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.6/jspdf.plugin.autotable.min.js"></script>
        <script src="https://rawcdn.githack.com/FuriosoJack/TableHTMLExport/v2.0.0/src/tableHTMLExport.js"></script>

        <script>
            $(document).ready(function() {
                $('[data-toggle="toggle"]').change(function() {
                    $(this).parents().next('.hide').toggle();
                });
            });

            // Server-side EN ISO 23387 export. Both languages are always in the file;
            // only the file name follows the page language.
            function downloadExport(url, extension, errorPrefix) {
                const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                fetch(url, { method: 'POST', headers: { 'X-CSRF-TOKEN': token } })
                    .then(response => {
                        if (!response.ok) throw new Error('Download failed');
                        return response.blob();
                    })
                    .then(blob => {
                        const link = document.createElement('a');
                        link.href = URL.createObjectURL(blob);
                        link.download = @json($fileStem) + '.' + extension;
                        link.click();
                    })
                    .catch(error => alert(errorPrefix + error.message));
            }

            $("#json").on("click", function() {
                downloadExport(@json(route('pdt.export.json', $pdt->Id)), 'json', @json(Lg::t('Erro ao descarregar JSON: ')));
            });

            $("#xml").on("click", function() {
                downloadExport(@json(route('pdt.export.xml', $pdt->Id)), 'xml', @json(Lg::t('Erro ao descarregar XML: ')));
            });

            $("#csv").on("click", function() {
                $("#tblpdtsh").tableHTMLExport({
                    type: "csv",
                    filename: @json($pdtName . ' data template V' . $pdt->versionNumber . '.' . $pdt->revisionNumber . '.csv')
                });
            });
        </script>
</x-app-layout>
