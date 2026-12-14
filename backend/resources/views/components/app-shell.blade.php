@props([
    'nav' => [],
    'tenant' => null,
    'user' => null,
    'title' => null,
    'active' => null,
])

@php
    $tenantName = is_array($tenant) ? ($tenant['name'] ?? 'Organisasi') : ($tenant ?? 'Organisasi');
    $tenantMeta = is_array($tenant) ? ($tenant['meta'] ?? null) : null;
    $userName = is_array($user) ? ($user['name'] ?? 'Pengguna') : ($user ?? 'Pengguna');
    $userRole = is_array($user) ? ($user['role'] ?? null) : null;
    $userInitials = is_array($user) ? ($user['initials'] ?? null) : null;
    if (! $userInitials) {
        $parts = preg_split('/\s+/', trim((string) $userName)) ?: [];
        $userInitials = strtoupper(substr($parts[0] ?? 'A', 0, 1) . substr($parts[1] ?? '', 0, 1));
    }
@endphp

<div class="shell">
    <a class="skip-link" href="#main-content" data-shell-background>Lewati ke konten utama</a>

    <div class="shell-scrim" data-sidebar-scrim hidden aria-hidden="true"></div>

    <aside class="shell-sidebar" id="app-sidebar" data-sidebar data-open="false" aria-label="Navigasi utama">
        <div class="flex items-center justify-between gap-2 px-4 py-4">
            <a href="{{ url('/') }}" class="flex items-center gap-2 no-underline">
                <span class="inline-flex h-9 w-9 items-center justify-center rounded-full bg-[var(--text-primary)] text-[var(--on-dark)]">
                    <x-icon name="building" :size="18" />
                </span>
                <span class="text-[0.9375rem] font-semibold tracking-tight">Almira HRIS</span>
            </a>
            <button
                type="button"
                class="btn btn-ghost btn-icon md:hidden"
                data-sidebar-toggle
                data-sidebar-focus
                aria-controls="app-sidebar"
                aria-expanded="false"
                aria-label="Tutup navigasi"
            >
                <x-icon name="close" :size="18" />
            </button>
        </div>

        <div class="mx-3 mb-4 rounded-[var(--radius-card-inner)] border border-[var(--border)] bg-[var(--surface-subtle)] px-3 py-2.5">
            <p class="text-[0.6875rem] font-semibold uppercase tracking-wide text-[var(--text-muted)]">Konteks tenant</p>
            <p class="truncate text-[0.8125rem] font-semibold text-[var(--text-primary)]">{{ $tenantName }}</p>
            @if ($tenantMeta)
                <p class="truncate text-[0.75rem] text-[var(--text-secondary)]">{{ $tenantMeta }}</p>
            @endif
        </div>

        <nav class="flex-1 overflow-y-auto px-3 pb-4" aria-label="Menu utama">
            @foreach ($nav as $group)
                @php
                    $items = collect($group['items'] ?? [])->where('visible', '!==', false)->values();
                @endphp
                @if ($items->isNotEmpty())
                    <div class="mb-4">
                        <p class="nav-group-title">{{ $group['title'] ?? 'Menu' }}</p>
                        <ul class="space-y-1">
                            @foreach ($items as $item)
                                @php
                                    $isActive = $active
                                        ? ($item['key'] ?? null) === $active
                                        : ($item['active'] ?? false);
                                @endphp
                                <li>
                                    <a
                                        href="{{ $item['href'] ?? '#' }}"
                                        class="nav-item"
                                        @if ($isActive) aria-current="page" @endif
                                        @if (! empty($item['disabled'])) aria-disabled="true" tabindex="-1" @endif
                                    >
                                        <x-icon :name="$item['icon'] ?? 'dot'" :size="18" />
                                        <span class="truncate">{{ $item['label'] ?? 'Item' }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            @endforeach
        </nav>

        <div class="border-t border-[var(--border)] px-3 py-3">
            <div class="flex items-center gap-3 rounded-[var(--radius-card-inner)] px-2 py-2">
                <span class="inline-flex h-9 w-9 flex-shrink-0 items-center justify-center rounded-full bg-[var(--accent-soft)] text-[0.8125rem] font-semibold text-[var(--accent)]" aria-hidden="true">
                    {{ $userInitials }}
                </span>
                <span class="min-w-0">
                    <span class="block truncate text-[0.8125rem] font-semibold text-[var(--text-primary)]">{{ $userName }}</span>
                    @if ($userRole)
                        <span class="block truncate text-[0.75rem] text-[var(--text-secondary)]">{{ $userRole }}</span>
                    @endif
                </span>
            </div>
        </div>
    </aside>

    <div class="shell-content" data-shell-background>
        <header class="shell-topbar">
            <button
                type="button"
                class="btn btn-outline btn-icon md:hidden"
                data-sidebar-toggle
                aria-controls="app-sidebar"
                aria-expanded="false"
                aria-label="Buka navigasi"
            >
                <x-icon name="menu" :size="18" />
            </button>

            <div class="min-w-0 flex-1">
                @if ($title)
                    <p class="truncate text-[0.9375rem] font-semibold text-[var(--text-primary)]">{{ $title }}</p>
                @endif
                <p class="truncate text-[0.75rem] text-[var(--text-secondary)]">
                    {{ $tenantName }}@if ($tenantMeta) · {{ $tenantMeta }}@endif
                </p>
            </div>

            <div class="hidden items-center gap-2 sm:flex">
                <span class="badge badge-neutral" title="Lingkungan pengembangan">
                    <x-icon name="info" :size="14" />
                    Mode katalog
                </span>
                <span class="text-[0.75rem] text-[var(--text-secondary)]">{{ $userName }}</span>
            </div>
        </header>

        <main id="main-content" class="shell-main" tabindex="-1">
            {{ $slot }}
        </main>
    </div>

    <div class="sr-only" data-live-region="polite" role="status" aria-live="polite" aria-atomic="true"></div>
</div>
