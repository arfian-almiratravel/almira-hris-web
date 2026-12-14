@extends('auth.layout')

@section('title', 'Masuk')
@section('heading', 'Masuk')
@section('intro', 'Gunakan email dan kata sandi akun Almira HRIS Anda.')

@section('content')
    <form
        method="POST"
        action="{{ route('login') }}"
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

        <x-form-field
            label="Kata sandi"
            name="password"
            id="password"
            type="password"
            autocomplete="current-password"
            required
            :error="$errors->first('password')"
        />

        <button type="submit" class="btn btn-primary btn-block">Masuk</button>
    </form>

    <div class="mt-[var(--space-4)] border-t border-[var(--border)] pt-[var(--space-4)] text-[0.875rem]">
        <a
            href="{{ route('password.request') }}"
            class="font-medium text-[var(--text-primary)] underline underline-offset-2"
        >Lupa kata sandi?</a>
    </div>
@endsection
