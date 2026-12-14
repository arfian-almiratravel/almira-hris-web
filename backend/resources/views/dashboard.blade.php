@extends('layouts.app')

@section('content')
    <div class="mx-auto flex max-w-3xl flex-col gap-6" data-dashboard>
        <x-t11.page-header
            eyebrow="Rilis R1"
            title="Beranda"
            subtitle="Fondasi akun, tenant, dan sesi sudah aktif. Halaman ini hanya menampilkan konteks yang sudah diverifikasi server."
            :breadcrumbs="[
                ['label' => 'Beranda', 'href' => null],
            ]"
        />

        <div class="card">
            <h2 class="text-[1rem] font-semibold">Konteks aktif</h2>
            <dl class="mt-3 grid gap-3 text-[0.8125rem] sm:grid-cols-2">
                <div>
                    <dt class="text-[var(--text-secondary)]">Pengguna</dt>
                    <dd class="font-semibold">{{ $user['name'] }}</dd>
                </div>
                <div>
                    <dt class="text-[var(--text-secondary)]">Peran</dt>
                    <dd>{{ $user['role'] }}</dd>
                </div>
                <div>
                    <dt class="text-[var(--text-secondary)]">Tenant</dt>
                    <dd>{{ $tenant['name'] }}</dd>
                </div>
            </dl>
            <p class="mt-4 text-[0.8125rem] leading-relaxed text-[var(--text-secondary)]">
                Data karyawan, absensi, cuti, dan persetujuan belum tersedia di halaman ini.
                Modul tersebut memakai application service dan Policy masing-masing bila diaktifkan.
            </p>
        </div>
    </div>
@endsection
