<x-app-layout>
    <div style="background-color: white;">
        <div class="container sm:max-w-full py-9" x-data="{ search: '', selectedCategories: [], showCategories: false }">
            <style>
                .pdt-title-row { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
                .pdt-title-row h1 { margin-bottom: 0; }
                .pdt-title-row a.pdt-hier-btn { display: inline-flex; align-items: center; gap: 10px; padding: 8px 16px 8px 8px; border-radius: 12px; background: #fff; border: 1px solid #e2e8f0;
                    color: #1e293b; font-size: 14px; font-weight: 600; text-decoration: none; box-shadow: 0 1px 2px rgba(15,23,42,.05); transition: all .18s; }
                .pdt-title-row a.pdt-hier-btn:hover { border-color: #334155; color: #0f172a; text-decoration: none; transform: translateY(-1px); box-shadow: 0 10px 22px -12px rgba(15,23,42,.45); }
                .pdt-title-row a.pdt-hier-btn .pdt-hier-ic { width: 32px; height: 32px; border-radius: 9px; background: #334155; color: #fff; display: inline-flex; align-items: center; justify-content: center; font-size: 14px; transition: background .18s; }
                .pdt-title-row a.pdt-hier-btn:hover .pdt-hier-ic { background: #6366f1; }
                .pdt-title-row a.pdt-hier-btn small { display: block; font-size: 11px; font-weight: 400; color: #64748b; line-height: 1.2; }
            </style>
            <div class="pdt-title-row">
                <h1>{{ Lg::t('Os Modelos de Dados dos Produtos') }}</h1>
                <a href="{{ route('pdts.hierarchy') }}" class="pdt-hier-btn">
                    <span class="pdt-hier-ic"><i class="fas fa-sitemap"></i></span>
                    <span>{{ Lg::t('Explorar hierarquia') }}<small>{{ Lg::t('Ver os PDTs em árvore') }}</small></span>
                </a>
            </div>

            @if (Auth::check() && Auth::user()->isAdmin == 1)
                <div class="my-3 flex flex-wrap gap-2">
                    <a href="{{ route('admin.pdt.create') }}" class="btn btn-secondary">+ Create PDT</a>
                    <a href="{{ route('admin.previews') }}" class="btn btn-secondary">Drafts{{ $drafts->isNotEmpty() ? ' (' . $drafts->count() . ' new versions in progress)' : '' }}</a>
                    <a href="{{ route('admin') }}" class="btn btn-secondary">Admin</a>
                </div>
            @endif

            <!-- Search Bar -->
            <div class="my-4">
                <input
                    type="text"
                    placeholder="{{ Lg::t('Pesquisar PDTs...') }}"
                    x-model="search"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg" />
            </div>

            <!-- Scrollable Container -->
            <div style="height: 500px; overflow-y: auto;">
                <table class="table-auto min-w-full text-left text-sm font-light">
                    <colgroup>
                        <col style="width: 100px"> <!-- Fixed width for the image -->
                        <col style="width: 300px"> <!-- Fixed width for the name -->
                        <col style="width: 100px"> <!-- Fixed width for the versions -->
                        <col style="width: 100px"> <!-- Fixed width for category name -->
                        <col style="width: 100px"> <!-- Fixed width for action buttons -->
                        <col style="width: 100px"> <!-- Fixed width for survey button -->
                    </colgroup>
                    <thead class="sticky top-0 z-50 border-b bg-white font-medium">
                        <tr>
                            <th scope="col" class="px-6 py-4">{{ Lg::t('Imagem') }}</th>
                            <th scope="col" class="px-6 py-4">{{ Lg::t('Nome') }}</th>
                            <th scope="col" class="px-6 py-4">{{ Lg::t('Versões') }}</th>
                            <th scope="col" class="px-6 py-4">{{ Lg::t('Categorias') }}
                                <button @click="showCategories = !showCategories" class="text-blue-500 relative">
                                    <span x-text="showCategories ? '▲' : '▼'"></span>
                                </button>
                                <div x-show="showCategories" @click.away="showCategories = false" class="absolute mt-2 border p-2 rounded bg-gray-100 z-10" style="max-height: 200px; overflow-y: auto;">
                                    @foreach($categories as $category)
                                    <label class="flex items-center">
                                        <input
                                            type="checkbox"
                                            value="{{ $category->category }}"
                                            x-model="selectedCategories"
                                            class="mr-2" />
                                        {{ Lg::t($category->category) }} ({{ $category->count }})
                                    </label>
                                    @endforeach
                                </div>
                            </th>
                            <th scope="col" class="px-6 py-4"></th>
                            <th scope="col" class="px-6 py-4"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <!-- Filtering using Alpine.js -->
                        @foreach($latestPDT as $pdt)
                        <tr
                            class="border-b"
                            x-show="(search === '' || @js(mb_strtolower(Lg::f($pdt, 'pdtName') ?? '')).includes(search.toLowerCase())) && (selectedCategories.length === 0 || selectedCategories.includes(@js((string) $pdt->category)))">
                            <td class="whitespace-nowrap px-6 py-4 font-medium">
                                @if (is_file(public_path('img/' . $pdt->pdtNameEn . '.png')))
                                <img class="w-auto max-w-[100px] max-h-14" src="{{ asset('/img/' . $pdt->pdtNameEn . '.png') }}" alt="" />
                                @endif
                            </td>
                            <td class="whitespace-normal px-6 py-4 font-medium" style="max-width: 200px; overflow: hidden; text-overflow: ellipsis; white-space: normal;">
                            <a href="{{ Uri::buildLink('dt', $pdt) }}" class="text-blue-500 hover:text-blue-700">{{ Lg::f($pdt, 'pdtName') }}
                                </a>
                            </td>
                            <td class="whitespace-nowrap px-6 py-4 font-medium">
                                <div class="flex items-center">
                                    <span class="mr-1">V{{ $pdt->versionNumber }}.{{ $pdt->revisionNumber }}
                                        <br>
                                        <x-status-badge :status="$pdt->status" />
                                    </span>
                                    @php
                                    $hasOtherVersions = $allpdts->where('GUID', $pdt->GUID)->where('Id', '!=', $pdt->Id)->isNotEmpty();
                                    @endphp
                                    @if ($hasOtherVersions)
                                    <div class="relative inline-block text-left">
                                        <x-dropdown aligns="right" width="w-36">
                                            <x-slot name="trigger">
                                                <button class="inline-flex justify-center items-center rounded-md border border-gray-300 shadow-sm px-2 py-1 bg-white text-sm font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 focus:ring-offset-gray-100">
                                                    <svg class="h-4 w-4 fill-current text-gray-600" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                                        <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                                    </svg>
                                                </button>
                                            </x-slot>
                                            <x-slot name="content">
                                                @foreach($allpdts as $otherPdt)
                                                @if($otherPdt->GUID == $pdt->GUID && $otherPdt->Id != $pdt->Id)
                                                <x-dropdown-link :href="route('pdtsdownload', ['pdtID' => $otherPdt->Id])">
                                                    V{{ $otherPdt->versionNumber }}.{{ $otherPdt->revisionNumber }}
                                                    <x-status-badge :status="$otherPdt->status" />
                                                </x-dropdown-link>
                                                @endif
                                                @endforeach
                                            </x-slot>
                                        </x-dropdown>
                                    </div>
                                    @endif
                                </div>
                            </td>
                            <td class="whitespace-nowrap px-6 py-4 font-medium">{{ Lg::t($pdt->category) }}</td>
                            <td class="whitespace-nowrap px-6 py-4 font-medium my-auto ">
                                <form class="mb-3" action="{{ route('pdtsdownload', ['pdtID' => $pdt->Id]) }}">
                                    <x-button-primary-pdts type="submit" title="{{ Lg::t('Ver') }}" />
                                </form>
                                @if (Auth::check() && Auth::user()->isAdmin == 1)
                                    <div class="flex flex-col gap-1 text-xs">
                                        @if ($pdt->status == 'Preview')
                                            <a href="{{ route('admin.previews.editor', ['pdt' => $pdt->Id]) }}" class="text-blue-700 underline">Edit draft</a>
                                        @elseif ($drafts->has($pdt->GUID))
                                            <a href="{{ route('admin.previews.editor', ['pdt' => $drafts[$pdt->GUID]->Id]) }}" class="text-blue-700 underline">Continue new-version draft</a>
                                        @else
                                            <a href="{{ route('admin.pdt.newVersion', ['pdt' => $pdt->Id]) }}" class="text-blue-700 underline">Create new version</a>
                                        @endif
                                        @if ($pdt->status == 'Active')
                                            <a href="{{ route('admin.pdt.activeEdit', ['pdt' => $pdt->Id]) }}" class="text-blue-700 underline">Quick fix (no new version)</a>
                                        @endif
                                    </div>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-6 py-4 font-medium my-auto">
                                <form class="mb-3" action="{{ route('pdtssurvey', ['pdtID' => $pdt->Id]) }}">
                                    <x-secondary-button type="submit">
                                        {{ Lg::t('Revisão') }}
                                    </x-secondary-button>
                                </form>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <script>
        document.addEventListener('click', (event) => {
            const dropdown = document.querySelector('[x-data]');
            if (!dropdown.contains(event.target)) {
                dropdown.__x.$data.showCategories = false;
            }
        });
    </script>
</x-app-layout>