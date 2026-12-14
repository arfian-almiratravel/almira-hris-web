@props([
    'table' => [],
    'label' => null,
    'caption' => null,
])

@php
    $columns = $table['columns'] ?? [];
    $rows = $table['rows'] ?? [];
    $pagination = $table['pagination'] ?? null;
    $loading = (bool) ($table['loading'] ?? false);

    $error = $table['error'] ?? null;
    $errorMessage = is_array($error) ? ($error['message'] ?? null) : $error;
    $errorCorrelation = is_array($error) ? ($error['correlation'] ?? null) : null;
    $errorRetryHref = is_array($error) ? ($error['retryHref'] ?? null) : null;

    // The shared T09 DataTable only exposes a description string. Append the
    // safe correlation id so support can trace the failure without exposing
    // stack traces, SQL, or PII.
    if ($errorMessage && $errorCorrelation) {
        $errorMessage .= ' ID korelasi: '.$errorCorrelation.'.';
    }

    $empty = $table['empty'] ?? null;
    $emptyTitle = is_array($empty) ? ($empty['title'] ?? 'Tidak ada data') : 'Tidak ada data';
    $emptyDescription = is_array($empty) ? ($empty['description'] ?? null) : null;
    $emptyActionLabel = is_array($empty) ? ($empty['actionLabel'] ?? null) : null;
    $emptyActionHref = is_array($empty) ? ($empty['actionHref'] ?? null) : null;
@endphp

<x-data-table
    :columns="$columns"
    :rows="$rows"
    :pagination="$pagination"
    :loading="$loading"
    :error="$errorMessage"
    :retry-href="$errorRetryHref"
    :empty-title="$emptyTitle"
    :empty-description="$emptyDescription"
    :empty-action-label="$emptyActionLabel"
    :empty-action-href="$emptyActionHref"
    :label="$label"
    :caption="$caption"
    {{ $attributes }}
/>
