@extends('auth.layout')

@section('title', 'Reset kata sandi')
@section('heading', 'Reset kata sandi')
@section('intro', 'Buat kata sandi baru. Tautan hanya dapat dipakai satu kali.')

@section('content')
    <form
        method="POST"
        action="{{ route('password.store') }}"
        class="flex flex-col gap-[var(--space-4)]"
        data-submit-guard
        novalidate
    >
        @csrf

        <input type="hidden" name="token" value="{{ $token }}">

        <x-form-field
            label="Email"
            name="email"
            id="email"
            type="email"
            :value="old('email', $email)"
            autocomplete="username"
            required
            :error="$errors->first('email')"
        />

        <x-form-field
            label="Kata sandi baru"
            name="password"
            id="password"
            type="password"
            autocomplete="new-password"
            required
            :error="$errors->first('password')"
        />

        <x-form-field
            label="Ulangi kata sandi baru"
            name="password_confirmation"
            id="password_confirmation"
            type="password"
            autocomplete="new-password"
            required
            :error="$errors->first('password_confirmation')"
        />

        <button type="submit" class="btn btn-primary btn-block">Simpan kata sandi</button>
    </form>

    <div class="mt-[var(--space-4)] border-t border-[var(--border)] pt-[var(--space-4)] text-[0.875rem]">
        <a
            href="{{ route('login') }}"
            class="font-medium text-[var(--text-primary)] underline underline-offset-2"
        >Kembali ke halaman masuk</a>
    </div>
@endsection
