@once
    @push('head')
        <style>
            /* Feature-scoped T15 report styles. Shared tokens/components are not edited. */
            [data-t15] .t15-kpi-grid {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: var(--space-3);
            }

            @media (min-width: 640px) {
                [data-t15] .t15-kpi-grid {
                    grid-template-columns: repeat(3, minmax(0, 1fr));
                }
            }

            @media (min-width: 1280px) {
                [data-t15] .t15-kpi-grid {
                    grid-template-columns: repeat(5, minmax(0, 1fr));
                }
            }

            [data-t15] .t15-kpi-value {
                font-variant-numeric: tabular-nums lining-nums;
                font-feature-settings: 'tnum' 1, 'lnum' 1;
                font-weight: 400;
                letter-spacing: -0.03em;
                line-height: 1.15;
            }

            [data-t15] .t15-hub-grid {
                display: grid;
                grid-template-columns: minmax(0, 1fr);
                gap: var(--space-4);
            }

            @media (min-width: 768px) {
                [data-t15] .t15-hub-grid {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                }
            }

            @media (min-width: 1180px) {
                [data-t15] .t15-hub-grid {
                    grid-template-columns: repeat(3, minmax(0, 1fr));
                }
            }

            [data-t15] .t15-report-table .data-table {
                min-width: 58rem;
            }

            [data-t15] .t15-jobs-table {
                min-width: 54rem;
            }

            [data-t15] .t15-job-retry {
                display: inline-flex;
                margin: 0;
            }

            [data-t15] .t15-meta-list {
                display: grid;
                grid-template-columns: minmax(0, 1fr);
                gap: var(--space-2);
                margin: 0;
            }

            @media (min-width: 640px) {
                [data-t15] .t15-meta-list {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                }
            }

            [data-t15] .t15-meta-list dt {
                color: var(--text-secondary);
                font-size: 0.75rem;
            }

            [data-t15] .t15-meta-list dd {
                margin: 0;
                color: var(--text-primary);
                font-size: 0.8125rem;
                word-break: break-word;
            }

            [data-t15] .t15-card-disabled {
                opacity: 0.72;
            }

            @media (prefers-reduced-motion: reduce) {
                [data-t15] * {
                    scroll-behavior: auto !important;
                    transition-duration: 0.01ms !important;
                }
            }
        </style>
    @endpush
@endonce
