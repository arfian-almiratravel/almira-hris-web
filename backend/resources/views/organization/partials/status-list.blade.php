@php
    $statuses = $statuses ?? [];
@endphp

<section class="card" aria-labelledby="status-list-heading">
    <div class="flex flex-wrap items-start justify-between gap-2">
        <div>
            <h2 id="status-list-heading" class="text-[1rem] font-semibold">Status karyawan</h2>
            <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                Enum status tetap dan baca-saja. R1 tidak menyediakan CRUD status kustom.
            </p>
        </div>
        <span class="badge badge-neutral">
            <x-icon name="shield" :size="14" />
            Read-only
        </span>
    </div>

    @if (empty($statuses))
        <div class="mt-4">
            <x-empty-state
                title="Status tidak tersedia"
                description="Enum status karyawan akan tampil di sini."
                icon="shield"
            />
        </div>
    @else
        <div class="table-scroll mt-4" role="region" aria-label="Daftar status karyawan" tabindex="0">
            <table class="data-table">
                <caption class="sr-only">Enum status karyawan dan jumlah karyawan</caption>
                <thead>
                    <tr>
                        <th scope="col">Status</th>
                        <th scope="col">Keterangan</th>
                        <th scope="col" class="cell-numeric">Jumlah karyawan</th>
                        <th scope="col">Dapat diubah</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($statuses as $status)
                        <tr>
                            <th scope="row">
                                <x-status-badge
                                    :status="$status['tone'] ?? 'neutral'"
                                    :label="$status['label'] ?? ($status['value'] ?? 'Status')"
                                />
                            </th>
                            <td>
                                <span class="code text-[0.75rem] text-[var(--text-secondary)]">{{ $status['value'] ?? '—' }}</span>
                            </td>
                            <td class="cell-numeric tabular">{{ $status['employee_count'] ?? 0 }}</td>
                            <td>
                                @if ($status['editable'] ?? false)
                                    <x-status-badge status="warning" label="Dapat diubah" />
                                @else
                                    <span class="badge badge-neutral">
                                        <x-icon name="shield" :size="13" />
                                        Tidak
                                    </span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
