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
    $masterKey = (string) ($master['key'] ?? '');
    $listHref = $listHref ?? ($masterKey !== ''
        ? route('organization.masters.index', ['master' => $masterKey])
        : url('/organization'));
    $createHref = $masterKey !== ''
        ? route('organization.masters.create', ['master' => $masterKey])
        : url('/organization');

    // The domain service returns flat master rows; the shared DataTable renders
    // `cells` keyed by column. Normalise here so the partial is the only bridge
    // between the two shapes (views never query).
    $tableRows = [];

    foreach ($rows as $row) {
        if (! is_array($row)) {
            continue;
        }

        if (isset($row['cells']) && is_array($row['cells'])) {
            $tableRows[] = $row;
            continue;
        }

        $cells = [];

        foreach ($columns as $column) {
            $key = $column['key'] ?? null;

            if (! is_string($key)) {
                continue;
            }

            $value = $row[$key] ?? null;

            switch ($key) {
                case 'code':
                    $cells[$key] = ['text' => $value !== null ? (string) $value : '—'];
                    break;
                case 'name':
                    $cells[$key] = ['text' => $value !== null ? (string) $value : '—'];
                    break;
                case 'type':
                    $cells[$key] = ['text' => $value !== null && $value !== '' ? ucfirst((string) $value) : '—'];
                    break;
                case 'parent':
                    $cells[$key] = ['text' => is_array($value) ? ($value['name'] ?? '—') : '—'];
                    break;
                case 'rank':
                    $cells[$key] = ['text' => $value !== null && $value !== '' ? (string) $value : '—'];
                    break;
                case 'usage':
                    $cells[$key] = ['text' => (string) (int) ($row['usage_count'] ?? 0)];
                    break;
                case 'status':
                    $archived = ! empty($row['archived_at']);
                    $cells[$key] = [
                        'badge' => [
                            'status' => $archived ? 'neutral' : 'success',
                            'label' => $archived ? 'Diarsipkan' : 'Aktif',
                        ],
                    ];
                    break;
                default:
                    $cells[$key] = ['text' => $value !== null ? (string) $value : '—'];
            }
        }

        $tableRows[] = [
            'id' => $row['id'] ?? null,
            'cells' => $cells,
            'actions' => is_array($row['actions'] ?? null) ? $row['actions'] : [],
        ];
    }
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
            <a href="{{ $createHref }}" class="btn btn-primary btn-sm">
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
        :rows="$tableRows"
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
