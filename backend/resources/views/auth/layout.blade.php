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
        <main id="main-content" class="mx-auto flex min-h-screen max-w-md flex-col justify-center gap-6 px-4 py-10">
            <header class="flex flex-col gap-1">
                <p class="eyebrow">Almira HRIS</p>
                <h1 class="text-[1.5rem] font-semibold leading-tight tracking-tight">@yield('heading', 'Masuk')</h1>
                <p class="text-[0.875rem] text-[var(--text-secondary)]">@yield('intro')</p>
            </header>

            @if (session('status'))
                <div class="alert alert-success" role="status">{{ session('status') }}</div>
            @endif

            @if ($errors->any())
                <div class="alert alert-danger" role="alert">
                    <ul class="list-disc pl-5">
                        @foreach ($errors->all() as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @yield('content')
        </main>
    </body>
</html>
