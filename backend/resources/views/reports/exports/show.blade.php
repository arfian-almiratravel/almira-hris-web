@extends('layouts.app')

@section('content')
    @php
        $detail = $export ?? [];
        $pageError = $pageError ?? null;
        $hasPageError = is_array($pageError) && count($pageError) > 0;
        $jobsHref = $jobsHref ?? route('reports.jobs');
    @endphp

    <div
        class="mx-auto flex max-w-4xl flex-col gap-6"
        data-t15
        data-reports-export
    >
        @include('reports.partials.styles')

        <x-t11.page-header
            eyebrow="Export"
            :title="$title ?? 'Status export'"
            subtitle="Status export dan tautan unduhan. File privat, berumur pendek, dan selalu diperiksa ulang saat diunduh."
            :breadcrumbs="$breadcrumbs ?? []"
        >
            <x-slot:actions>
                <a href="{{ $jobsHref }}" class="btn btn-ghost">
                    <x-icon name="chevron-left" :size="16" />
                    Job & export
                </a>
            </x-slot:actions>
        </x-t11.page-header>

        <x-t11.flash :flash="$flash ?? []" />

        @if ($hasPageError)
            @include('reports.partials.page-error', [
                'pageError' => $pageError,
                'denied' => false,
                'title' => 'Status export tidak dapat dimuat',
            ])
        @else
            @include('reports.partials.export-status', ['export' => $detail])
        @endif
    </div>
@endsection
