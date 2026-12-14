@php
    /*
     * Edit-draft screen reuses the create/draft partials. The controller
     * supplies the request, version, form actions, old input and errors; this
     * view only sets the edit-specific title/back link when they are absent.
     */
    $title = $title ?? 'Edit draft cuti';
    $backHref = $backHref ?? url('/time-off');
@endphp

@include('leave.create')
