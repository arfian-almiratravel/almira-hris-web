@php
    $tree = $tree ?? [];
    $depth = $depth ?? 0;
    $includeArchived = $include_archived ?? false;
@endphp

@if (! empty($tree))
    <ul
        class="flex flex-col gap-2 {{ $depth > 0 ? 'mt-2 border-l border-[var(--border)] pl-4' : '' }}"
        role="list"
        @if ($depth === 0) aria-label="Pohon organisasi" @endif
    >
        @foreach ($tree as $node)
            <li>
                <div class="flex flex-wrap items-center gap-2 rounded-[var(--radius-card-inner)] border border-[var(--border)] bg-[var(--surface)] px-3 py-2">
                    <span class="badge badge-neutral">{{ $node['type'] ?? 'Unit' }}</span>
                    <span class="min-w-0 break-words text-[0.875rem] font-medium text-[var(--text-primary)]">
                        {{ $node['name'] ?? 'Tak bernama' }}
                    </span>
                    @if (! empty($node['code']))
                        <span class="code text-[0.75rem] text-[var(--text-secondary)]">{{ $node['code'] }}</span>
                    @endif
                    @if (! empty($node['archived_at']))
                        <x-status-badge status="neutral" label="Diarsipkan" />
                    @endif
                </div>

                @if (! empty($node['children']))
                    @include('organization.partials.org-tree', [
                        'tree' => $node['children'],
                        'depth' => $depth + 1,
                        'include_archived' => $includeArchived,
                    ])
                @endif
            </li>
        @endforeach
    </ul>
@endif
