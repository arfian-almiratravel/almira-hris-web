@props([
    'reversal' => null,
])

@php
    $reversal = is_array($reversal) ? $reversal : null;
@endphp

@if ($reversal)
    <section class="card" aria-labelledby="leave-reversal-heading" data-leave-reversal>
        <h2 id="leave-reversal-heading" class="text-[1rem] font-semibold">Reversal saldo</h2>
        <p class="mt-1 text-[0.8125rem] text-[var(--text-secondary)]">
            Pembatalan setelah approval dibuat sebagai entri kompensasi ledger; debit asli tidak diedit atau dihapus.
        </p>

        <dl class="mt-3 grid grid-cols-2 gap-3 text-[0.8125rem]">
            <div>
                <dt class="text-[0.75rem] text-[var(--text-secondary)]">Ledger</dt>
                <dd class="mt-0.5 font-semibold code">{{ $reversal['ledger_id'] ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-[0.75rem] text-[var(--text-secondary)]">Delta</dt>
                <dd class="mt-0.5 font-semibold tabular">{{ $reversal['delta'] ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-[0.75rem] text-[var(--text-secondary)]">Saldo setelah</dt>
                <dd class="mt-0.5 font-semibold tabular">{{ $reversal['balance_after'] ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-[0.75rem] text-[var(--text-secondary)]">Dibuat</dt>
                <dd class="mt-0.5">{{ $reversal['created_at'] ?? '—' }}</dd>
            </div>
        </dl>
    </section>
@endif
