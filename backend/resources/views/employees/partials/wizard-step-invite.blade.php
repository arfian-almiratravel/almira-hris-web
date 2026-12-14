@php
    $inviteChecked = filter_var($old['invite_now'] ?? false, FILTER_VALIDATE_BOOLEAN);
    $role = $inviteOptions['role'] ?? 'Employee';
    $expiresInHours = $inviteOptions['expires_in_hours'] ?? 72;
    $fieldError = fn (string $field) => $errors[$field] ?? null;
    $loginEmailErrors = $fieldError('login_email');
@endphp

<section class="space-y-4" aria-labelledby="wizard-invite-heading">
    <div>
        <h3 id="wizard-invite-heading" class="text-[1rem] font-semibold">Akun &amp; undangan</h3>
        <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
            Email login wajib diisi. Undangan hanya dikirim jika Anda mencentang opsi di bawah;
            tidak ada undangan otomatis.
        </p>
    </div>

    @if (! empty($loginEmailErrors))
        <div class="alert alert-danger" role="alert">
            <x-icon name="alert" :size="18" />
            <div class="min-w-0">
                <p class="font-semibold">Email login belum dapat digunakan.</p>
                <p class="mt-1 text-[0.8125rem]">
                    Periksa kembali email, atau gunakan email lain. Membership dan undangan tidak dibuat
                    sampai data valid.
                </p>
            </div>
        </div>
    @endif

    <div class="grid gap-4 md:grid-cols-2">
        <x-form-field
            label="Email login"
            name="login_email"
            type="email"
            :value="$old['login_email'] ?? null"
            :error="$fieldError('login_email')"
            :required="true"
            autocomplete="email"
            placeholder="nama@example.invalid"
            help="Identitas akun (unik global). Bukan email pribadi di langkah sebelumnya."
        />

        <div class="field" role="group" aria-labelledby="login-role-label">
            <span id="login-role-label" class="field-label">Peran akun</span>
            <div class="card-inner flex min-h-[44px] items-center justify-between gap-3 px-3 py-2">
                <span class="text-[0.875rem] font-semibold">{{ $role }}</span>
                <span class="badge badge-neutral">
                    <x-icon name="shield" :size="14" />
                    Tetap
                </span>
            </div>
            <input type="hidden" name="role" value="{{ $role }}">
            <p class="field-help">Peran selalu Employee; wizard tidak dapat menaikkan peran.</p>
        </div>
    </div>

    <div class="card-inner p-4">
        <div class="flex items-start gap-2">
            <input
                id="invite_now"
                name="invite_now"
                type="checkbox"
                value="1"
                class="mt-1 h-4 w-4 flex-shrink-0"
                @checked($inviteChecked)
                @if (! empty($errors['invite_now'])) aria-invalid="true" aria-describedby="invite_now-help invite_now-error" @else aria-describedby="invite_now-help" @endif
            >
            <label for="invite_now" class="min-h-[44px] min-w-0 cursor-pointer">
                <span class="block text-[0.875rem] font-semibold">Kirim undangan sekarang</span>
                <span id="invite_now-help" class="mt-1 block text-[0.8125rem] text-[var(--text-secondary)]">
                    Opsional. Tanpa centang, akun dibuat dengan status menunggu dan undangan dapat
                    dikirim kemudian. Tautan undangan berlaku {{ $expiresInHours }} jam.
                </span>
            </label>
        </div>

        @if (! empty($errors['invite_now']))
            <p id="invite_now-error" class="field-error mt-2">
                <x-icon name="alert" :size="14" />
                <span>{{ implode(' ', (array) $errors['invite_now']) }}</span>
            </p>
        @endif
    </div>

    <div class="alert alert-info" role="note">
        <x-icon name="info" :size="18" />
        <div class="min-w-0">
            <p class="font-semibold">Email login yang sudah ada</p>
            <p class="mt-1 text-[0.8125rem]">
                Jika email sudah dipakai akun global, akun tersebut digunakan ulang dan membership
                tenant ini dibuat tanpa menduplikasi user. Jika email sudah menjadi anggota tenant ini,
                formulir kembali ke langkah ini dengan pesan kesalahan. Akun atau membership nonaktif
                harus diaktifkan lebih dulu melalui pengelolaan akun.
            </p>
            <p class="mt-1 text-[0.8125rem]">
                Wizard tidak membuat password dan tidak menawarkan peran Admin/HR.
            </p>
        </div>
    </div>
</section>
