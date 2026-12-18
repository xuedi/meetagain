/**
 * CMS Anchor Copy -- copies the link to a text block's anchor on the CMS page-edit page
 *
 * Each text block with an anchor shows its full link beside a copy icon. A click puts the link
 * on the clipboard and swaps the icon to a check for a moment. Falls back to selecting the
 * link text where the async clipboard API is unavailable; without JavaScript the link stays
 * selectable text.
 *
 * Loaded in:  templates/admin/cms/cms_edit.html.twig
 * Used by:    [data-cms-anchor-copy], [data-cms-anchor-link]
 */

document.addEventListener('click', function (event) {
    const button = event.target.closest('[data-cms-anchor-copy]');
    if (!button) return;

    event.preventDefault();

    const link = button.parentElement.querySelector('[data-cms-anchor-link]');
    if (!link) return;

    const flash = function () {
        const icon = button.querySelector('i');
        if (!icon) return;

        icon.classList.replace('fa-copy', 'fa-check');
        setTimeout(function () {
            icon.classList.replace('fa-check', 'fa-copy');
        }, 1500);
    };

    const selectLink = function () {
        const range = document.createRange();
        range.selectNodeContents(link);
        const selection = window.getSelection();
        selection.removeAllRanges();
        selection.addRange(range);
    };

    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(link.textContent.trim()).then(flash).catch(selectLink);
    } else {
        selectLink();
    }
});
