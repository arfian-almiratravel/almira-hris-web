@props([
    'table' => [],
    'label' => 'Direktori karyawan',
])

<x-t11.data-table :table="$table" :label="$label" />
