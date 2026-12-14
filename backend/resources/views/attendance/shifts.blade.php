@extends('layouts.app')

@section('content')
    <div class="mx-auto flex max-w-6xl flex-col gap-6">
        <x-t11.page-header
            eyebrow="Kehadiran"
            title="Master shift"
            subtitle="Daftar shift dan jadwal read-only. Perubahan master dilakukan backend T13-BE; tidak ada form CRUD shift di UI."
            :breadcrumbs="$breadcrumbs ?? []"
            :meta="'Zona waktu: '.($timezone ?? 'Asia/Jakarta')"
        />

        @include('attendance.partials.shifts-content')
    </div>
@endsection
