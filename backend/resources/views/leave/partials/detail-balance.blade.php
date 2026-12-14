@props([
    'balance' => null,
    'policy' => [],
])

@php
    $balance = is_array($balance) ? $balance : null;
    $policy = is_array($policy) ? $policy : [];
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

<section class="card" aria-labelledby="leave-balance-snapshot-heading" data-leave-balance-snapshot>
    <h2 id="leave-balance-snapshot-heading" class="text-[1rem] font-semibold">Saldo saat pengajuan</h2>

    @if ($balance === null)
        <p class="mt-3 text-[0.8125rem] text-[var(--text-secondary)]">
            Snapshot saldo tidak tersedia. Hubungi HR bila Anda memerlukan rincian ledger.
        </p>
    @else
        @php
            $period = $balance['period'] ?? [];
            $unlimited = (bool) ($balance['unlimited'] ?? false);
        @endphp
        <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
            {{ $policy['name'] ?? $balance['policy']['name'] ?? 'Kebijakan cuti' }} ·
            <span class="tabular">{{ $formatDate($period['start_date'] ?? null) }}–{{ $formatDate($period['end_date'] ?? null) }}</span>
        </p>

        <dl class="mt-4 grid grid-cols-2 gap-3 text-[0.8125rem]">
            <div>
                <dt class="text-[0.75rem] text-[var(--text-secondary)]">Saldo ledger</dt>
                <dd class="mt-0.5 text-[1.125rem] font-normal tabular">{{ $unlimited ? 'Tidak terbatas' : $formatNumber($balance['ledger_balance'] ?? null) }}</dd>
            </div>
            <div>
                <dt class="text-[0.75rem] text-[var(--text-secondary)]">Menunggu</dt>
                <dd class="mt-0.5 text-[1.125rem] font-normal tabular">{{ $formatNumber($balance['pending_quantity'] ?? null) }}</dd>
            </div>
            <div>
                <dt class="text-[0.75rem] text-[var(--text-secondary)]">Dapat diajukan</dt>
                <dd class="mt-0.5 font-semibold tabular">{{ $unlimited ? 'Tidak terbatas' : $formatNumber($balance['available_to_request'] ?? null) }}</dd>
            </div>
            <div>
                <dt class="text-[0.75rem] text-[var(--text-secondary)]">Terpakai</dt>
                <dd class="mt-0.5 font-semibold tabular">{{ $formatNumber($balance['used'] ?? null) }}</dd>
            </div>
        </dl>

        @if ($unlimited)
            <p class="mt-3 text-[0.75rem] text-[var(--text-secondary)]">
                <x-icon name="info" :size="13" class="inline align-[-2px]" />
                Kebijakan tanpa batas saldo; pemakaian tetap dicatat di ledger.
            </p>
        @endif
    @endif
</section>
