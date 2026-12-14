@props([
    'balances' => [],
    'loading' => false,
    'title' => 'Saldo cuti',
])

@php
    $balanceTypeLabels = [
        'fixed' => 'Tahun kalender',
        'anniversary' => 'Anniversary',
        'unlimited' => 'Tanpa batas',
    ];

    $formatNumber = static function ($value): string {
        if ($value === null || $value === '') {
            return '—';
        }

        return is_numeric($value) ? rtrim(rtrim(number_format((float) $value, 2, ',', '.'), '0'), ',') : (string) $value;
    };

    $formatDate = static function ($value): string {
        if (! $value) {
            return '—';
        }

        $timestamp = strtotime((string) $value);

        return $timestamp ? date('d-m-Y', $timestamp) : (string) $value;
    };
@endphp

<section class="space-y-3" aria-labelledby="leave-balance-heading" data-leave-balances @if ($loading) aria-busy="true" @endif>
    <div class="flex flex-wrap items-end justify-between gap-2">
        <div>
            <h2 id="leave-balance-heading" class="text-[1rem] font-semibold">{{ $title }}</h2>
            <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
                Saldo berasal dari ledger server. Halaman ini hanya menampilkan nilai; tidak menghitung saldo atau eligibility.
            </p>
        </div>
        <span class="badge badge-neutral">
            <x-icon name="calendar" :size="14" />
            Unit hari
        </span>
    </div>

    @if ($loading)
        <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3" role="status" aria-live="polite">
            @for ($i = 0; $i < 3; $i++)
                <div class="card">
                    <span class="skeleton" style="width: 45%"></span>
                    <span class="skeleton mt-3" style="width: 70%"></span>
                    <span class="skeleton mt-2" style="width: 55%"></span>
                </div>
            @endfor
            <p class="sr-only">Memuat saldo cuti.</p>
        </div>
    @elseif (count($balances) === 0)
        <div class="card-inner p-4" role="status">
            <p class="text-[0.8125rem] text-[var(--text-secondary)]">
                Belum ada saldo cuti yang dapat ditampilkan. Hubungi HR bila Anda merasa ini keliru.
            </p>
        </div>
    @else
        <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($balances as $balance)
                @php
                    $policy = $balance['policy'] ?? [];
                    $period = $balance['period'] ?? [];
                    $unlimited = (bool) ($balance['unlimited'] ?? false);
                    $balanceType = $policy['balance_type'] ?? 'fixed';
                    $policyId = $policy['id'] ?? ('policy-' . $loop->index);
                @endphp

                <article class="card" data-balance-policy="{{ $policyId }}">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div class="min-w-0">
                            <h3 class="truncate text-[0.9375rem] font-semibold">{{ $policy['name'] ?? 'Kebijakan cuti' }}</h3>
                            <p class="mt-0.5 text-[0.75rem] text-[var(--text-secondary)]">
                                {{ $policy['code'] ?? '—' }} · {{ $balanceTypeLabels[$balanceType] ?? $balanceType }}
                            </p>
                        </div>
                        <x-status-badge status="neutral" :label="$policy['unit'] ?? 'day'" />
                    </div>

                    <p class="mt-3 text-[0.75rem] text-[var(--text-secondary)]">
                        Periode <span class="tabular">{{ $formatDate($period['start_date'] ?? null) }}–{{ $formatDate($period['end_date'] ?? null) }}</span>
                    </p>

                    <dl class="mt-3 grid grid-cols-2 gap-3 text-[0.8125rem]">
                        <div>
                            <dt class="text-[0.75rem] text-[var(--text-secondary)]">Saldo ledger</dt>
                            <dd class="mt-0.5 text-[1.125rem] font-normal tabular" data-balance-value="ledger">
                                {{ $unlimited ? 'Tidak terbatas' : $formatNumber($balance['ledger_balance'] ?? null) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-[0.75rem] text-[var(--text-secondary)]">Menunggu persetujuan</dt>
                            <dd class="mt-0.5 text-[1.125rem] font-normal tabular" data-balance-value="pending">
                                {{ $formatNumber($balance['pending_quantity'] ?? null) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-[0.75rem] text-[var(--text-secondary)]">Dapat diajukan</dt>
                            <dd class="mt-0.5 font-semibold tabular" data-balance-value="available">
                                {{ ($unlimited || ($balance['available_to_request'] ?? null) === null) ? 'Tidak terbatas' : $formatNumber($balance['available_to_request']) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-[0.75rem] text-[var(--text-secondary)]">Terpakai</dt>
                            <dd class="mt-0.5 font-semibold tabular" data-balance-value="used">
                                {{ $formatNumber($balance['used'] ?? null) }}
                            </dd>
                        </div>
                    </dl>

                    @if ($unlimited)
                        <p class="mt-3 text-[0.75rem] text-[var(--text-secondary)]">
                            <x-icon name="info" :size="13" class="inline align-[-2px]" />
                            Tanpa batas saldo; pemakaian tetap dicatat di ledger.
                        </p>
                    @endif

                    @if (! empty($balance['last_updated']))
                        <p class="mt-2 text-[0.6875rem] text-[var(--text-muted)]">
                            Diperbarui {{ $balance['last_updated'] }}
                        </p>
                    @endif
                </article>
            @endforeach
        </div>
    @endif
</section>
