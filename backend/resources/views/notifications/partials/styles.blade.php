@once
    @push('head')
        <style>
            /* Feature-scoped T15 notification styles. Shared tokens are not edited. */
            [data-t15] .t15-notification-list {
                list-style: none;
                margin: 0;
                padding: 0;
                display: flex;
                flex-direction: column;
                gap: var(--space-3);
            }

            [data-t15] .t15-notification-item {
                display: flex;
                flex-wrap: wrap;
                align-items: flex-start;
                justify-content: space-between;
                gap: var(--space-3);
                padding: var(--space-4);
                background: var(--surface);
                border: 1px solid var(--border);
                border-radius: var(--radius-card);
            }

            [data-t15] .t15-notification-item[data-read='false'] {
                border-left: 4px solid var(--accent);
            }

            [data-t15] .t15-notification-title {
                font-size: 0.9375rem;
                font-weight: 600;
                color: var(--text-primary);
            }

            [data-t15] .t15-notification-message {
                margin-top: var(--space-1);
                color: var(--text-secondary);
                font-size: 0.8125rem;
                line-height: 1.5;
            }

            [data-t15] .t15-notification-meta {
                margin-top: var(--space-2);
                color: var(--text-muted);
                font-size: 0.75rem;
            }

            [data-t15] .t15-notification-actions {
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                gap: var(--space-2);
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
