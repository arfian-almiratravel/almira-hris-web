@props(['name' => 'dot', 'size' => 16, 'stroke' => 1.75])

<svg
    {{ $attributes->merge([
        'width' => $size,
        'height' => $size,
        'viewBox' => '0 0 24 24',
        'fill' => 'none',
        'stroke' => 'currentColor',
        'stroke-width' => $stroke,
        'stroke-linecap' => 'round',
        'stroke-linejoin' => 'round',
        'aria-hidden' => 'true',
        'focusable' => 'false',
    ]) }}
>
    @switch($name)
        @case('menu')
            <path d="M4 6h16M4 12h16M4 18h16" />
            @break
        @case('close')
            <path d="M6 6l12 12M18 6L6 18" />
            @break
        @case('chevron-down')
            <path d="M6 9l6 6 6-6" />
            @break
        @case('chevron-right')
            <path d="M9 6l6 6-6 6" />
            @break
        @case('chevron-left')
            <path d="M15 6l-6 6 6 6" />
            @break
        @case('arrow-up')
            <path d="M12 19V5M6 11l6-6 6 6" />
            @break
        @case('arrow-down')
            <path d="M12 5v14M6 13l6 6 6-6" />
            @break
        @case('check')
            <path d="M5 12.5l4 4L19 7" />
            @break
        @case('check-circle')
            <circle cx="12" cy="12" r="9" />
            <path d="M8.5 12.5l2.5 2.5 4.5-5" />
            @break
        @case('x-circle')
            <circle cx="12" cy="12" r="9" />
            <path d="M9 9l6 6M15 9l-6 6" />
            @break
        @case('alert')
            <path d="M12 3l9 16H3L12 3z" />
            <path d="M12 9v5M12 17h.01" />
            @break
        @case('info')
            <circle cx="12" cy="12" r="9" />
            <path d="M12 11v5M12 8h.01" />
            @break
        @case('clock')
            <circle cx="12" cy="12" r="9" />
            <path d="M12 7v5l3 2" />
            @break
        @case('loader')
            <path d="M12 3a9 9 0 1 0 9 9" />
            @break
        @case('upload')
            <path d="M12 16V4M6 10l6-6 6 6" />
            <path d="M4 18v2h16v-2" />
            @break
        @case('file')
            <path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8l-5-5z" />
            <path d="M14 3v5h5" />
            @break
        @case('paperclip')
            <path d="M20 11.5l-7.6 7.6a4 4 0 0 1-5.7-5.7l8-8a2.7 2.7 0 0 1 3.8 3.8l-8 8a1.4 1.4 0 0 1-2-2l7-7" />
            @break
        @case('trash')
            <path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13" />
            @break
        @case('refresh')
            <path d="M20 11a8 8 0 1 0-2.3 6.2" />
            <path d="M20 5v6h-6" />
            @break
        @case('search')
            <circle cx="11" cy="11" r="7" />
            <path d="M20 20l-3.5-3.5" />
            @break
        @case('filter')
            <path d="M3 5h18l-7 8v6l-4 2v-8L3 5z" />
            @break
        @case('plus')
            <path d="M12 5v14M5 12h14" />
            @break
        @case('user')
            <circle cx="12" cy="8" r="4" />
            <path d="M4 20a8 8 0 0 1 16 0" />
            @break
        @case('building')
            <path d="M4 21V5a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v16" />
            <path d="M16 9h2a2 2 0 0 1 2 2v10M8 7h4M8 11h4M8 15h4M2 21h20" />
            @break
        @case('calendar')
            <rect x="3" y="5" width="18" height="16" rx="2" />
            <path d="M3 10h18M8 3v4M16 3v4" />
            @break
        @case('inbox')
            <path d="M4 13l2-8h12l2 8v6a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-6z" />
            <path d="M4 13h5l1 2h4l1-2h5" />
            @break
        @case('queue')
            <path d="M4 6h16M4 12h16M4 18h10" />
            @break
        @case('shield')
            <path d="M12 3l7 3v6c0 4-3 7-7 9-4-2-7-5-7-9V6l7-3z" />
            @break
        @case('dot')
        @default
            <circle cx="12" cy="12" r="4" fill="currentColor" stroke="none" />
    @endswitch
</svg>
