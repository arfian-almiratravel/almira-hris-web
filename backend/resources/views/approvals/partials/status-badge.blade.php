@props([
    'status' => 'pending',
])

@php
    $map = [
        'pending' => ['tone' => 'warning', 'label' => 'Menunggu'],
        'approved' => ['tone' => 'success', 'label' => 'Disetujui'],
        'rejected' => ['tone' => 'danger', 'label' => 'Ditolak'],
        'cancelled' => ['tone' => 'neutral', 'label' => 'Dibatalkan'],
    ];
    $meta = $map[$status] ?? ['tone' => 'neutral', 'label' => ucfirst((string) $status)];
@endphp

<x-status-badge :status="$meta['tone']" :label="$meta['label']" />
