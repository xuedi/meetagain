/**
 * info-panel - Hide and show an info column without a page reload.
 *
 * The info layout component renders its hide and show controls as real POST forms, so they work
 * without JavaScript. This module intercepts their submit, swaps the layout's `is-collapsed` class
 * at once, moves focus to the opposite control and saves the choice in the background. When the
 * request fails it submits the form normally, which reloads the page in the stored state.
 *
 * A [data-info-panel-reveal] button shows the hidden [data-info-panel-detail] box its aria-controls names in place
 * of the previous one, opening a collapsed column for this view only. The buttons stay hidden without JavaScript.
 *
 * Loaded in:  templates/base.html.twig (all pages), the prod bundle (App\AssetMapper\AppBundle)
 * Used by:    templates/_components/info_layout.html.twig ([data-info-panel], form[data-info-panel-toggle]),
 *             templates/profile/config/settings.html.twig ([data-info-panel-reveal], [data-info-panel-detail])
 * Depends on: ma-fetch.js (maFetch)
 */

document.addEventListener('DOMContentLoaded', function () {
    document.addEventListener('submit', (event) => {
        const form = event.target.closest('form[data-info-panel-toggle]');
        if (!form) return;
        const layout = form.closest('[data-info-panel]');
        if (!layout) return;

        event.preventDefault();
        const data = new FormData(form);
        const hidden = data.get('hidden') === '1';
        layout.classList.toggle('is-collapsed', hidden);
        const opposite = layout.querySelector(hidden ? '.info-layout-show button' : '.info-layout-hide button');
        if (opposite) opposite.focus();

        maFetch(form.action, true, data).catch(() => form.submit());
    });

    document.querySelectorAll('[data-info-panel-reveal]').forEach((button) => button.classList.remove('is-hidden'));

    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-info-panel-reveal]');
        if (!button) return;
        const layout = button.closest('[data-info-panel]');
        const detail = document.getElementById(button.getAttribute('aria-controls'));
        if (!layout || !detail) return;

        const opening = detail.classList.contains('is-hidden');
        layout.querySelectorAll('[data-info-panel-detail]').forEach((box) => box.classList.add('is-hidden'));
        layout.querySelectorAll('[data-info-panel-reveal]').forEach((other) => other.setAttribute('aria-expanded', 'false'));
        if (!opening) return;

        detail.classList.remove('is-hidden');
        button.setAttribute('aria-expanded', 'true');
        layout.classList.remove('is-collapsed');
    });
});
