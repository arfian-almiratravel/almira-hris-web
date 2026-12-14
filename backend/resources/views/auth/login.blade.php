@extends('auth.layout')

@section('title', 'Masuk')
@section('heading', 'Masuk')
@section('intro', 'Gunakan email dan kata sandi akun Almira HRIS Anda.')

@section('content')
    <form method="POST" action="{{ route('login') }}" class="flex flex-col gap-4" novalidate>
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

        <div class="form-field">
            <label for="password">Kata sandi</label>
            <input
                id="password"
                name="password"
                type="password"
                autocomplete="current-password"
                required
                aria-describedby="password-error"
            >
            <p id="password-error" class="form-error">{{ $errors->first('password') }}</p>
        </div>

        <button type="submit" class="btn btn-primary">Masuk</button>
    </form>

    <p class="text-[0.875rem]">
        <a href="{{ route('password.request') }}">Lupa kata sandi?</a>
    </p>
@endsection
