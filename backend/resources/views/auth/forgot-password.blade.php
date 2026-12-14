@extends('auth.layout')

@section('title', 'Lupa kata sandi')
@section('heading', 'Lupa kata sandi')
@section('intro', 'Masukkan email akun Anda. Jika terdaftar, kami akan mengirim tautan reset yang berlaku 60 menit.')

@section('content')
    <form
        method="POST"
        action="{{ route('password.email') }}"
        class="flex flex-col gap-[var(--space-4)]"
        data-submit-guard
        novalidate
    >
        @csrf

        <x-form-field
            label="Email"
            name="email"
            id="email"
            type="email"
            :value="old('email')"
            autocomplete="username"
            required
            :error="$errors->first('email')"
            :input-attributes="['autofocus' => true]"
        />

        <button type="submit" class="btn btn-primary btn-block">Kirim tautan reset</button>
    </form>

    <div class="mt-[var(--space-4)] border-t border-[var(--border)] pt-[var(--space-4)] text-[0.875rem]">
        <a
            href="{{ route('login') }}"
            class="font-medium text-[var(--text-primary)] underline underline-offset-2"
        >Kembali ke halaman masuk</a>
    </div>
@endsection
