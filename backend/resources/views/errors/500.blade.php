@extends('layouts.app')

@section('content')
    @include('errors.partials.standard', [
        'code' => 500,
        'eyebrow' => 'Kesalahan 500',
        'title' => 'Terjadi kesalahan',
        'subtitle' => 'Permintaan tidak dapat diselesaikan. Detail teknis tidak ditampilkan.',
        'fallbackMessage' => 'Terjadi kesalahan pada server. Silakan coba lagi nanti.',
        'retryLabel' => 'Kembali ke beranda',
    ])
@endsection
