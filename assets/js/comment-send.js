/**
 * Comment Send - confirm before a comment goes out by email
 *
 * A button carrying data-comment-send-open="{modal id}" opens that overlay instead of submitting
 * its form. OK submits the form the button belongs to, keeping the button's name and value, so
 * "Add & send" and the send icon share one overlay. Cancel, the background and Escape close it.
 * A form that fails its own validation (an empty comment) reports that and opens nothing.
 *
 * Loaded in:  templates/_components/comment/section.html.twig
 * Used by:    templates/_components/comment/section.html.twig, entry.html.twig, send_modal.html.twig
 */

document.addEventListener('DOMContentLoaded', function () {
    let pending = null;

    function close(modal) {
        modal.classList.remove('is-active');
        pending = null;
    }

    document.querySelectorAll('[data-comment-send-open]').forEach(function (button) {
        const modal = document.getElementById(button.dataset.commentSendOpen);
        if (!modal) return;

        button.addEventListener('click', function (event) {
            const form = button.form;
            if (!form) return;

            event.preventDefault();
            if (!form.reportValidity()) return;

            pending = { form: form, button: button };
            modal.classList.add('is-active');
            const confirm = modal.querySelector('[data-comment-send-confirm]');
            if (confirm) confirm.focus();
        });
    });

    document.querySelectorAll('[data-comment-send-modal]').forEach(function (modal) {
        modal.querySelectorAll('[data-comment-send-confirm]').forEach(function (node) {
            node.addEventListener('click', function () {
                if (!pending) return;

                const { form, button } = pending;
                if (button.name) {
                    const field = document.createElement('input');
                    field.type = 'hidden';
                    field.name = button.name;
                    field.value = button.value;
                    form.appendChild(field);
                }
                node.disabled = true;
                form.submit();
            });
        });

        modal.querySelectorAll('[data-comment-send-close]').forEach(function (node) {
            node.addEventListener('click', function () {
                close(modal);
            });
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && modal.classList.contains('is-active')) close(modal);
        });
    });
});
