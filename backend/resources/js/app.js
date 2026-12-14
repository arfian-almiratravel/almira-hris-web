/*
 * Almira HRIS — progressive enhancement for the reusable Blade UI kit.
 *
 * No framework. Everything here is presentation behaviour only:
 *   - dialog focus trap, Escape/backdrop close, focus restoration
 *   - double-submit guard + busy state
 *   - debounced filter input with polite live-region announcements
 *   - responsive shell sidebar toggle
 *   - small catalog-only demos (loading state, attachment/job actions)
 *
 * The server stays authoritative for validation, eligibility and
 * authorization; this file never computes domain results.
 */
(function () {
    'use strict';

    const root = document.documentElement;
    root.classList.add('js');

    function announce(message) {
        const region =
            document.querySelector('[data-live-region="polite"]') ||
            document.querySelector('[data-live-region]');
        if (!region || !message) {
            return;
        }
        // Clear first so repeated identical messages are announced again.
        region.textContent = '';
        window.setTimeout(function () {
            region.textContent = message;
        }, 30);
    }

    /* ------------------------------------------------------------------ */
    /* Dialog / modal                                                      */
    /* ------------------------------------------------------------------ */
    const dialogReturnFocus = new WeakMap();

    function getFocusable(container) {
        const selector = [
            'a[href]',
            'button:not([disabled])',
            'input:not([disabled]):not([type="hidden"])',
            'select:not([disabled])',
            'textarea:not([disabled])',
            '[tabindex]:not([tabindex="-1"])',
        ].join(',');

        return Array.prototype.slice
            .call(container.querySelectorAll(selector))
            .filter(function (el) {
                return !el.hasAttribute('hidden') && el.getClientRects().length > 0;
            });
    }

    function openDialog(dialog, trigger) {
        if (!dialog || typeof dialog.showModal !== 'function') {
            return;
        }
        dialogReturnFocus.set(dialog, trigger || document.activeElement);
        if (!dialog.open) {
            dialog.showModal();
        }
        const autofocus = dialog.querySelector('[data-dialog-autofocus]');
        const target = autofocus || getFocusable(dialog)[0] || dialog;
        window.requestAnimationFrame(function () {
            target.focus();
        });
    }

    function closeDialog(dialog) {
        if (dialog && dialog.open) {
            dialog.close();
        }
    }

    document.addEventListener('click', function (event) {
        const opener = event.target.closest('[data-dialog-open]');
        if (opener) {
            event.preventDefault();
            const id = opener.getAttribute('data-dialog-open');
            const dialog = document.getElementById(id);
            if (dialog) {
                openDialog(dialog, opener);
            }
            return;
        }

        const closer = event.target.closest('[data-dialog-close]');
        if (closer) {
            event.preventDefault();
            closeDialog(closer.closest('dialog'));
        }
    });

    document.querySelectorAll('dialog[data-dialog]').forEach(function (dialog) {
        // Backdrop click: only close when the click lands outside the panel.
        dialog.addEventListener('click', function (event) {
            if (event.target !== dialog) {
                return;
            }
            const rect = dialog.getBoundingClientRect();
            const inside =
                event.clientX >= rect.left &&
                event.clientX <= rect.right &&
                event.clientY >= rect.top &&
                event.clientY <= rect.bottom;
            if (!inside) {
                closeDialog(dialog);
            }
        });

        // Trap Tab inside the dialog while open.
        dialog.addEventListener('keydown', function (event) {
            if (event.key !== 'Tab') {
                return;
            }
            const focusable = getFocusable(dialog);
            if (focusable.length === 0) {
                event.preventDefault();
                return;
            }
            const first = focusable[0];
            const last = focusable[focusable.length - 1];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        });

        // Restore focus to the trigger after close (Escape included).
        dialog.addEventListener('close', function () {
            const trigger = dialogReturnFocus.get(dialog);
            if (trigger && typeof trigger.focus === 'function') {
                trigger.focus();
            }
        });
    });

    // Query-param driven auto-open (e.g. /design-system?dialog=open) so the
    // open-dialog state can be captured without external automation.
    document.querySelectorAll('dialog[data-dialog-auto-open]').forEach(function (dialog) {
        openDialog(dialog, null);
    });

    /* ------------------------------------------------------------------ */
    /* Double-submit guard + busy state                                    */
    /* ------------------------------------------------------------------ */
    document.querySelectorAll('form[data-submit-guard]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (form.dataset.submitting === 'true') {
                event.preventDefault();
                return;
            }
            if (event.defaultPrevented) {
                return;
            }

            form.dataset.submitting = 'true';
            form.setAttribute('aria-busy', 'true');

            const submitter = event.submitter || form.querySelector('[type="submit"]');
            if (submitter) {
                submitter.dataset.originalLabel = submitter.textContent;
                submitter.setAttribute('aria-disabled', 'true');
                submitter.classList.add('is-loading');
                const busyLabel = submitter.getAttribute('data-busy-label');
                if (busyLabel) {
                    submitter.textContent = '';
                    const spinner = document.createElement('span');
                    spinner.className = 'spinner';
                    spinner.setAttribute('aria-hidden', 'true');
                    submitter.appendChild(spinner);
                    submitter.appendChild(document.createTextNode(' ' + busyLabel));
                }
            }

            announce('Mengirim formulir. Mohon tunggu.');
        });
    });

    /* ------------------------------------------------------------------ */
    /* Catalogue-only demo form (no navigation, no domain side effects)    */
    /* ------------------------------------------------------------------ */
    document.querySelectorAll('form[data-demo-form]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            announce(
                'Formulir demo dikirim. Validasi otoritatif tetap dilakukan di server.'
            );

            window.setTimeout(function () {
                form.dataset.submitting = 'false';
                form.removeAttribute('aria-busy');
                const submitter = form.querySelector('[type="submit"]');
                if (submitter) {
                    submitter.removeAttribute('aria-disabled');
                    submitter.classList.remove('is-loading');
                    if (submitter.dataset.originalLabel) {
                        submitter.textContent = submitter.dataset.originalLabel;
                    }
                }
            }, 1200);

            // Demo dialogs close after the simulated submit so the flow is
            // observable without a backend endpoint.
            const dialog = form.closest('dialog');
            if (dialog) {
                window.setTimeout(function () {
                    closeDialog(dialog);
                }, 900);
            }
        });
    });

    /* ------------------------------------------------------------------ */
    /* Error summary focus + field targeting                               */
    /* ------------------------------------------------------------------ */
    function focusFieldTarget(target) {
        if (!target) {
            return;
        }
        let element = document.getElementById(target);
        if (!element) {
            const escaped =
                window.CSS && typeof window.CSS.escape === 'function'
                    ? window.CSS.escape(target)
                    : target.replace(/["\\]/g, '\\$&');
            element = document.querySelector('[name="' + escaped + '"]');
        }
        if (element && typeof element.focus === 'function') {
            element.focus();
            if (typeof element.scrollIntoView === 'function') {
                element.scrollIntoView({ block: 'center' });
            }
        }
    }

    document.querySelectorAll('[data-error-summary]').forEach(function (summary) {
        if (summary.hasAttribute('data-autofocus')) {
            summary.focus();
        }
        summary.querySelectorAll('a[data-field-target]').forEach(function (link) {
            link.addEventListener('click', function (event) {
                event.preventDefault();
                focusFieldTarget(link.getAttribute('data-field-target'));
            });
        });
    });

    /* ------------------------------------------------------------------ */
    /* Debounced filter + optional catalog demo filtering                  */
    /* ------------------------------------------------------------------ */
    const debounceTimers = new WeakMap();

    function applyFilter(input) {
        const scope = input.closest('[data-filter-demo]');
        if (!scope) {
            announce('Filter diperbarui.');
            return;
        }

        const inputs = Array.prototype.slice.call(
            scope.querySelectorAll('[data-debounce]')
        );

        const rows = Array.prototype.slice.call(
            scope.querySelectorAll('[data-filter-row]')
        );

        let shown = 0;
        rows.forEach(function (row) {
            const haystack = (
                row.getAttribute('data-filter-value') || row.textContent || ''
            ).toLowerCase();
            const matches = inputs.every(function (field) {
                const value = (field.value || '').trim().toLowerCase();
                return value === '' || haystack.indexOf(value) !== -1;
            });
            row.hidden = !matches;
            if (matches) {
                shown += 1;
            }
        });

        const count = scope.querySelector('[data-filter-count]');
        if (count) {
            count.textContent = shown;
        }

        const reset = scope.querySelector('[data-filter-reset]');
        if (reset) {
            const active = inputs.some(function (field) {
                return (field.value || '').trim() !== '';
            });
            reset.setAttribute('aria-disabled', active ? 'false' : 'true');
        }

        announce(shown + ' hasil ditampilkan.');
    }

    document.querySelectorAll('[data-debounce]').forEach(function (input) {
        input.addEventListener('input', function () {
            window.clearTimeout(debounceTimers.get(input));
            const delay = Number(input.getAttribute('data-debounce')) || 250;
            debounceTimers.set(
                input,
                window.setTimeout(function () {
                    applyFilter(input);
                }, delay)
            );
        });
    });

    document.querySelectorAll('[data-filter-reset]').forEach(function (reset) {
        reset.addEventListener('click', function (event) {
            const scope = reset.closest('[data-filter-demo]');
            if (!scope) {
                return;
            }
            const fields = scope.querySelectorAll('[data-debounce]');
            if (!Array.prototype.some.call(fields, function (field) {
                return (field.value || '').trim() !== '';
            })) {
                event.preventDefault();
                return;
            }
            if (reset.tagName !== 'BUTTON') {
                event.preventDefault();
            }
            Array.prototype.forEach.call(fields, function (field) {
                field.value = '';
            });
            if (fields[0]) {
                applyFilter(fields[0]);
            }
        });
    });

    /* ------------------------------------------------------------------ */
    /* Responsive shell sidebar                                            */
    /* ------------------------------------------------------------------ */
    const sidebar = document.querySelector('[data-sidebar]');
    const sidebarToggles = Array.prototype.slice.call(
        document.querySelectorAll('[data-sidebar-toggle]')
    );
    const sidebarScrim = document.querySelector('[data-sidebar-scrim]');
    const sidebarBackground = Array.prototype.slice.call(
        document.querySelectorAll('[data-shell-background]')
    );
    let sidebarOpener = null;

    function setSidebarBackgroundInert(inert) {
        sidebarBackground.forEach(function (element) {
            if ('inert' in element) {
                element.inert = inert;
            }
            if (inert) {
                element.setAttribute('inert', '');
            } else {
                element.removeAttribute('inert');
            }
        });
    }

    function setSidebar(open, opener) {
        if (!sidebar || sidebarToggles.length === 0) {
            return;
        }

        const isOpen = Boolean(open);

        if (isOpen) {
            sidebarOpener = opener || sidebarOpener || document.activeElement;
        }

        sidebar.dataset.open = isOpen ? 'true' : 'false';
        sidebarToggles.forEach(function (toggle) {
            toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });
        if (sidebarScrim) {
            sidebarScrim.hidden = !isOpen;
        }
        setSidebarBackgroundInert(isOpen);

        if (isOpen) {
            window.requestAnimationFrame(function () {
                const target =
                    sidebar.querySelector('[data-sidebar-focus]') ||
                    sidebar.querySelector('.nav-item') ||
                    sidebar;
                if (target && typeof target.focus === 'function') {
                    target.focus();
                }
            });
            announce('Navigasi utama terbuka.');
        } else {
            const returnTo = sidebarOpener;
            sidebarOpener = null;
            if (returnTo && typeof returnTo.focus === 'function') {
                returnTo.focus();
            }
        }
    }

    function trapSidebarFocus(event) {
        if (!sidebar || event.key !== 'Tab' || sidebar.dataset.open !== 'true') {
            return;
        }
        const focusable = getFocusable(sidebar);
        if (focusable.length === 0) {
            event.preventDefault();
            return;
        }
        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    }

    sidebarToggles.forEach(function (toggle) {
        toggle.addEventListener('click', function () {
            setSidebar(sidebar.dataset.open !== 'true', toggle);
        });
    });
    if (sidebar) {
        sidebar.addEventListener('keydown', trapSidebarFocus);
    }
    if (sidebarScrim) {
        sidebarScrim.addEventListener('click', function () {
            setSidebar(false);
        });
    }
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && sidebar && sidebar.dataset.open === 'true') {
            event.preventDefault();
            setSidebar(false);
        }
    });
    window.addEventListener('resize', function () {
        if (window.matchMedia('(min-width: 768px)').matches) {
            setSidebar(false);
        }
    });

    /* ------------------------------------------------------------------ */
    /* Catalogue-only demos (no domain behaviour)                          */
    /* ------------------------------------------------------------------ */
    document.querySelectorAll('[data-demo-loading]').forEach(function (button) {
        button.addEventListener('click', function () {
            if (button.classList.contains('is-loading')) {
                return;
            }
            const original = button.textContent;
            button.classList.add('is-loading');
            button.setAttribute('aria-busy', 'true');
            button.setAttribute('aria-disabled', 'true');
            button.textContent = '';
            const spinner = document.createElement('span');
            spinner.className = 'spinner';
            spinner.setAttribute('aria-hidden', 'true');
            button.appendChild(spinner);
            button.appendChild(document.createTextNode(' Memproses…'));
            announce('Aksi contoh sedang diproses.');

            window.setTimeout(function () {
                button.classList.remove('is-loading');
                button.removeAttribute('aria-busy');
                button.setAttribute('aria-disabled', 'false');
                button.textContent = original;
                announce('Aksi contoh selesai.');
            }, 1600);
        });
    });

    document.querySelectorAll('[data-demo-action]').forEach(function (button) {
        button.addEventListener('click', function () {
            announce(button.getAttribute('data-demo-action') || 'Aksi demo dijalankan.');
        });
    });

    if (typeof window !== 'undefined') {
        window.almira = window.almira || {};
        window.almira.announce = announce;
        window.almira.openDialog = function (id) {
            const dialog = document.getElementById(id);
            if (dialog) {
                openDialog(dialog, document.activeElement);
            }
        };
    }
})();
