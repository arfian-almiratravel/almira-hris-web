@extends('layouts.app')

@section('content')
    @include('errors.partials.standard', [
        'code' => 403,
        'eyebrow' => 'Kesalahan 403',
        'title' => 'Akses ditolak',
        'subtitle' => 'Permintaan tidak dijalankan dan tidak ada data resource yang ditampilkan.',
        'fallbackMessage' => 'Anda tidak memiliki izin untuk membuka halaman ini.',
        'retryLabel' => 'Kembali ke beranda',
    ])
@endsection
