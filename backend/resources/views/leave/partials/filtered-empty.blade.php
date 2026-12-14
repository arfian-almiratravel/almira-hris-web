@props([
    'emptyState' => [],
    'activeFilterCount' => 0,
    'resetHref' => null,
])

@if ((int) $activeFilterCount > 0)
    <div
        class="card-inner flex flex-wrap items-center justify-between gap-3 p-4"
        data-filtered-empty
        role="status"
        aria-live="polite"
    >
        <div class="flex min-w-0 items-start gap-2">
            <x-icon name="filter" :size="18" class="mt-0.5 shrink-0 text-[var(--text-secondary)]" />
            <div class="min-w-0">
                <p class="text-[0.8125rem] font-semibold text-[var(--text-primary)]">
                    <span data-active-filter-count>{{ (int) $activeFilterCount }}</span> filter aktif
                </p>
                <p class="mt-0.5 text-[0.75rem] text-[var(--text-secondary)]">
                    {{ $emptyState['description'] ?? 'Tidak ada pengajuan yang cocok dengan filter aktif. Ubah atau reset filter.' }}
                </p>
            </div>
        </div>

        <a
            href="{{ $resetHref ?? url()->current() }}"
            class="btn btn-secondary btn-sm"
            data-filter-reset
        >
            <x-icon name="refresh" :size="16" />
            Reset filter
        </a>
    </div>
@endif
