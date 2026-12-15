@extends('layouts.app')

@section('content')
    @php
        $onboarding = $onboarding ?? ['show' => false, 'items' => []];
        $kpis = $kpis ?? [];
        $quickActions = $quick_actions ?? [];
        $scopeLabel = $scope_label ?? 'Cakupan mengikuti peran';
        $todayPanel = $today_panel ?? ['mode' => 'empty', 'rows' => [], 'empty' => 'Tidak ada data.', 'note' => ''];
        $upcoming = $upcoming_leave ?? ['visible' => false, 'rows' => [], 'empty' => ''];
        $activity = $activity ?? ['mode' => 'hidden', 'items' => [], 'empty' => ''];
    @endphp

    <div class="mx-auto flex max-w-6xl flex-col gap-6" data-dashboard data-dashboard-scope="{{ $scope ?? 'none' }}">
        <x-t11.page-header
            eyebrow="Rilis R1"
            :title="$title ?? 'Beranda'"
            :subtitle="($greeting ?? 'Selamat datang').', '.($user['name'] ?? 'Pengguna').'. '.($date_label ?? '').' — '.($tenant['name'] ?? 'Organisasi').' · '.($user['role'] ?? 'Anggota').'.'"
            :breadcrumbs="[
                ['label' => 'Beranda', 'href' => null],
            ]"
        >
            <x-slot:actions>
                @foreach ($quickActions as $action)
                    <a href="{{ $action['href'] }}" class="btn btn-secondary btn-sm">
                        <x-icon :name="$action['icon'] ?? 'dot'" :size="16" />
                        {{ $action['label'] }}
                    </a>
                @endforeach
            </x-slot:actions>
        </x-t11.page-header>

        <div class="card-inner flex flex-wrap items-center justify-between gap-3 p-4" data-dashboard-scope-note>
            <div class="flex min-w-0 items-start gap-2">
                <x-icon name="shield" :size="18" class="mt-0.5 shrink-0 text-[var(--text-secondary)]" />
                <div class="min-w-0">
                    <p class="text-[0.8125rem] font-semibold text-[var(--text-primary)]">Cakupan data: {{ $scopeLabel }}</p>
                    <p class="mt-0.5 text-[0.75rem] text-[var(--text-secondary)]">
                        Angka dihitung server dan hanya menampilkan data yang boleh Anda lihat. Tidak ada data lintas tenant.
                    </p>
                </div>
            </div>
            @if (! empty($user['role']))
                <x-status-badge status="neutral" :label="$user['role']" />
            @endif
        </div>

        @if ($onboarding['show'])
            @include('dashboard.partials.onboarding', ['onboarding' => $onboarding])
        @elseif (count($kpis) > 0)
            @include('dashboard.partials.kpi', ['kpis' => $kpis])
        @endif

        @include('dashboard.partials.actions', ['actions' => $actions ?? ['items' => [], 'empty' => 'Tidak ada tindakan mendesak.']])

        @include('dashboard.partials.today', ['todayPanel' => $todayPanel, 'quickActions' => $quickActions])

        <div class="grid gap-6 lg:grid-cols-2">
            @include('dashboard.partials.upcoming-leave', ['upcoming' => $upcoming])
            @include('dashboard.partials.activity', ['activity' => $activity])
        </div>
    </div>
@endsection
