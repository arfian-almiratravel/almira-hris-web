@extends('layouts.app')

@section('content')
    @php
        $tree = is_array($tree ?? []) ? $tree : [];
        $can = is_array($can ?? []) ? $can : [];
        $includeArchived = (bool) ($include_archived ?? false);
        $hubHref = $hubHref ?? route('organization.index');
        $archivedCount = static function (array $nodes) use (&$archivedCount): int {
            $count = 0;

            foreach ($nodes as $node) {
                if (! empty($node['archived_at'])) {
                    $count++;
                }

                if (! empty($node['children']) && is_array($node['children'])) {
                    $count += $archivedCount($node['children']);
                }
            }

            return $count;
        };
        $archivedTotal = $archivedCount($tree);
    @endphp

    <div class="mx-auto flex max-w-5xl flex-col gap-6">
        <x-t11.page-header
            eyebrow="Organisasi"
            :title="$title ?? 'Struktur organisasi'"
            subtitle="Hierarki unit organisasi tenant. Unit arsip dan unit yang belum efektif disembunyikan kecuali diminta."
            :breadcrumbs="$breadcrumbs ?? []"
        >
            <x-slot:actions>
                <a href="{{ $hubHref }}" class="btn btn-secondary">
                    <x-icon name="chevron-left" :size="16" />
                    Hub organisasi
                </a>
                @if (! empty($can['manage']))
                    <a href="{{ route('organization.masters.index', ['master' => 'org-units']) }}" class="btn btn-primary">
                        <x-icon name="building" :size="16" />
                        Kelola unit
                    </a>
                @endif
            </x-slot:actions>
        </x-t11.page-header>

        <x-t11.flash :flash="$flash ?? []" />

        <form
            method="get"
            action="{{ route('organization.structure') }}"
            class="filter-bar"
            role="search"
            aria-label="Filter struktur organisasi"
        >
            <label class="field flex-1 basis-64" for="structure_include_archived">
                <span class="field-label">Tampilkan unit arsip</span>
                <span class="flex items-center gap-2 text-[0.875rem] text-[var(--text-primary)]">
                    <input
                        id="structure_include_archived"
                        name="include_archived"
                        type="checkbox"
                        value="1"
                        class="h-5 w-5 rounded-[6px] border border-[var(--border)]"
                        @checked($includeArchived)
                    >
                    <span>Sertakan unit yang diarsipkan pada pohon.</span>
                </span>
                <span class="field-help">
                    @if ($includeArchived)
                        {{ $archivedTotal }} unit arsip ditampilkan.
                    @else
                        Unit arsip disembunyikan. Centang untuk menampilkan.
                    @endif
                </span>
            </label>

            <div class="flex w-full flex-wrap items-center gap-2 pt-1 sm:w-auto">
                <a href="{{ route('organization.structure') }}" class="btn btn-ghost btn-sm">Reset</a>
                <button type="submit" class="btn btn-secondary btn-sm">Terapkan</button>
            </div>
        </form>

        @if (empty($tree))
            <div class="card">
                <x-empty-state
                    title="Belum ada unit organisasi"
                    description="Pohon organisasi akan tampil setelah unit dibuat. Unit harus efektif pada hari ini agar muncul di sini."
                    icon="building"
                >
                    @if (! empty($can['manage']))
                        <a href="{{ route('organization.masters.create', ['master' => 'org-units']) }}" class="btn btn-secondary btn-sm">
                            <x-icon name="plus" :size="16" />
                            Tambah unit organisasi
                        </a>
                    @endif
                </x-empty-state>
            </div>
        @else
            <section class="card" aria-labelledby="org-tree-heading">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <h2 id="org-tree-heading" class="text-[1rem] font-semibold">Pohon unit organisasi</h2>
                        <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                            Relasi induk-anak satu tenant. Siklus dan induk lintas tenant ditolak server.
                        </p>
                    </div>
                    <span class="badge badge-neutral">
                        <x-icon name="building" :size="14" />
                        {{ $includeArchived ? 'Termasuk arsip' : 'Unit aktif' }}
                    </span>
                </div>

                <div class="mt-4">
                    @include('organization.partials.org-tree', [
                        'tree' => $tree,
                        'include_archived' => $includeArchived,
                    ])
                </div>
            </section>
        @endif
    </div>
@endsection
