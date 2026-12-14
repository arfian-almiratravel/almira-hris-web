@extends('layouts.app')

@section('content')
    @php
        $colorTokens = [
            ['token' => '--canvas', 'hex' => '#F3F4F1', 'use' => 'Latar aplikasi'],
            ['token' => '--surface', 'hex' => '#FFFFFF', 'use' => 'Card & dialog'],
            ['token' => '--surface-subtle', 'hex' => '#F7F7F5', 'use' => 'Header tabel'],
            ['token' => '--border', 'hex' => '#E8E9E5', 'use' => 'Garis & border'],
            ['token' => '--text-primary', 'hex' => '#1C1C1C', 'use' => 'Teks utama'],
            ['token' => '--text-secondary', 'hex' => '#62645F', 'use' => 'Metadata'],
            ['token' => '--text-muted', 'hex' => '#71736E', 'use' => 'Tersier'],
            ['token' => '--accent', 'hex' => '#C94318', 'use' => 'Aksen selektif'],
            ['token' => '--accent-bright', 'hex' => '#EB5A2B', 'use' => 'Meter/chart'],
            ['token' => '--accent-soft', 'hex' => '#FCEDE7', 'use' => 'Latar aksen'],
            ['token' => '--success', 'hex' => '#23744B', 'use' => 'Berhasil'],
            ['token' => '--success-soft', 'hex' => '#E9F5ED', 'use' => 'Latar berhasil'],
            ['token' => '--danger', 'hex' => '#B8323D', 'use' => 'Gagal/destruktif'],
            ['token' => '--danger-soft', 'hex' => '#FCEBED', 'use' => 'Latar gagal'],
            ['token' => '--warning', 'hex' => '#946000', 'use' => 'Perhatian'],
            ['token' => '--warning-soft', 'hex' => '#FFF3DD', 'use' => 'Latar perhatian'],
            ['token' => '--neutral', 'hex' => '#62645F', 'use' => 'Netral'],
            ['token' => '--neutral-soft', 'hex' => '#F0F1EE', 'use' => 'Latar netral'],
        ];
        $spaceTokens = [1 => 4, 2 => 8, 3 => 12, 4 => 16, 5 => 20, 6 => 24, 8 => 32, 10 => 40];
        $radiusTokens = [
            '--radius-input' => '12px',
            '--radius-card-inner' => '12px',
            '--radius-card' => '16px',
            '--radius-pill' => '999px',
        ];
    @endphp

    <div class="mx-auto flex max-w-6xl flex-col gap-8">
        {{-- ---------------------------------------------------------------- --}}
        {{-- Intro                                                            --}}
        {{-- ---------------------------------------------------------------- --}}
        <header class="flex flex-col gap-3">
            <p class="eyebrow">Design system · R1</p>
            <h1 class="text-[1.625rem] font-semibold leading-tight tracking-tight md:text-[1.75rem]">
                Katalog komponen Almira HRIS
            </h1>
            <p class="max-w-3xl text-[0.875rem] leading-relaxed text-[var(--text-secondary)]">
                Halaman statis untuk meninjau token, komponen Blade reusable, dan seluruh state
                (default, hover, focus, disabled, loading, empty, error). Tidak ada data domain atau
                query database di view ini; semua baris adalah data sintetis.
            </p>
            <div class="flex flex-wrap gap-2">
                <span class="badge badge-success">
                    <x-icon name="check-circle" :size="14" />
                    Light mode
                </span>
                <span class="badge badge-neutral">
                    <x-icon name="file" :size="14" />
                    Inter + fallback sistem
                </span>
                <span class="badge badge-neutral">
                    <x-icon name="calendar" :size="14" />
                    Viewport 390 / 768 / desktop
                </span>
                <span class="badge badge-accent">
                    <x-icon name="shield" :size="14" />
                    Server tetap otoritatif
                </span>
            </div>
            <nav aria-label="Navigasi katalog" class="card-inner flex flex-wrap gap-2 p-3">
                @foreach ([
                    'tokens' => 'Token & tipografi',
                    'shell' => 'Shell & navigasi',
                    'buttons' => 'Tombol & badge',
                    'forms' => 'Formulir',
                    'filters' => 'Filter',
                    'tables' => 'Tabel',
                    'wizard' => 'Wizard',
                    'attachments' => 'Lampiran',
                    'timeline' => 'Timeline',
                    'jobs' => 'Status pekerjaan',
                    'dialogs' => 'Dialog',
                    'states' => 'Empty & error',
                ] as $anchor => $label)
                    <a href="#{{ $anchor }}" class="btn btn-outline btn-sm">{{ $label }}</a>
                @endforeach
            </nav>
        </header>

        {{-- ---------------------------------------------------------------- --}}
        {{-- Tokens                                                           --}}
        {{-- ---------------------------------------------------------------- --}}
        <section id="tokens" class="card" aria-labelledby="tokens-heading">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h2 id="tokens-heading" class="text-[1.125rem] font-semibold">Token &amp; tipografi</h2>
                    <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                        Nilai persis dari <code class="code">resources/css/tokens.css</code>. Tidak ada dark mode.
                    </p>
                </div>
                <span class="badge badge-neutral">18 warna</span>
            </div>

            <h3 class="mt-5 text-[0.875rem] font-semibold text-[var(--text-secondary)]">Warna</h3>
            <ul class="mt-2 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6" aria-label="Token warna">
                @foreach ($colorTokens as $color)
                    <li class="rounded-[var(--radius-card-inner)] border border-[var(--border)] bg-[var(--surface)] p-2">
                        <span
                            class="block h-10 rounded-[8px] border border-[var(--border)]"
                            style="background-color: {{ $color['hex'] }}"
                            aria-hidden="true"
                        ></span>
                        <span class="mt-2 block truncate text-[0.75rem] font-semibold">{{ $color['token'] }}</span>
                        <span class="block text-[0.6875rem] text-[var(--text-secondary)]">{{ $color['hex'] }}</span>
                        <span class="block truncate text-[0.6875rem] text-[var(--text-muted)]">{{ $color['use'] }}</span>
                    </li>
                @endforeach
            </ul>

            <div class="mt-6 grid gap-6 lg:grid-cols-2">
                <div>
                    <h3 class="text-[0.875rem] font-semibold text-[var(--text-secondary)]">Skala tipografi</h3>
                    <div class="mt-2 space-y-3">
                        <p class="metric-value text-[2.25rem] leading-[1.15] tracking-[-0.035em]">1.482 <span class="text-[1rem] text-[var(--text-secondary)]">karyawan</span></p>
                        <p class="text-[1.625rem] font-semibold leading-tight tracking-[-0.025em]">Judul halaman</p>
                        <p class="text-[1.125rem] font-semibold leading-snug">Judul bagian</p>
                        <p class="text-[0.875rem]">Body 14px — teks isi standar dengan line-height 1.5.</p>
                        <p class="text-[0.75rem] text-[var(--text-secondary)]">Caption 12px — metadata dan bantuan.</p>
                    </div>
                </div>

                <div>
                    <h3 class="text-[0.875rem] font-semibold text-[var(--text-secondary)]">Spacing 4px</h3>
                    <ul class="mt-2 space-y-2" aria-label="Token spacing">
                        @foreach ($spaceTokens as $step => $px)
                            <li class="flex items-center gap-3 text-[0.75rem]">
                                <span class="w-16 shrink-0 text-[var(--text-secondary)]">space-{{ $step }}</span>
                                <span class="h-2 rounded-full bg-[var(--accent-bright)]" style="width: {{ $px * 3 }}px" aria-hidden="true"></span>
                                <span class="tabular text-[var(--text-muted)]">{{ $px }}px</span>
                            </li>
                        @endforeach
                    </ul>

                    <h3 class="mt-4 text-[0.875rem] font-semibold text-[var(--text-secondary)]">Radius &amp; bayangan</h3>
                    <div class="mt-2 flex flex-wrap gap-2 text-[0.75rem]">
                        @foreach ($radiusTokens as $token => $value)
                            <span class="rounded-[var(--radius-card-inner)] border border-[var(--border)] px-3 py-2">
                                {{ $token }} <span class="text-[var(--text-muted)]">{{ $value }}</span>
                            </span>
                        @endforeach
                        <span class="rounded-[var(--radius-card-inner)] bg-[var(--surface)] px-3 py-2 shadow-[var(--shadow-overlay)]">
                            --shadow-overlay
                        </span>
                    </div>
                </div>
            </div>
        </section>

        {{-- ---------------------------------------------------------------- --}}
        {{-- Shell & navigation                                               --}}
        {{-- ---------------------------------------------------------------- --}}
        <section id="shell" class="card" aria-labelledby="shell-heading">
            <h2 id="shell-heading" class="text-[1.125rem] font-semibold">Shell &amp; navigasi</h2>
            <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                Layout aktif sudah memakai <code class="code">&lt;x-app-shell&gt;</code>: skip link, konteks
                tenant/akun, nav berkelompok, <code class="code">aria-current</code> untuk rute aktif, dan
                item permission-aware (item <em>Audit</em> disembunyikan lewat prop).
            </p>

            <div class="mt-4 grid gap-4 lg:grid-cols-2">
                <div class="rounded-[var(--radius-card-inner)] border border-[var(--border)] bg-[var(--surface-subtle)] p-3">
                    <div class="flex gap-3">
                        <div class="w-40 shrink-0 rounded-[var(--radius-card-inner)] border border-[var(--border)] bg-[var(--surface)] p-2">
                            <p class="nav-group-title">Menu</p>
                            <a href="#shell" class="nav-item mb-1" aria-current="page">
                                <x-icon name="inbox" :size="16" />
                                <span>Katalog</span>
                            </a>
                            <a href="#shell" class="nav-item mb-1">
                                <x-icon name="user" :size="16" />
                                <span>Karyawan</span>
                            </a>
                            <a href="#shell" class="nav-item" aria-disabled="true" tabindex="-1">
                                <x-icon name="calendar" :size="16" />
                                <span>Absensi</span>
                            </a>
                        </div>
                        <div class="min-w-0 flex-1 rounded-[var(--radius-card-inner)] border border-[var(--border)] bg-[var(--surface)]">
                            <div class="border-b border-[var(--border)] px-3 py-2 text-[0.75rem] text-[var(--text-secondary)]">
                                Header atas · konteks tenant
                            </div>
                            <div class="p-3">
                                <div class="h-3 w-2/3 rounded-full bg-[var(--neutral-soft)]" aria-hidden="true"></div>
                                <div class="mt-2 h-3 w-1/2 rounded-full bg-[var(--neutral-soft)]" aria-hidden="true"></div>
                            </div>
                        </div>
                    </div>
                    <p class="mt-2 field-help">Anatomi shell (statis) — state aktif, default, dan disabled.</p>
                </div>

                <div class="space-y-2">
                    <h3 class="text-[0.875rem] font-semibold">State item navigasi</h3>
                    <ul class="space-y-1">
                        <li><span class="nav-item" aria-current="page"><x-icon name="dot" :size="16" /> Aktif (aria-current)</span></li>
                        <li><span class="nav-item"><x-icon name="dot" :size="16" /> Default</span></li>
                        <li><span class="nav-item" aria-disabled="true"><x-icon name="dot" :size="16" /> Disabled</span></li>
                    </ul>
                    <p class="field-help">
                        Keyboard: Tab melewati setiap item; skip link memindahkan fokus ke
                        <code class="code">#main-content</code>. Di viewport &lt; 768px sidebar menjadi
                        off-canvas dengan tombol menu dan scrim.
                    </p>
                </div>
            </div>
        </section>

        {{-- ---------------------------------------------------------------- --}}
        {{-- Buttons & badges                                                 --}}
        {{-- ---------------------------------------------------------------- --}}
        <section id="buttons" class="card" aria-labelledby="buttons-heading">
            <h2 id="buttons-heading" class="text-[1.125rem] font-semibold">Tombol &amp; badge</h2>
            <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                Target sentuh minimal 44px, focus-visible 2px offset 2px, disabled tetap terbaca.
                Tombol tidak pernah menjadi pengganti otorisasi server.
            </p>

            <div class="mt-4 grid gap-5 lg:grid-cols-2">
                <div>
                    <h3 class="text-[0.875rem] font-semibold">Varian</h3>
                    <div class="mt-2 flex flex-wrap items-center gap-2">
                        <button type="button" class="btn btn-primary">Simpan</button>
                        <button type="button" class="btn btn-secondary">Batal</button>
                        <button type="button" class="btn btn-accent">Aksi aksen</button>
                        <button type="button" class="btn btn-outline">Filter</button>
                        <button type="button" class="btn btn-ghost"><x-icon name="search" :size="16" /> Cari</button>
                        <button type="button" class="btn btn-danger"><x-icon name="trash" :size="16" /> Hapus</button>
                    </div>

                    <h3 class="mt-4 text-[0.875rem] font-semibold">State</h3>
                    <div class="mt-2 flex flex-wrap items-center gap-2">
                        <button type="button" class="btn btn-secondary">Default</button>
                        <button type="button" class="btn btn-secondary" disabled>Disabled</button>
                        <button type="button" class="btn btn-primary" data-demo-loading>
                            <x-icon name="refresh" :size="16" />
                            Simulasikan loading
                        </button>
                        <a href="#buttons" class="btn btn-outline">
                            <x-icon name="chevron-right" :size="16" /> Tautan
                        </a>
                    </div>
                    <p class="field-help mt-2">
                        Hover/active diwakili perubahan tone; fokus gunakan Tab. Loading memakai
                        <code class="code">aria-busy</code> dan spinner yang menghormati reduced motion.
                    </p>
                </div>

                <div>
                    <h3 class="text-[0.875rem] font-semibold">Status badge (label + ikon, bukan warna saja)</h3>
                    <div class="mt-2 flex flex-wrap gap-2">
                        @foreach ($statuses as $status)
                            <x-status-badge :status="$status['status']" :label="$status['label']" />
                        @endforeach
                    </div>

                    <h3 class="mt-4 text-[0.875rem] font-semibold">Alert</h3>
                    <div class="mt-2 space-y-2">
                        <div class="alert alert-success" role="status">
                            <x-icon name="check-circle" :size="16" />
                            <span>Perubahan berhasil disimpan.</span>
                        </div>
                        <div class="alert alert-warning" role="status">
                            <x-icon name="alert" :size="16" />
                            <span>Periode absensi mendekati batas penguncian.</span>
                        </div>
                        <div class="alert alert-danger" role="alert">
                            <x-icon name="x-circle" :size="16" />
                            <span>Tindakan ditolak oleh kebijakan server.</span>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- ---------------------------------------------------------------- --}}
        {{-- Forms                                                            --}}
        {{-- ---------------------------------------------------------------- --}}
        <section id="forms" class="card" aria-labelledby="forms-heading">
            <h2 id="forms-heading" class="text-[1.125rem] font-semibold">FormField &amp; ringkasan error</h2>
            <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                Label terasosiasi, <code class="code">aria-describedby</code> untuk bantuan/error,
                <code class="code">aria-invalid</code>, ringkasan error di atas, dan fokus kembali ke ringkasan.
                Validasi server tetap otoritatif.
            </p>

            <div class="mt-4 grid gap-5 lg:grid-cols-2">
                <form action="#" method="get" class="space-y-4" data-demo-form data-submit-guard aria-describedby="form-errors">
                    <x-form-error-summary
                        :errors="$fieldErrors"
                        :field-id-map="$fieldIdMap"
                        id="form-errors"
                    />

                    <x-form-field
                        label="Nama lengkap"
                        name="full_name"
                        id="full_name"
                        value="Ayu Lestari"
                        help="Sesuai dokumen identitas."
                        :error="$fieldErrors['full_name'] ?? null"
                        required
                    />

                    <x-form-field
                        label="Email"
                        name="email"
                        id="contact_email"
                        type="email"
                        value="ayu@example"
                        help="Dipakai untuk undangan."
                        :error="$fieldErrors['email'] ?? null"
                        required
                    />

                    <x-form-field
                        label="Unit"
                        name="unit"
                        id="unit"
                        type="select"
                        value="people"
                        :options="['people' => 'People Ops', 'finance' => 'Finance', 'eng' => 'Engineering']"
                        required
                    />

                    <x-form-field
                        label="Catatan"
                        name="notes"
                        id="notes"
                        type="textarea"
                        placeholder="Opsional"
                        help="Maksimal 500 karakter."
                    />

                    <x-form-field
                        label="NIP lama (read-only)"
                        name="legacy_nip"
                        id="legacy_nip"
                        value="NIP-000123"
                        readonly
                        help="Tidak dapat diubah dari formulir ini."
                    />

                    <x-form-field
                        label="Field disabled"
                        name="disabled_demo"
                        id="disabled_demo"
                        value="Tidak aktif"
                        disabled
                    />

                    <div class="flex flex-wrap gap-2">
                        <button type="submit" class="btn btn-primary" data-busy-label="Menyimpan…">Simpan</button>
                        <button type="reset" class="btn btn-secondary">Reset</button>
                    </div>
                </form>

                <div class="space-y-4">
                    <h3 class="text-[0.875rem] font-semibold">State field</h3>
                    <div class="space-y-3">
                        <x-form-field label="Default" name="demo_default" id="demo_default" placeholder="Placeholder" help="Bantuan singkat." />
                        <x-form-field label="Error inline" name="demo_error" id="demo_error" value="Nilai tidak valid" :error="['Nilai harus berupa angka positif.']" />
                        <x-form-field label="Disabled" name="demo_disabled" id="demo_disabled" value="Tidak dapat diubah" disabled />
                    </div>
                    <p class="field-help">
                        Semua kontrol minimal 40px (44px di layar kecil). Cincin fokus tidak dihapus.
                    </p>
                </div>
            </div>
        </section>

        {{-- ---------------------------------------------------------------- --}}
        {{-- Filters                                                          --}}
        {{-- ---------------------------------------------------------------- --}}
        <section id="filters" class="card" aria-labelledby="filters-heading">
            <h2 id="filters-heading" class="text-[1.125rem] font-semibold">FilterBar</h2>
            <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                State disimpan di URL, tanpa PII. Input pencarian memakai debounce dan mengumumkan hasil
                ke live region. Daftar di bawah adalah demo klien statis; daftar nyata difilter server-side.
            </p>

            <div class="mt-4" data-filter-demo>
                <x-filter-bar
                    action="{{ route('design-system.index') }}"
                    :fields="$filterFields"
                    :count="count($catalogComponents)"
                    timezone="Asia/Jakarta"
                />

                <ul class="mt-3 divide-y divide-[var(--border)] rounded-[var(--radius-card-inner)] border border-[var(--border)] bg-[var(--surface)]" aria-label="Daftar komponen">
                    @foreach ($catalogComponents as $component)
                        <li
                            class="flex flex-wrap items-center justify-between gap-2 px-4 py-3"
                            data-filter-row
                            data-filter-value="{{ strtolower($component['name'] . ' ' . $component['category'] . ' ' . $component['keywords']) }}"
                        >
                            <span class="text-[0.8125rem] font-semibold">{{ $component['name'] }}</span>
                            <span class="badge badge-neutral">{{ $component['category'] }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>

        {{-- ---------------------------------------------------------------- --}}
        {{-- Tables                                                           --}}
        {{-- ---------------------------------------------------------------- --}}
        <section id="tables" class="space-y-4" aria-labelledby="tables-heading">
            <div class="card">
                <h2 id="tables-heading" class="text-[1.125rem] font-semibold">DataTable</h2>
                <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                    Pagination/sort server-side (dummy), header subtle, baris 46px, scroll horizontal
                    terarah dengan <code class="code">role="region"</code> + <code class="code">tabindex="0"</code>,
                    dan aksi tidak terpotong. Status memakai label + ikon.
                </p>
            </div>

            <x-data-table
                caption="Contoh direktori karyawan sintetis"
                :columns="$tableColumns"
                :rows="$tableRows"
                :pagination="$pagination"
            />

            <div class="grid gap-4 lg:grid-cols-3">
                <div class="space-y-2">
                    <h3 class="text-[0.875rem] font-semibold">Loading skeleton</h3>
                    <x-data-table :columns="$tableColumns" loading />
                </div>
                <div class="space-y-2">
                    <h3 class="text-[0.875rem] font-semibold">Empty</h3>
                    <x-data-table
                        :columns="$tableColumns"
                        :rows="[]"
                        empty-title="Belum ada karyawan"
                        empty-description="Tambahkan karyawan pertama atau ubah filter yang aktif."
                        empty-action-label="Tambah karyawan"
                        empty-action-href="#forms"
                    />
                </div>
                <div class="space-y-2">
                    <h3 class="text-[0.875rem] font-semibold">Error server</h3>
                    <x-data-table
                        :columns="$tableColumns"
                        :rows="[]"
                        error="Layanan direktori tidak merespons (contoh 503). Data lama tidak disembunyikan."
                        retry-href="#tables"
                    />
                </div>
            </div>
        </section>

        {{-- ---------------------------------------------------------------- --}}
        {{-- Wizard                                                           --}}
        {{-- ---------------------------------------------------------------- --}}
        <section id="wizard" class="space-y-3" aria-labelledby="wizard-demo-heading">
            <div class="card">
                <h2 id="wizard-demo-heading" class="text-[1.125rem] font-semibold">Wizard</h2>
                <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                    Progres + <code class="code">aria-current="step"</code>, kembali mempertahankan draf,
                    dan review sebelum commit. Langkah selesai ditandai ikon centang, bukan warna saja.
                </p>
            </div>

            <x-wizard :steps="$wizardSteps" :current="3" title="Tambah karyawan (contoh)">
                <div class="grid gap-3 md:grid-cols-2">
                    <x-form-field label="Nama lengkap" name="wizard_name" id="wizard_name" value="Citra Dewi" required />
                    <x-form-field label="Jabatan" name="wizard_job" id="wizard_job" type="select" value="eng" :options="['eng' => 'Engineer', 'lead' => 'Lead', 'hr' => 'HR Specialist']" required />
                    <x-form-field label="Peran" name="wizard_role" id="wizard_role" type="select" value="employee" :options="['employee' => 'Employee', 'manager' => 'Manager', 'hr' => 'HR']" required />
                    <x-form-field label="Tanggal bergabung" name="wizard_join" id="wizard_join" type="date" value="2026-01-05" required />
                </div>
                <p class="alert alert-info mt-3" role="status">
                    <x-icon name="info" :size="16" />
                    <span>Tinjau ringkasan sebelum mengirim undangan. Undangan bersifat eksplisit, bukan otomatis.</span>
                </p>

                <x-slot:actions>
                    <button type="button" class="btn btn-outline" data-demo-action="Kembali ke langkah sebelumnya">
                        <x-icon name="chevron-left" :size="16" /> Kembali
                    </button>
                    <button type="button" class="btn btn-secondary" data-demo-action="Draf disimpan">
                        Simpan draf
                    </button>
                    <button type="button" class="btn btn-primary" data-demo-action="Lanjut ke tinjauan">
                        Lanjut ke tinjauan
                    </button>
                </x-slot:actions>
            </x-wizard>
        </section>

        {{-- ---------------------------------------------------------------- --}}
        {{-- Attachments                                                      --}}
        {{-- ---------------------------------------------------------------- --}}
        <section id="attachments" class="card" aria-labelledby="attachments-heading">
            <h2 id="attachments-heading" class="text-[1.125rem] font-semibold">AttachmentPicker</h2>
            <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                Count/size/type feedback, progres unggah, retry, status karantina, dan hapus draf.
                File <em>rejected</em> tidak dapat diunduh sampai lolos pemindaian.
            </p>

            <div class="mt-4">
                <x-attachment-picker id="demo-attachments" :files="$attachments" />
            </div>
        </section>

        {{-- ---------------------------------------------------------------- --}}
        {{-- Approval timeline                                                --}}
        {{-- ---------------------------------------------------------------- --}}
        <section id="timeline" class="grid gap-4 lg:grid-cols-2" aria-labelledby="timeline-heading">
            <x-approval-timeline :steps="$approvalSteps" />
            <div class="card">
                <h2 id="timeline-heading" class="text-[1.125rem] font-semibold">ApprovalTimeline</h2>
                <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                    Langkah, aktor, keputusan, waktu, dan alasan. Aktor delegasi ditandai
                    <strong>“atas nama”</strong>. Status memakai ikon + label. Visibilitas detail
                    mengikuti scope policy, bukan hanya tampilan.
                </p>
                <ul class="mt-3 space-y-2 text-[0.8125rem] text-[var(--text-secondary)]">
                    <li class="flex items-start gap-2"><x-icon name="check-circle" :size="16" /> Setujui/tolak berulang tidak menggandakan ledger.</li>
                    <li class="flex items-start gap-2"><x-icon name="shield" :size="16" /> Self-approval dan delegasi kedaluwarsa ditolak server.</li>
                    <li class="flex items-start gap-2"><x-icon name="clock" :size="16" /> Waktu tampil mengikuti timezone tenant (contoh statis).</li>
                </ul>
            </div>
        </section>

        {{-- ---------------------------------------------------------------- --}}
        {{-- Job status                                                       --}}
        {{-- ---------------------------------------------------------------- --}}
        <section id="jobs" class="card" aria-labelledby="jobs-heading">
            <h2 id="jobs-heading" class="text-[1.125rem] font-semibold">JobStatus</h2>
            <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                State antre/berjalan/berhasil/gagal dengan ID korelasi. Tombol coba ulang hanya muncul
                bila izin mengizinkan; menyembunyikan tombol bukan otorisasi.
            </p>
            <div class="mt-4">
                <x-job-status :jobs="$jobs" title="Contoh antrean" />
            </div>
        </section>

        {{-- ---------------------------------------------------------------- --}}
        {{-- Dialogs                                                          --}}
        {{-- ---------------------------------------------------------------- --}}
        <section id="dialogs" class="card" aria-labelledby="dialogs-heading">
            <h2 id="dialogs-heading" class="text-[1.125rem] font-semibold">Dialog &amp; konfirmasi</h2>
            <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                Native <code class="code">&lt;dialog&gt;</code> dengan focus trap, Escape, klik backdrop,
                pengembalian fokus ke pemicu, aksi/resource spesifik, dan double-submit guard pada form
                konfirmasi nyata. Form konfirmasi membawa hidden field non-CSRF dan alasan penolakan wajib.
                Buka <code class="code">?dialog=open</code> untuk state dialog terbuka (tanpa JS konten
                dialog tetap tampil inline).
            </p>

            <div class="mt-4 flex flex-wrap gap-2">
                <x-confirm-dialog
                    id="confirm-demo-danger"
                    title="Hapus lampiran draf?"
                    description="Tindakan ini menghapus lampiran dari draf pengajuan, bukan dari server."
                    trigger-label="Hapus lampiran (contoh)"
                    trigger-class="btn btn-danger"
                    action-label="Hapus lampiran"
                    resource="Lampiran cuti Ayu Lestari"
                    :count="3"
                />

                <x-confirm-dialog
                    id="confirm-demo-primary"
                    title="Setujui pengajuan?"
                    description="Persetujuan final akan mendebit ledger tepat satu kali."
                    trigger-label="Setujui (contoh)"
                    trigger-class="btn btn-secondary"
                    action-label="Setujui"
                    tone="primary"
                    resource="Pengajuan cuti LR-204"
                />

                <x-confirm-dialog
                    id="confirm-demo-reject"
                    title="Tolak pengajuan cuti?"
                    description="Alasan penolakan wajib dan dikirim bersama ID pengajuan."
                    trigger-label="Tolak pengajuan (contoh)"
                    trigger-class="btn btn-outline"
                    action-label="Tolak pengajuan"
                    resource="Pengajuan cuti LR-204"
                    :hidden-fields="['leave_request_id' => 'LR-204', 'decision' => 'rejected']"
                    :reason="true"
                    :reason-required="true"
                    reason-label="Alasan penolakan"
                    reason-name="rejection_reason"
                    :reason-error="'Alasan penolakan wajib diisi.'"
                    :auto-open="$openDialog"
                />

                <button type="button" class="btn btn-outline" data-dialog-open="modal-demo" aria-haspopup="dialog">
                    <x-icon name="file" :size="16" /> Buka modal detail
                </button>
            </div>

            <x-modal
                id="modal-demo"
                title="Detail pekerjaan"
                description="ID korelasi job_01JQ8Z9F1B2N7D"
            >
                <p class="text-[0.8125rem] text-[var(--text-secondary)]">
                    Modal generik untuk detail read-only. Fokus terperangkap selama terbuka dan kembali
                    ke tombol pemicu setelah ditutup.
                </p>
                <dl class="mt-3 grid grid-cols-2 gap-2 text-[0.8125rem]">
                    <dt class="text-[var(--text-secondary)]">Status</dt>
                    <dd><x-status-badge status="success" label="Berhasil" /></dd>
                    <dt class="text-[var(--text-secondary)]">Durasi</dt>
                    <dd class="tabular">1.8 detik</dd>
                </dl>

                <x-slot:footer>
                    <button type="button" class="btn btn-secondary" data-dialog-close>Tutup</button>
                </x-slot:footer>
            </x-modal>
        </section>

        {{-- ---------------------------------------------------------------- --}}
        {{-- Empty & error states                                             --}}
        {{-- ---------------------------------------------------------------- --}}
        <section id="states" class="grid gap-4 lg:grid-cols-2" aria-labelledby="states-heading">
            <div class="card">
                <h2 id="states-heading" class="text-[1.125rem] font-semibold">EmptyState</h2>
                <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">Pesan jelas + aksi pemulihan.</p>
                <x-empty-state
                    class="mt-2"
                    title="Belum ada pengajuan"
                    description="Pengajuan cuti yang Anda buat akan muncul di sini."
                    action-label="Buat pengajuan"
                    action-href="#forms"
                />
            </div>

            <div class="card">
                <h2 class="text-[1.125rem] font-semibold">ErrorState</h2>
                <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                    Tidak menyembunyikan error server; sertakan pemulihan dan ID korelasi.
                </p>
                <x-error-state
                    class="mt-2"
                    title="Gagal memuat data"
                    description="Permintaan tidak dapat diproses. Coba lagi atau hubungi admin bila berulang."
                    correlation="req_01JQ90A5C8P3RE"
                    retry-action="Muat ulang data (demo)"
                />
            </div>
        </section>

        <footer class="pb-4 text-center text-[0.75rem] text-[var(--text-secondary)]">
            Katalog statis T09 · tidak ada data domain nyata · light mode saja.
        </footer>
    </div>
@endsection
