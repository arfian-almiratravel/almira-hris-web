@props([
    'columns' => [],
    'rows' => [],
    'caption' => null,
    'label' => null,
    'loading' => false,
    'error' => null,
    'retryAction' => null,
    'retryHref' => null,
    'emptyTitle' => 'Tidak ada data',
    'emptyDescription' => null,
    'emptyActionLabel' => null,
    'emptyActionHref' => null,
    'pagination' => null,
])

@php
    $tableLabel = $label ?? $caption ?? 'Tabel data';
    $isEmpty = ! $loading && ! $error && count($rows) === 0;
    $hasActions = collect($rows)->contains(fn ($row) => ! empty($row['actions']));

    // Sorting is a server-side GET navigation: read the active sort from the
    // current query string so every link keeps filters/search/sort/per_page.
    $currentSort = request()->query('sort');
    $currentSort = is_string($currentSort) && $currentSort !== '' ? $currentSort : null;
    $rawDirection = request()->query('direction');
    $currentDirection = is_string($rawDirection) && strtolower($rawDirection) === 'desc' ? 'desc' : 'asc';
@endphp

<div {{ $attributes->merge(['class' => 'card card-flush']) }}>
    @if ($error)
        <div class="p-4">
            <x-error-state
                title="Gagal memuat data"
                :description="$error"
                :retry-href="$retryHref"
                :retry-action="$retryAction"
            />
        </div>
    @elseif ($loading)
        <div class="p-0" aria-busy="true">
            <div class="table-scroll">
                <table class="data-table">
                    <caption class="sr-only">{{ $tableLabel }} sedang memuat</caption>
                    <thead>
                        <tr>
                            @foreach ($columns as $column)
                                <th scope="col" class="{{ ($column['numeric'] ?? false) ? 'cell-numeric' : '' }}">
                                    {{ $column['label'] ?? ucfirst($column['key'] ?? '') }}
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @for ($i = 0; $i < 4; $i++)
                            <tr>
                                @foreach ($columns as $column)
                                    <td class="{{ ($column['numeric'] ?? false) ? 'cell-numeric' : '' }}">
                                        <span class="skeleton" style="width: {{ [70, 50, 85, 60][$loop->index % 4] }}%"></span>
                                    </td>
                                @endforeach
                            </tr>
                        @endfor
                    </tbody>
                </table>
            </div>
            <p class="sr-only" role="status">Memuat data tabel.</p>
        </div>
    @elseif ($isEmpty)
        <x-empty-state
            :title="$emptyTitle"
            :description="$emptyDescription"
            :action-label="$emptyActionLabel"
            :action-href="$emptyActionHref"
            live
        />
    @else
        <div class="table-scroll" role="region" aria-label="{{ $tableLabel }}" tabindex="0">
            <table class="data-table">
                <caption class="sr-only">{{ $tableLabel }}</caption>
                <thead>
                    <tr>
                        @foreach ($columns as $column)
                            @php
                                $sortKey = $column['sort_key'] ?? $column['key'] ?? null;
                                $isSortable = ! empty($column['sortable']) && is_string($sortKey) && $sortKey !== '';
                                $isCurrentSort = $isSortable && $currentSort !== null && $currentSort === $sortKey;
                                $sorted = $isCurrentSort
                                    ? $currentDirection
                                    : (in_array($column['sorted'] ?? null, ['asc', 'desc'], true) ? $column['sorted'] : null);
                                $nextDirection = $sorted === 'asc' ? 'desc' : 'asc';
                                $alignClass = ($column['numeric'] ?? false) ? 'cell-numeric' : '';
                            @endphp
                            <th
                                scope="col"
                                class="{{ $alignClass }}"
                                @if ($sorted) aria-sort="{{ $sorted === 'desc' ? 'descending' : 'ascending' }}" @endif
                            >
                                @if ($isSortable)
                                    <a
                                        href="{{ request()->fullUrlWithQuery(['sort' => $sortKey, 'direction' => $nextDirection, 'page' => 1]) }}"
                                        class="sort-button"
                                    >
                                        <span>{{ $column['label'] ?? ucfirst($column['key'] ?? '') }}</span>
                                        <x-icon :name="$sorted === 'desc' ? 'arrow-down' : 'arrow-up'" :size="13" />
                                        <span class="sr-only">
                                            @if ($sorted)
                                                (saat ini {{ $sorted === 'desc' ? 'menurun' : 'menaik' }}; klik untuk mengurutkan {{ $nextDirection === 'desc' ? 'menurun' : 'menaik' }})
                                            @else
                                                (belum diurutkan; klik untuk mengurutkan menaik)
                                            @endif
                                        </span>
                                    </a>
                                @else
                                    {{ $column['label'] ?? ucfirst($column['key'] ?? '') }}
                                @endif
                            </th>
                        @endforeach
                        @if ($hasActions)
                            <th scope="col" class="cell-actions">Aksi</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        @php $rowActions = $row['actions'] ?? []; @endphp
                        <tr @if (! empty($row['id'])) data-row-id="{{ $row['id'] }}" @endif>
                            @foreach ($columns as $column)
                                @php
                                    $value = $row['cells'][$column['key']] ?? null;
                                    $alignClass = ($column['numeric'] ?? false) ? 'cell-numeric' : '';
                                @endphp
                                @if ($loop->first)
                                    <th scope="row" class="{{ $alignClass }}">
                                        @include('components.partials.table-cell', ['value' => $value])
                                    </th>
                                @else
                                    <td class="{{ $alignClass }}">
                                        @include('components.partials.table-cell', ['value' => $value])
                                    </td>
                                @endif
                            @endforeach

                            @if (! empty($rowActions))
                                <td class="cell-actions">
                                    <span class="inline-flex flex-wrap items-center justify-end gap-1">
                                        @foreach ($rowActions as $action)
                                            @if (! empty($action['href']))
                                                <a href="{{ $action['href'] }}" class="btn btn-ghost btn-sm">
                                                    @if (! empty($action['icon']))
                                                        <x-icon :name="$action['icon']" :size="15" />
                                                    @endif
                                                    {{ $action['label'] ?? 'Buka' }}
                                                    @if (! empty($action['srSuffix']))
                                                        <span class="sr-only">{{ $action['srSuffix'] }}</span>
                                                    @endif
                                                </a>
                                            @else
                                                <button
                                                    type="button"
                                                    class="btn btn-ghost btn-sm"
                                                    data-demo-action="{{ $action['label'] ?? 'Aksi' }}"
                                                >
                                                    @if (! empty($action['icon']))
                                                        <x-icon :name="$action['icon']" :size="15" />
                                                    @endif
                                                    {{ $action['label'] ?? 'Aksi' }}
                                                </button>
                                            @endif
                                        @endforeach
                                    </span>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($pagination)
            @php
                $page = (int) ($pagination['page'] ?? 1);
                $pages = (int) ($pagination['pages'] ?? 1);
                $from = $pagination['from'] ?? null;
                $to = $pagination['to'] ?? null;
                $total = $pagination['total'] ?? null;
            @endphp
            <nav class="pagination" aria-label="Navigasi halaman tabel">
                <p class="m-0">
                    @if ($from !== null && $to !== null && $total !== null)
                        Menampilkan <span class="font-semibold tabular">{{ $from }}–{{ $to }}</span> dari
                        <span class="font-semibold tabular">{{ $total }}</span> data
                    @else
                        Halaman <span class="tabular">{{ $page }}</span> dari <span class="tabular">{{ $pages }}</span>
                    @endif
                </p>
                <div class="pagination-pages">
                    @if ($page > 1)
                        <a class="page-link" href="{{ request()->fullUrlWithQuery(['page' => $page - 1]) }}" rel="prev" aria-label="Halaman sebelumnya">
                            <x-icon name="chevron-left" :size="15" />
                        </a>
                    @else
                        <span class="page-link" aria-disabled="true" aria-label="Halaman sebelumnya (tidak tersedia)">
                            <x-icon name="chevron-left" :size="15" />
                        </span>
                    @endif

                    @for ($i = 1; $i <= $pages; $i++)
                        @if ($i === $page)
                            <span class="page-link" aria-current="page">{{ $i }}</span>
                        @else
                            <a class="page-link" href="{{ request()->fullUrlWithQuery(['page' => $i]) }}" aria-label="Halaman {{ $i }}">{{ $i }}</a>
                        @endif
                    @endfor

                    @if ($page < $pages)
                        <a class="page-link" href="{{ request()->fullUrlWithQuery(['page' => $page + 1]) }}" rel="next" aria-label="Halaman berikutnya">
                            <x-icon name="chevron-right" :size="15" />
                        </a>
                    @else
                        <span class="page-link" aria-disabled="true" aria-label="Halaman berikutnya (tidak tersedia)">
                            <x-icon name="chevron-right" :size="15" />
                        </span>
                    @endif
                </div>
            </nav>
        @endif
    @endif
</div>
