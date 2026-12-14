<!DOCTYPE html>
<html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="color-scheme" content="light">
        <title>Almira HRIS</title>

        @fonts

        @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
            @vite(['resources/css/app.css'])
        @else
            <style>
                body { font-family: 'Inter', ui-sans-serif, system-ui, sans-serif; background: #F3F4F1; color: #1C1C1C; }
            </style>
        @endif
    </head>
    <body class="min-h-screen bg-[var(--canvas)] text-[var(--text-primary)]">
        <main class="mx-auto flex min-h-screen max-w-2xl flex-col justify-center gap-6 p-6">
            <p class="eyebrow">Almira HRIS · Rilis R1</p>
            <h1 class="text-[2rem] font-semibold leading-tight tracking-[-0.03em]">
                Fondasi HRIS web
            </h1>
            <p class="text-[0.9375rem] leading-relaxed text-[var(--text-secondary)]">
                Aplikasi Laravel Blade untuk organisasi, karyawan, absensi, cuti, dan persetujuan.
                Lingkungan ini memakai data sintetis; belum ada fitur produksi yang diklaim selesai.
            </p>
            <div class="flex flex-wrap gap-3">
                <a href="{{ route('login') }}" class="btn btn-primary">
                    Masuk
                </a>
                @if (Route::has('design-system.index'))
                    <a href="{{ route('design-system.index') }}" class="btn btn-outline">
                        Katalog komponen
                    </a>
                @endif
                <a href="{{ url('/health') }}" class="btn btn-outline">
                    Status kesehatan
                </a>
            </div>
            <p class="text-[0.75rem] text-[var(--text-secondary)]">
                Light mode · Inter dengan fallback sistem · tanpa dark mode.
            </p>
        </main>
    </body>
</html>
