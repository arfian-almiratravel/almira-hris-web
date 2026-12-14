{{--
    Wizard shell for the add-employee flow.

    Wraps the shared T09 <x-wizard> without editing it. The scoped style is a
    view-local responsive fix so long Indonesian step labels wrap at 390px
    instead of being truncated by the shared component's `truncate` utility.
--}}
@php
    $steps = $steps ?? [];
    $current = (int) ($current ?? 1);
    $title = $title ?? 'Tambah karyawan';
    $draftNote = $draftNote ?? 'Draft disimpan di sesi server setelah setiap langkah disimpan.';
@endphp

@push('head')
    <style>
        .employee-wizard-progress .wizard-steps .truncate {
            overflow: visible;
            text-overflow: clip;
            white-space: normal;
        }

        .employee-wizard-progress .wizard-step {
            min-width: 0;
            align-items: flex-start;
        }

        @media (max-width: 420px) {
            .employee-wizard-progress .wizard-step {
                flex: 1 1 100%;
            }
        }
    </style>
@endpush

<div class="employee-wizard-progress">
    <x-wizard :steps="$steps" :current="$current" :title="$title" :draft-note="$draftNote">
        {{ $slot }}
    </x-wizard>
</div>
