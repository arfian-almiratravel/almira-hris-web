@php
    $inviteChecked = filter_var($old['invite_now'] ?? false, FILTER_VALIDATE_BOOLEAN);
    $sections = $review['sections'] ?? [];
    $confirmErrors = $errors['confirm'] ?? null;
@endphp

<section class="space-y-4" aria-labelledby="wizard-review-heading">
    <div>
        <h3 id="wizard-review-heading" class="text-[1rem] font-semibold">Review &amp; simpan</h3>
        <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
            Ringkasan berikut dihasilkan server dan bersifat read-only. Periksa sebelum menyimpan.
            Gunakan <strong>Kembali</strong> untuk memperbaiki isian; draft tetap tersimpan.
        </p>
    </div>

    @if (empty($sections))
        <div class="alert alert-warning" role="alert">
            <x-icon name="alert" :size="18" />
            <span>Ringkasan belum tersedia. Lengkapi langkah 1–3 terlebih dahulu.</span>
        </div>
    @else
        <div class="space-y-3">
            @foreach ($sections as $section)
                <section class="card-inner p-4" aria-labelledby="review-{{ $loop->index }}">
                    <h4 id="review-{{ $loop->index }}" class="text-[0.875rem] font-semibold">
                        {{ $section['title'] ?? 'Ringkasan' }}
                    </h4>

                    <dl class="mt-3 grid gap-x-4 gap-y-3 sm:grid-cols-2">
                        @foreach (($section['items'] ?? []) as $item)
                            <div class="min-w-0">
                                <dt class="text-[0.75rem] font-medium text-[var(--text-muted)]">
                                    {{ $item['label'] ?? '' }}
                                </dt>
                                <dd class="mt-0.5 break-words text-[0.875rem] font-medium text-[var(--text-primary)]">
                                    @if (($item['value'] ?? '') === '')
                                        <span class="text-[var(--text-muted)]">—</span>
                                    @else
                                        {{ $item['value'] }}
                                    @endif
                                    @if (! empty($item['masked']))
                                        <span class="sr-only">(data disamarkan)</span>
                                    @endif
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                </section>
            @endforeach
        </div>
    @endif

    <div class="alert {{ $inviteChecked ? 'alert-info' : 'alert-warning' }}" role="status">
        <x-icon :name="$inviteChecked ? 'info' : 'clock'" :size="18" />
        <div class="min-w-0">
            <p class="font-semibold">
                {{ $inviteChecked ? 'Undangan akan dikirim setelah karyawan dibuat.' : 'Undangan tidak akan dikirim otomatis.' }}
            </p>
            <p class="mt-1 text-[0.8125rem]">
                @if ($inviteChecked)
                    Tautan undangan dibuat setelah commit berhasil dan berlaku {{ $inviteOptions['expires_in_hours'] ?? 72 }} jam.
                    Jika pengiriman email gagal, karyawan tetap dibuat dan undangan dapat dikirim ulang.
                @else
                    Akun akan dibuat dengan status menunggu. Anda dapat mengirim undangan dari halaman detail
                    karyawan setelah data tersimpan.
                @endif
            </p>
        </div>
    </div>

    <div class="card-inner p-4">
        <label for="confirm" class="flex min-h-[44px] cursor-pointer items-start gap-2">
            <input
                id="confirm"
                name="confirm"
                type="checkbox"
                value="1"
                class="mt-1 h-4 w-4 flex-shrink-0"
                required
                @if (! empty($confirmErrors)) aria-invalid="true" aria-describedby="confirm-help confirm-error" @else aria-describedby="confirm-help" @endif
            >
            <span class="min-w-0">
                <span class="block text-[0.875rem] font-semibold">Saya sudah memeriksa ringkasan ini</span>
                <span id="confirm-help" class="mt-1 block text-[0.8125rem] text-[var(--text-secondary)]">
                    Menyimpan akan membuat karyawan, data privat, assignment awal, dan akun dalam satu transaksi.
                </span>
            </span>
        </label>

        @if (! empty($confirmErrors))
            <p id="confirm-error" class="field-error mt-2">
                <x-icon name="alert" :size="14" />
                <span>{{ implode(' ', (array) $confirmErrors) }}</span>
            </p>
        @endif
    </div>
</section>
