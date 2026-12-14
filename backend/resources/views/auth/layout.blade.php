<!DOCTYPE html>
<html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="color-scheme" content="light">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>@yield('title', 'Masuk') — Almira HRIS</title>

        @fonts

        @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
            @vite(['resources/css/app.css', 'resources/js/app.js'])
        @endif
    </head>
    <body>
        <main
            id="main-content"
            class="flex min-h-screen items-center justify-center px-4 py-10 sm:py-12"
        >
            <div class="w-full max-w-[26rem]">
                <div class="card flex flex-col gap-[var(--space-5)] shadow-[var(--shadow-overlay)]">
                    <header class="flex flex-col gap-[var(--space-1)]">
                        <p class="eyebrow">Almira HRIS</p>
                        <h1 class="text-[1.5rem] font-semibold leading-tight tracking-tight text-[var(--text-primary)]">
                            @yield('heading', 'Masuk')
                        </h1>
                        <p class="text-[0.875rem] leading-relaxed text-[var(--text-secondary)]">
                            @yield('intro')
                        </p>
                    </header>

                    @if (session('status'))
                        <div class="alert alert-success" role="status">
                            <x-icon name="check-circle" :size="18" />
                            <span>{{ session('status') }}</span>
                        </div>
                    @endif

                    @if ($errors->any())
                        <div
                            id="auth-error-summary"
                            class="alert alert-danger"
                            role="alert"
                            aria-live="assertive"
                            tabindex="-1"
                            data-error-summary
                        >
                            <x-icon name="alert" :size="18" />
                            <div class="min-w-0">
                                <p class="font-semibold">Periksa kembali isian Anda</p>
                                <p class="mt-[var(--space-1)]">{{ $errors->count() }} isian perlu diperbaiki:</p>
                                <ul class="mt-[var(--space-1)] list-disc space-y-0.5 pl-5">
                                    @foreach ($errors->keys() as $field)
                                        @foreach ($errors->get($field) as $message)
                                            <li>
                                                <a
                                                    href="#{{ $field }}"
                                                    data-field-target="{{ $field }}"
                                                    class="underline underline-offset-2"
                                                >{{ $message }}</a>
                                            </li>
                                        @endforeach
                                    @endforeach
                                </ul>
                            </div>
                        </div>
                    @endif

                    <div>
                        @yield('content')
                    </div>
                </div>

                <p class="mt-[var(--space-4)] text-center text-[0.75rem] text-[var(--text-muted)]">
                    &copy; {{ date('Y') }} Almira HRIS
                </p>
            </div>
        </main>
    </body>
</html>
