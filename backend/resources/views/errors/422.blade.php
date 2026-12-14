@extends('layouts.app')

@section('content')
    @include('errors.partials.standard', [
        'code' => 422,
        'eyebrow' => 'Kesalahan 422',
        'title' => 'Permintaan tidak valid',
        'subtitle' => 'Server menolak parameter query yang tidak dikenal atau di luar allowlist.',
        'fallbackMessage' => 'Parameter permintaan tidak valid. Periksa filter dan coba lagi.',
        'retryLabel' => 'Perbaiki filter',
    ])
@endsection
