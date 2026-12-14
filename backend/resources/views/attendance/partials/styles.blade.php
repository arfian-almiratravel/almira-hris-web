@once
    @push('head')
        <style>
            /* Feature-scoped T13 styles. Shared tokens/components are not edited. */
            [data-attendance] .attendance-kpi-grid {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: var(--space-3);
            }

            @media (min-width: 640px) {
                [data-attendance] .attendance-kpi-grid {
                    grid-template-columns: repeat(3, minmax(0, 1fr));
                }
            }

            @media (min-width: 1280px) {
                [data-attendance] .attendance-kpi-grid {
                    grid-template-columns: repeat(6, minmax(0, 1fr));
                }
            }

            [data-attendance] .attendance-kpi-value {
                font-variant-numeric: tabular-nums lining-nums;
                font-feature-settings: 'tnum' 1, 'lnum' 1;
                font-weight: 400;
                letter-spacing: -0.03em;
                line-height: 1.15;
            }

            /* Keep all 10+ attendance columns readable; the shared table-scroll
               region remains keyboard focusable on narrow viewports. */
            [data-attendance] .attendance-table .data-table {
                min-width: 68rem;
            }

            [data-attendance] .attendance-table .cell-actions {
                white-space: nowrap;
            }

            @media (prefers-reduced-motion: reduce) {
                [data-attendance] * {
                    scroll-behavior: auto !important;
                    transition-duration: 0.01ms !important;
                }
            }
        </style>
    @endpush
@endonce
