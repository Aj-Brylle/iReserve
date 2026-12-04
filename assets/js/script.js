(function () {
    'use strict';

    const FOCUSABLE_SELECTOR = [
        'a[href]',
        'button:not([disabled])',
        'input:not([disabled]):not([type="hidden"])',
        'select:not([disabled])',
        'textarea:not([disabled])',
        '[tabindex]:not([tabindex="-1"])'
    ].join(', ');

    let activeModal = null;
    let lastTrigger = null;

    function getFocusable(container) {
        return Array.from(container.querySelectorAll(FOCUSABLE_SELECTOR)).filter(function (el) {
            return el.offsetParent !== null || el.getClientRects().length > 0;
        });
    }

    function openModal(modalOrId, triggerEl) {
        const modal = typeof modalOrId === 'string' ? document.getElementById(modalOrId) : modalOrId;
        if (!modal) return;

        if (activeModal && activeModal !== modal) {
            closeModal(activeModal, false);
        }

        lastTrigger = triggerEl || document.activeElement;
        activeModal = modal;
        modal.classList.add('is-open');
        modal.style.display = 'flex';
        modal.setAttribute('aria-hidden', 'false');

        const dialog = modal.querySelector('.modal-dialog, .admin-card') || modal;
        const focusable = getFocusable(dialog);
        if (focusable.length > 0) {
            focusable[0].focus();
        } else {
            if (!dialog.hasAttribute('tabindex')) dialog.setAttribute('tabindex', '-1');
            dialog.focus();
        }
    }

    function closeModal(modalOrId, restoreFocus) {
        const shouldRestore = restoreFocus !== false;
        const modal = modalOrId
            ? (typeof modalOrId === 'string' ? document.getElementById(modalOrId) : modalOrId)
            : activeModal;

        if (!modal) return;

        modal.classList.remove('is-open');
        modal.style.display = 'none';
        modal.setAttribute('aria-hidden', 'true');

        if (activeModal === modal) {
            activeModal = null;
        }

        if (shouldRestore && lastTrigger && typeof lastTrigger.focus === 'function') {
            lastTrigger.focus();
            lastTrigger = null;
        }
    }

    window.iReserveModal = {
        open: openModal,
        close: closeModal
    };

    // Accessible confirmation modal
    let confirmBackdrop = null;
    let pendingConfirm = null;

    function ensureConfirmModal() {
        if (confirmBackdrop) return confirmBackdrop;

        confirmBackdrop = document.createElement('div');
        confirmBackdrop.id = 'ireserveConfirmModal';
        confirmBackdrop.className = 'modal-backdrop';
        confirmBackdrop.setAttribute('role', 'dialog');
        confirmBackdrop.setAttribute('aria-modal', 'true');
        confirmBackdrop.setAttribute('aria-hidden', 'true');
        confirmBackdrop.setAttribute('aria-labelledby', 'ireserveConfirmTitle');
        confirmBackdrop.innerHTML = [
            '<div class="modal-dialog">',
            '  <div class="modal-header">',
            '    <h2 class="modal-title" id="ireserveConfirmTitle">Confirm action</h2>',
            '    <button type="button" class="btn-icon-only" data-confirm-cancel aria-label="Close confirmation dialog">',
            '      <i data-lucide="x"></i>',
            '    </button>',
            '  </div>',
            '  <div class="modal-body">',
            '    <p id="ireserveConfirmMessage" style="margin:0;color:var(--ink);font-size:14px;line-height:1.55;"></p>',
            '  </div>',
            '  <div class="modal-footer">',
            '    <button type="button" class="btn btn-secondary" data-confirm-cancel>Cancel</button>',
            '    <button type="button" class="btn btn-destructive" id="ireserveConfirmAccept">Confirm</button>',
            '  </div>',
            '</div>'
        ].join('\n');

        document.body.appendChild(confirmBackdrop);

        if (typeof lucide !== 'undefined') {
            lucide.createIcons();
        }

        confirmBackdrop.querySelectorAll('[data-confirm-cancel]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                pendingConfirm = null;
                closeModal(confirmBackdrop);
            });
        });

        confirmBackdrop.querySelector('#ireserveConfirmAccept').addEventListener('click', function () {
            const action = pendingConfirm;
            pendingConfirm = null;
            closeModal(confirmBackdrop, false);
            if (typeof action === 'function') {
                action();
            }
        });

        return confirmBackdrop;
    }

    window.iReserveConfirm = function (options) {
        const opts = options || {};
        const modal = ensureConfirmModal();
        const titleEl = modal.querySelector('#ireserveConfirmTitle');
        const msgEl = modal.querySelector('#ireserveConfirmMessage');
        const acceptBtn = modal.querySelector('#ireserveConfirmAccept');

        titleEl.textContent = opts.title || 'Confirm action';
        msgEl.textContent = opts.message || 'Are you sure you want to continue?';
        acceptBtn.textContent = opts.confirmLabel || 'Confirm';
        acceptBtn.className = 'btn ' + (opts.variant === 'primary' ? 'btn-primary' : 'btn-destructive');

        pendingConfirm = opts.onConfirm || null;
        openModal(modal, opts.trigger || document.activeElement);
    };

    function preserveSubmitterAndDisable(form, submitter) {
        if (!submitter) return;

        if (submitter.name && !form.querySelector('input[type="hidden"][data-submitter-clone="' + submitter.name + '"]')) {
            const hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = submitter.name;
            hidden.value = submitter.value || '';
            hidden.setAttribute('data-submitter-clone', submitter.name);
            form.appendChild(hidden);
        }

        if (!submitter.classList.contains('is-loading')) {
            submitter.classList.add('is-loading');
            submitter.disabled = true;
            const spinner = document.createElement('span');
            spinner.className = 'btn-spinner';
            spinner.setAttribute('aria-hidden', 'true');
            submitter.prepend(spinner);
        }
    }

    document.addEventListener('keydown', function (e) {
        if (activeModal) {
            if (e.key === 'Escape') {
                e.preventDefault();
                closeModal(activeModal);
                return;
            }

            if (e.key === 'Tab') {
                const dialog = activeModal.querySelector('.modal-dialog, .admin-card') || activeModal;
                const focusable = getFocusable(dialog);
                if (focusable.length === 0) {
                    e.preventDefault();
                    return;
                }
                const first = focusable[0];
                const last = focusable[focusable.length - 1];

                if (e.shiftKey && document.activeElement === first) {
                    e.preventDefault();
                    last.focus();
                } else if (!e.shiftKey && document.activeElement === last) {
                    e.preventDefault();
                    first.focus();
                }
                return;
            }
        }

        if (e.key === 'Escape') {
            const adminSidebar = document.querySelector('.admin-sidebar');
            const sidebarOverlay = document.getElementById('sidebarOverlay');
            const sidebarToggle = document.getElementById('sidebarToggle');
            if (adminSidebar && adminSidebar.classList.contains('active')) {
                adminSidebar.classList.remove('active');
                if (sidebarOverlay) sidebarOverlay.classList.remove('active');
                if (sidebarToggle) {
                    sidebarToggle.setAttribute('aria-expanded', 'false');
                    sidebarToggle.focus();
                }
            }

            const residentNav = document.getElementById('residentNav');
            const residentToggle = document.getElementById('residentMenuToggle');
            if (residentNav && residentNav.classList.contains('is-open')) {
                residentNav.classList.remove('is-open');
                if (residentToggle) {
                    residentToggle.setAttribute('aria-expanded', 'false');
                    residentToggle.focus();
                }
            }

            const publicNav = document.getElementById('navLinks');
            const publicToggle = document.getElementById('menuToggle');
            if (publicNav && publicNav.classList.contains('active')) {
                publicNav.classList.remove('active');
                if (publicToggle) {
                    publicToggle.setAttribute('aria-expanded', 'false');
                    publicToggle.focus();
                }
            }
        }
    });

    document.addEventListener('click', function (e) {
        const openTrigger = e.target.closest('[data-modal-open]');
        if (openTrigger) {
            e.preventDefault();
            openModal(openTrigger.getAttribute('data-modal-open'), openTrigger);
            return;
        }

        const closeTrigger = e.target.closest('[data-modal-close]');
        if (closeTrigger) {
            e.preventDefault();
            const modal = closeTrigger.closest('.modal-backdrop');
            closeModal(modal);
            return;
        }

        if (activeModal && e.target === activeModal) {
            closeModal(activeModal);
            return;
        }

        // Legacy admin dropdown toggle
        const ddTrigger = e.target.closest('.dropdown-trigger');
        const allMenus = document.querySelectorAll('.dropdown-menu');
        if (ddTrigger) {
            const menu = ddTrigger.nextElementSibling;
            const isOpen = menu && menu.style.display === 'block';
            allMenus.forEach(function (m) { m.style.display = 'none'; });
            if (menu) {
                menu.style.display = isOpen ? 'none' : 'block';
            }
            e.stopPropagation();
        } else {
            allMenus.forEach(function (m) { m.style.display = 'none'; });
        }
    });

    document.addEventListener('submit', function (e) {
        const form = e.target;
        if (!(form instanceof HTMLFormElement)) return;

        if (form.dataset.confirmed === 'true') {
            form.dataset.confirmed = 'false';
            const sub = form._pendingSubmitter || e.submitter || form.querySelector('button[type="submit"], input[type="submit"]');
            if (!form.hasAttribute('data-no-spinner')) {
                preserveSubmitterAndDisable(form, sub);
            }
            return;
        }

        const submitter = e.submitter || form.querySelector('button[type="submit"], input[type="submit"]');
        const confirmMsg = (submitter && submitter.getAttribute('data-confirm')) || form.getAttribute('data-confirm');

        if (confirmMsg) {
            e.preventDefault();
            const confirmTitle = (submitter && submitter.getAttribute('data-confirm-title')) || form.getAttribute('data-confirm-title') || 'Confirm action';
            const confirmLabel = (submitter && submitter.getAttribute('data-confirm-label')) || form.getAttribute('data-confirm-label') || 'Confirm';
            const confirmVariant = (submitter && submitter.getAttribute('data-confirm-variant')) || form.getAttribute('data-confirm-variant') || 'destructive';

            window.iReserveConfirm({
                title: confirmTitle,
                message: confirmMsg,
                confirmLabel: confirmLabel,
                variant: confirmVariant,
                trigger: submitter,
                onConfirm: function () {
                    form.dataset.confirmed = 'true';
                    form._pendingSubmitter = submitter;
                    if (typeof form.requestSubmit === 'function') {
                        form.requestSubmit(submitter || undefined);
                    } else {
                        preserveSubmitterAndDisable(form, submitter);
                        form.submit();
                    }
                }
            });
            return;
        }

        if (!e.defaultPrevented && !form.hasAttribute('data-no-spinner')) {
            preserveSubmitterAndDisable(form, submitter);
        }
    });

    document.addEventListener('DOMContentLoaded', function () {
        if (typeof lucide !== 'undefined') {
            lucide.createIcons();
        }

        // Admin sidebar toggle
        const sidebarToggle = document.getElementById('sidebarToggle');
        const adminSidebar = document.querySelector('.admin-sidebar');
        const sidebarOverlay = document.getElementById('sidebarOverlay');

        if (sidebarToggle && adminSidebar) {
            sidebarToggle.addEventListener('click', function () {
                const isOpen = adminSidebar.classList.toggle('active');
                if (sidebarOverlay) sidebarOverlay.classList.toggle('active', isOpen);
                sidebarToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            });
        }

        if (sidebarOverlay && adminSidebar) {
            sidebarOverlay.addEventListener('click', function () {
                adminSidebar.classList.remove('active');
                sidebarOverlay.classList.remove('active');
                if (sidebarToggle) sidebarToggle.setAttribute('aria-expanded', 'false');
            });
        }

        // Resident mobile menu toggle
        const residentToggle = document.getElementById('residentMenuToggle');
        const residentNav = document.getElementById('residentNav');
        if (residentToggle && residentNav) {
            residentToggle.addEventListener('click', function () {
                const isOpen = residentNav.classList.toggle('is-open');
                residentToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            });
        }

        // Public navbar mobile menu toggle
        const menuToggle = document.getElementById('menuToggle');
        const navLinks = document.getElementById('navLinks');
        if (menuToggle && navLinks) {
            menuToggle.addEventListener('click', function () {
                const isOpen = navLinks.classList.toggle('active');
                menuToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            });
        }

        // Auto-dismiss transient alerts
        document.querySelectorAll('.alert[data-auto-dismiss]').forEach(function (alertEl) {
            setTimeout(function () {
                alertEl.style.opacity = '0';
                setTimeout(function () { alertEl.remove(); }, 250);
            }, 5000);
        });
    });
})();
