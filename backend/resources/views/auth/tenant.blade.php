@extends('auth.layout')

@section('title', 'Pilih tenant')
@section('heading', 'Pilih tenant')
@section('intro', 'Akun Anda memiliki akses ke beberapa tenant. Pilih satu untuk melanjutkan.')

@section('content')
    @error('membership_id')
        <p class="field-error mb-[var(--space-3)]">
            <x-icon name="alert" :size="14" />
            <span>{{ $message }}</span>
        </p>
    @enderror

    @if (empty($memberships))
        <div class="alert alert-warning" role="status">
            <x-icon name="info" :size="18" />
            <span>Tidak ada tenant aktif untuk akun ini.</span>
        </div>
    @else
        <ul class="flex flex-col gap-[var(--space-3)]">
            @foreach ($memberships as $membership)
                <li class="card-inner p-4">
                    <form method="POST" action="{{ route('login.tenant.store') }}" class="flex flex-col gap-[var(--space-2)]">
                        @csrf
                        <input type="hidden" name="membership_id" value="{{ $membership['id'] }}">
                        <p class="font-semibold text-[var(--text-primary)]">{{ $membership['tenant_name'] }}</p>
                        <p class="text-[0.8125rem] text-[var(--text-secondary)]">Peran: {{ $membership['role'] }}</p>
                        <button type="submit" class="btn btn-primary btn-sm">Lanjutkan</button>
                    </form>
                </li>
            @endforeach
        </ul>
    @endif

    <form method="POST" action="{{ route('logout') }}" class="mt-[var(--space-4)]">
        @csrf
        <button type="submit" class="btn btn-ghost btn-sm">Keluar</button>
    </form>
@endsection
