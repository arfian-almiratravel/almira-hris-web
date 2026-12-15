@php
    $table = $table ?? [];
    $rows = $table['rows'] ?? [];
    $loading = (bool) ($table['loading'] ?? false);
    $error = $table['error'] ?? null;
    $empty = $table['empty'] ?? null;
    $retryAllowed = (bool) ($canRetry ?? false);
    $label = $label ?? 'Tabel status job';
@endphp

<div class="card card-flush" data-t15-jobs-table>
    @if ($error)
        <div class="p-4">
            <x-error-state
                title="Status job tidak dapat dimuat"
                :description="is_array($error) ? ($error['message'] ?? null) : $error"
                :correlation="is_array($error) ? ($error['correlation'] ?? null) : null"
                :retry-href="is_array($error) ? ($error['retryHref'] ?? null) : null"
            />
        </div>
    @elseif ($loading)
        <div class="p-0" aria-busy="true">
            <div class="table-scroll">
                <table class="data-table t15-jobs-table">
                    <caption class="sr-only">{{ $label }} sedang memuat</caption>
                    <thead>
                        <tr>
                            <th scope="col">Jenis</th>
                            <th scope="col">Status</th>
                            <th scope="col">Korelasi</th>
                            <th scope="col" class="cell-numeric">Percobaan</th>
                            <th scope="col">Dibuat</th>
                            <th scope="col">Mulai</th>
                            <th scope="col">Selesai</th>
                            <th scope="col" class="cell-actions">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @for ($i = 0; $i < 3; $i++)
                            <tr>
                                @for ($j = 0; $j < 8; $j++)
                                    <td class="{{ $j === 3 ? 'cell-numeric' : '' }}">
                                        <span class="skeleton" style="width: {{ [60, 40, 70, 30][$j % 4] }}%"></span>
                                    </td>
                                @endfor
                            </tr>
                        @endfor
                    </tbody>
                </table>
            </div>
            <p class="sr-only" role="status">Memuat status job.</p>
        </div>
    @elseif (count($rows) === 0)
        <x-empty-state
            :title="is_array($empty) ? ($empty['title'] ?? 'Belum ada job') : 'Belum ada job'"
            :description="is_array($empty) ? ($empty['description'] ?? null) : null"
            :action-label="is_array($empty) ? ($empty['actionLabel'] ?? null) : null"
            :action-href="is_array($empty) ? ($empty['actionHref'] ?? null) : null"
            live
        />
    @else
        <div class="table-scroll" role="region" aria-label="{{ $label }}" tabindex="0">
            <table class="data-table t15-jobs-table">
                <caption class="sr-only">{{ $label }}</caption>
                <thead>
                    <tr>
                        <th scope="col">Jenis</th>
                        <th scope="col">Status</th>
                        <th scope="col">Korelasi</th>
                        <th scope="col" class="cell-numeric">Percobaan</th>
                        <th scope="col">Dibuat</th>
                        <th scope="col">Mulai</th>
                        <th scope="col">Selesai</th>
                        <th scope="col" class="cell-actions">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $job)
                        @php
                            $status = $job['status'] ?? 'queued';
                            $tone = $job['status_tone'] ?? match ($status) {
                                'queued', 'running' => 'warning',
                                'succeeded' => 'success',
                                'failed' => 'danger',
                                default => 'neutral',
                            };
                            $statusLabel = $job['status_label'] ?? ucfirst($status);
                            $retryUrl = $job['retry_url'] ?? url('/reports/jobs/'.($job['id'] ?? '').'/retry');
                        @endphp
                        <tr
                            data-job-id="{{ $job['id'] ?? '' }}"
                            data-job-status="{{ $status }}"
                        >
                            <th scope="row">
                                <span class="flex flex-col gap-0.5">
                                    <span>{{ $job['type'] ?? 'Job' }}</span>
                                    @if ($job['progress'] !== null && $job['progress'] !== '')
                                        <span class="text-[0.75rem] text-[var(--text-secondary)]">
                                            Progres {{ (int) $job['progress'] }}%
                                        </span>
                                    @endif
                                </span>
                            </th>
                            <td>
                                <x-status-badge :status="$tone" :label="$statusLabel" />
                                @if ($status === 'running')
                                    <span class="mt-1 inline-flex items-center gap-1 text-[0.75rem] text-[var(--accent)]">
                                        <span class="spinner" aria-hidden="true"></span>
                                        <span>Berjalan…</span>
                                    </span>
                                @endif
                            </td>
                            <td><span class="code">{{ $job['correlation_id'] ?? '—' }}</span></td>
                            <td class="cell-numeric tabular">{{ $job['attempts'] ?? 0 }}</td>
                            <td class="tabular">{{ $job['created_at'] ?? '—' }}</td>
                            <td class="tabular">{{ $job['started_at'] ?? '—' }}</td>
                            <td class="tabular">{{ $job['finished_at'] ?? '—' }}</td>
                            <td class="cell-actions">
                                @if ($status === 'failed' && $retryAllowed && ! empty($job['can_retry']))
                                    <form
                                        method="POST"
                                        action="{{ $retryUrl }}"
                                        class="t15-job-retry"
                                        data-t15-retry-form
                                    >
                                        @csrf
                                        <button type="submit" class="btn btn-outline btn-sm">
                                            <x-icon name="refresh" :size="15" />
                                            Coba ulang
                                        </button>
                                    </form>
                                @elseif ($status === 'failed')
                                    <span class="field-help">Hanya Admin</span>
                                @elseif (in_array($status, ['queued', 'running'], true))
                                    <span class="field-help">Tidak dapat diulang</span>
                                @else
                                    <span class="text-[var(--text-muted)]" aria-label="Tidak ada aksi">—</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @php
            $pagination = $table['pagination'] ?? null;
        @endphp

        @if (is_array($pagination) && (int) ($pagination['pages'] ?? 1) > 1)
            @php
                $currentPage = (int) ($pagination['page'] ?? 1);
                $pages = (int) ($pagination['pages'] ?? 1);
            @endphp
            <nav class="pagination" aria-label="Navigasi halaman job">
                <p class="m-0">
                    Menampilkan <span class="font-semibold tabular">{{ $pagination['from'] ?? 0 }}–{{ $pagination['to'] ?? 0 }}</span>
                    dari <span class="font-semibold tabular">{{ $pagination['total'] ?? 0 }}</span> job
                </p>
                <div class="pagination-pages">
                    @if ($currentPage > 1)
                        <a class="page-link" href="{{ request()->fullUrlWithQuery(['page' => $currentPage - 1]) }}" rel="prev" aria-label="Halaman sebelumnya">
                            <x-icon name="chevron-left" :size="15" />
                        </a>
                    @else
                        <span class="page-link" aria-disabled="true" aria-label="Halaman sebelumnya (tidak tersedia)">
                            <x-icon name="chevron-left" :size="15" />
                        </span>
                    @endif

                    @for ($i = 1; $i <= $pages; $i++)
                        @if ($i === $currentPage)
                            <span class="page-link" aria-current="page">{{ $i }}</span>
                        @else
                            <a class="page-link" href="{{ request()->fullUrlWithQuery(['page' => $i]) }}" aria-label="Halaman {{ $i }}">{{ $i }}</a>
                        @endif
                    @endfor

                    @if ($currentPage < $pages)
                        <a class="page-link" href="{{ request()->fullUrlWithQuery(['page' => $currentPage + 1]) }}" rel="next" aria-label="Halaman berikutnya">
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

        <p class="border-t border-[var(--border)] px-4 py-3 text-[0.75rem] text-[var(--text-secondary)]">
            Retry hanya tersedia untuk job <span class="font-semibold">gagal</span> dan hanya Admin.
            Job antre/berjalan tidak dapat diulang. Replay retry idempoten: server mengembalikan 302 tanpa job atau file baru.
        </p>
    @endif
</div>
