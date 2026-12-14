@extends('auth.layout')

@section('title', 'Reset kata sandi')
@section('heading', 'Reset kata sandi')
@section('intro', 'Buat kata sandi baru. Tautan hanya dapat dipakai satu kali.')

@section('content')
    <form method="POST" action="{{ route('password.store') }}" class="flex flex-col gap-4" novalidate>
        @csrf

        <input type="hidden" name="token" value="{{ $token }}">

        <div class="form-field">
            <label for="email">Email</label>
            <input
                id="email"
                name="email"
                type="email"
                value="{{ old('email', $email) }}"
                autocomplete="username"
                required
                aria-describedby="email-error"
            >
            <p id="email-error" class="form-error">{{ $errors->first('email') }}</p>
        </div>

        <div class="form-field">
            <label for="password">Kata sandi baru</label>
            <input
                id="password"
                name="password"
                type="password"
                autocomplete="new-password"
                required
                aria-describedby="password-error"
            >
            <p id="password-error" class="form-error">{{ $errors->first('password') }}</p>
        </div>

        <div class="form-field">
            <label for="password_confirmation">Ulangi kata sandi baru</label>
            <input
                id="password_confirmation"
                name="password_confirmation"
                type="password"
                autocomplete="new-password"
                required
            >
        </div>

        <button type="submit" class="btn btn-primary">Simpan kata sandi</button>
    </form>
@endsection
