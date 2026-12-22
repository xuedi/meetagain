/**
 * info-panel - Hide and show an info column without a page reload.
 *
 * The info layout component renders its hide and show controls as real POST forms, so they work
 * without JavaScript. This module intercepts their submit, swaps the layout's `is-collapsed` class
 * at once, moves focus to the opposite control and saves the choice in the background. When the
 * request fails it submits the form normally, which reloads the page in the stored state.
 *
 * Loaded in:  templates/base.html.twig (all pages), the prod bundle (App\AssetMapper\AppBundle)
 * Used by:    templates/_components/info_layout.html.twig ([data-info-panel], form[data-info-panel-toggle])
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
});
