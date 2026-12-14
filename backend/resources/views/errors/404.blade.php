@extends('layouts.app')

@section('content')
    @include('errors.partials.standard', [
        'code' => 404,
        'eyebrow' => 'Kesalahan 404',
        'title' => 'Halaman tidak ditemukan',
        'subtitle' => 'Periksa kembali tautan atau kembali ke halaman yang tersedia.',
        'fallbackMessage' => 'Halaman atau data yang Anda cari tidak ditemukan.',
        'retryLabel' => 'Kembali ke beranda',
    ])
@endsection
