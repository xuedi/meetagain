/**
 * Confirm Modal - open, close and answer the confirmation overlays
 *
 * Every confirmation before a consequential action is a .modal rendered by
 * templates/_components/confirm_modal.html.twig. A page-declared one opens from any element
 * carrying data-confirm-open="{id}", and its own confirm button performs the action. The shared
 * one in base.html.twig is filled with a sentence by maConfirm(text), whose Promise resolves true
 * on confirm and false on every way out. Cancel, the close button, the background and Escape close
 * a modal; focus moves to its first field or confirm button on open and back to the trigger on
 * close.
 *
 * data-confirm on an element post-link.js does not own goes through the shared modal too: a plain
 * anchor follows its href on confirm, a submit button submits its form. A submit button with
 * data-confirm-if="<checkbox name>" asks only while that checkbox is ticked, and one with
 * data-confirm-with="{id}" asks in that page-declared modal instead of the shared one. The submit
 * guard runs in the capture phase, so a form's own submit handler waits for the answer.
 *
 * Loaded in:  templates/base.html.twig (all pages)
 * Used by:    [data-confirm-open], [data-confirm-modal], #confirm-modal-shared,
 *             a[data-confirm]:not([data-post]), [type=submit][data-confirm], [data-confirm-if],
 *             [type=submit][data-confirm-with]
 */

(function () {
    const SHARED_ID = 'confirm-modal-shared';
    const FOCUS_TARGET = '.modal-card-body input:not([type=hidden]), .modal-card-body textarea, '
        + '.modal-card-body select, [data-confirm-accept]';

    function open(modal, trigger) {
        modal.confirmReturnFocus = trigger || document.activeElement;
        modal.classList.add('is-active');
        const target = modal.querySelector(FOCUS_TARGET);
        if (target) target.focus();
    }

    function close(modal, accepted) {
        if (!modal || !modal.classList.contains('is-active')) return;

        modal.classList.remove('is-active');
        const resolve = modal.confirmResolve;
        modal.confirmResolve = null;
        if (resolve) resolve(accepted);

        const returnFocus = modal.confirmReturnFocus;
        modal.confirmReturnFocus = null;
        if (returnFocus && document.contains(returnFocus) && typeof returnFocus.focus === 'function') {
            returnFocus.focus();
        }
    }

    function ask(modal, trigger) {
        close(modal, false);

        return new Promise((resolve) => {
            modal.confirmResolve = resolve;
            open(modal, trigger);
        });
    }

    window.maConfirm = function (text, trigger) {
        const modal = document.getElementById(SHARED_ID);
        if (!modal) return Promise.resolve(false);

        modal.querySelector('[data-confirm-text]').textContent = text;

        return ask(modal, trigger);
    };

    document.addEventListener('click', (event) => {
        const opener = event.target.closest('[data-confirm-open]');
        if (opener) {
            const modal = document.getElementById(opener.dataset.confirmOpen);
            if (!modal) return;
            event.preventDefault();
            open(modal, opener);
            return;
        }

        const closer = event.target.closest('[data-confirm-close]');
        if (closer) {
            close(closer.closest('[data-confirm-modal]'), false);
            return;
        }

        const accept = event.target.closest('[data-confirm-accept]');
        if (accept) {
            if (accept.matches('button[type=button]')) close(accept.closest('[data-confirm-modal]'), true);
            return;
        }

        const link = event.target.closest('a[data-confirm]:not([data-post])');
        if (!link || !link.href) return;
        event.preventDefault();
        window.maConfirm(link.dataset.confirm, link).then((accepted) => {
            if (accepted) window.location.assign(link.href);
        });
    });

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;
        document.querySelectorAll('[data-confirm-modal].is-active').forEach((modal) => close(modal, false));
    });

    document.addEventListener('submit', (event) => {
        const form = event.target;
        const submitter = event.submitter;
        if (!submitter) return;

        const declared = document.getElementById(submitter.dataset.confirmWith || '');
        if (!submitter.dataset.confirm && !declared) return;

        if (form.dataset.confirmed === '1') {
            delete form.dataset.confirmed;
            return;
        }

        const condition = submitter.dataset.confirmIf;
        if (condition) {
            const checkbox = form.elements.namedItem(condition);
            if (!checkbox || !checkbox.checked) return;
        }

        event.preventDefault();
        event.stopPropagation();
        const answer = declared ? ask(declared, submitter) : window.maConfirm(submitter.dataset.confirm, submitter);
        answer.then((accepted) => {
            if (!accepted) return;
            form.dataset.confirmed = '1';
            form.requestSubmit(submitter);
        });
    }, true);
}());
