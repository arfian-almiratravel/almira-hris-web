@extends('auth.layout')

@section('title', 'Pilih tenant')
@section('heading', 'Pilih tenant')
@section('intro', 'Akun Anda memiliki akses ke beberapa tenant. Pilih satu untuk melanjutkan.')

@section('content')
    @if (empty($memberships))
        <div class="alert alert-warning" role="status">
            Tidak ada tenant aktif untuk akun ini.
        </div>
    @else
        <ul class="flex flex-col gap-3">
            @foreach ($memberships as $membership)
                <li class="rounded-[var(--radius-card-inner)] border border-[var(--border)] bg-[var(--surface)] p-4">
                    <form method="POST" action="{{ route('login.tenant.store') }}" class="flex flex-col gap-2">
                        @csrf
                        <input type="hidden" name="membership_id" value="{{ $membership['id'] }}">
                        <p class="font-semibold">{{ $membership['tenant_name'] }}</p>
                        <p class="text-[0.8125rem] text-[var(--text-secondary)]">Peran: {{ $membership['role'] }}</p>
                        <button type="submit" class="btn btn-primary btn-sm">Lanjutkan</button>
                    </form>
                </li>
            @endforeach
        </ul>
    @endif

    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="btn btn-ghost btn-sm">Keluar</button>
    </form>
@endsection
