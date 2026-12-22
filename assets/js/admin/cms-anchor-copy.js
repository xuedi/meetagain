/**
 * CMS Anchor Copy -- copies the link to a text block's anchor on the CMS page-edit page
 *
 * Each text block with an anchor has a copy icon that is a real link to the anchor. A click puts
 * the address on the clipboard and swaps the icon to a check for a moment. Without JavaScript or
 * the async clipboard API the link opens in a new tab.
 *
 * Loaded in:  templates/admin/cms/cms_edit.html.twig
 * Used by:    [data-cms-anchor-copy]
 */

document.addEventListener('click', function (event) {
    const link = event.target.closest('[data-cms-anchor-copy]');
    if (!link || !navigator.clipboard) return;

    event.preventDefault();

    navigator.clipboard.writeText(link.href).then(function () {
        const icon = link.querySelector('i');

        icon.classList.replace('fa-copy', 'fa-check');
        setTimeout(function () {
            icon.classList.replace('fa-check', 'fa-copy');
        }, 1500);
    }).catch(function () {
        window.open(link.href, '_blank');
    });
});
