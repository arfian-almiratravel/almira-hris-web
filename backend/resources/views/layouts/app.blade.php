@php
    $authUser = auth()->user();
    $fixtureUser = $user ?? null;
    $fixtureTenant = $tenant ?? null;

    $sessionRole = session('auth.membership_role');
    $sessionTenantName = session('auth.tenant_name');

    $shellUser = $fixtureUser ?: ($authUser ? [
        'name' => $authUser->name,
        'role' => $sessionRole,
        'initials' => null,
    ] : null);

    $shellTenant = $fixtureTenant ?: ($sessionTenantName
        ? ['name' => $sessionTenantName, 'meta' => null]
        : null);

    $shellUserName = is_array($shellUser)
        ? ($shellUser['name'] ?? 'Pengguna')
        : ($shellUser ?: 'Pengguna');
@endphp
<!DOCTYPE html>
<html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="color-scheme" content="light">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ isset($title) ? $title . ' — ' : '' }}Almira HRIS</title>

        @fonts

        @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
            @vite(['resources/css/app.css', 'resources/js/app.js'])
        @endif

        @stack('head')
    </head>
    <body>
        @if ($authUser)
            {{-- Authenticated identity menu. Guest renders keep using the
                 controller-provided fixtures passed to the shell below. --}}
            <div class="border-b border-[var(--border)] bg-[var(--surface)]" data-auth-user-menu>
                <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-2 px-4 py-2">
                    <p class="text-[0.75rem] text-[var(--text-secondary)]">
                        <span class="font-semibold text-[var(--text-primary)]">{{ $shellUserName }}</span>
                        @if (is_array($shellUser) && ! empty($shellUser['role']))
                            <span aria-hidden="true">·</span>
                            <span>{{ $shellUser['role'] }}</span>
                        @endif
                        @if (is_array($shellTenant) && ! empty($shellTenant['name']))
                            <span aria-hidden="true">·</span>
                            <span>{{ $shellTenant['name'] }}</span>
                        @endif
                    </p>
                    @if (config('local_auth.enabled', false) && app()->environment(['local', 'testing']))
                        <span class="text-[0.75rem] font-semibold text-[var(--accent)]" title="Auto-login lokal aktif; login dinonaktifkan.">
                            Local mode
                        </span>
                    @else
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="btn btn-outline btn-sm">Keluar</button>
                        </form>
                    @endif
                </div>
            </div>
        @endif

        <x-app-shell
            :nav="$nav ?? []"
            :tenant="$shellTenant"
            :user="$shellUser"
            :title="$title ?? null"
            :active="$active ?? null"
        >
            <noscript>
                <div class="alert alert-info mb-4" role="status">
                    <x-icon name="info" :size="16" />
                    <span>Sebagian interaksi (dialog, filter) memerlukan JavaScript. Formulir tetap dapat dikirim ke server tanpa JavaScript.</span>
                </div>
            </noscript>

            @yield('content')
        </x-app-shell>

        @stack('scripts')
    </body>
</html>
