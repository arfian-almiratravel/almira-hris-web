@extends('auth.layout')

@section('title', 'Lupa kata sandi')
@section('heading', 'Lupa kata sandi')
@section('intro', 'Masukkan email akun Anda. Jika terdaftar, kami akan mengirim tautan reset yang berlaku 60 menit.')

@section('content')
    <form method="POST" action="{{ route('password.email') }}" class="flex flex-col gap-4" novalidate>
        @csrf

        <div class="form-field">
            <label for="email">Email</label>
            <input
                id="email"
                name="email"
                type="email"
                value="{{ old('email') }}"
                autocomplete="username"
                required
                autofocus
                aria-describedby="email-error"
            >
            <p id="email-error" class="form-error">{{ $errors->first('email') }}</p>
        </div>

        <button type="submit" class="btn btn-primary">Kirim tautan reset</button>
    </form>

    <p class="text-[0.875rem]">
        <a href="{{ route('login') }}">Kembali ke halaman masuk</a>
    </p>
@endsection
