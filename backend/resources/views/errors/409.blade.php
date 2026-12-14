@extends('layouts.app')

@section('content')
    @include('errors.partials.standard', [
        'code' => 409,
        'eyebrow' => 'Kesalahan 409',
        'title' => 'Data telah berubah',
        'subtitle' => 'Permintaan bertentangan dengan versi data terbaru. Muat ulang sebelum mencoba lagi.',
        'fallbackMessage' => 'Data sudah diperbarui oleh pengguna lain. Muat ulang sebelum mencoba lagi.',
        'retryLabel' => 'Muat ulang data',
    ])
@endsection
