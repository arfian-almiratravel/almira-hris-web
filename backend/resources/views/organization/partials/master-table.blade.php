@php
    $master = $master ?? ['key' => '', 'label' => 'Master'];
    $table = $table ?? [];
    $can = $can ?? [];
    $columns = $table['columns'] ?? [];
    $rows = $table['rows'] ?? [];
    $pagination = $table['pagination'] ?? null;
    $loading = (bool) ($table['loading'] ?? false);
    $error = $table['error'] ?? null;
    $errorMessage = is_array($error) ? ($error['message'] ?? 'Gagal memuat data.') : ($error ?: null);
    $retryHref = is_array($error) ? ($error['retryHref'] ?? null) : null;
    $empty = is_array($table['empty'] ?? null) ? $table['empty'] : null;
    $filterFields = $filterFields ?? [];
    $filterOptions = $filterOptions ?? [];
    $filtersAction = $filtersAction ?? null;
    $listHref = url('/organization/' . ($master['key'] ?? ''));
@endphp

<section class="flex flex-col gap-4" aria-labelledby="master-table-heading">
    <div class="flex flex-wrap items-start justify-between gap-2">
        <div>
            <h2 id="master-table-heading" class="text-[1rem] font-semibold">{{ $master['label'] ?? 'Master' }}</h2>
            <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                Data master tenant aktif. Aksi baris hanya tautan GET; arsip lewat formulir di halaman edit.
            </p>
        </div>
        @if ($can['manage'] ?? false)
            <a href="{{ url('/organization/' . ($master['key'] ?? '') . '/create') }}" class="btn btn-primary btn-sm">
                <x-icon name="plus" :size="16" />
                Tambah {{ strtolower($master['label'] ?? 'master') }}
            </a>
        @endif
    </div>

    @if (! empty($filterFields))
        <x-filter-bar
            :fields="$filterFields"
            :action="$filtersAction"
            :reset-href="$listHref"
        />
    @endif

    <x-data-table
        :columns="$columns"
        :rows="$rows"
        :pagination="$pagination"
        :loading="$loading"
        :error="$errorMessage"
        :retry-href="$retryHref"
        :empty-title="$empty['title'] ?? 'Belum ada data'"
        :empty-description="$empty['description'] ?? null"
        :empty-action-label="$empty['actionLabel'] ?? null"
        :empty-action-href="$empty['actionHref'] ?? null"
        :label="($master['label'] ?? 'Master') . ' — tabel master'"
    />

    @if (! empty($filterOptions))
        <p class="text-[0.75rem] text-[var(--text-secondary)]">
            Filter server-side. Nilai tidak dikenal akan ditolak, bukan diabaikan.
        </p>
    @endif
</section>
