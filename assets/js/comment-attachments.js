/**
 * Comment Attachments - gallery overlay and picked file names
 *
 * Binds the Fancybox overlay to the images of each comment, one gallery per comment, so a click on
 * the embedded image or a thumbnail opens the display renditions. Without JavaScript the same links
 * open the display rendition on its own. A file input names the files it holds next to its button.
 *
 * Loaded in:  templates/_components/comment/section.html.twig (targets that accept attachments)
 * Used by:    [data-comment-gallery] [data-fancybox], [data-comment-file], [data-comment-file-name]
 * Depends on: js/vendor/fancybox.umd.js (Fancybox)
 */

document.addEventListener('DOMContentLoaded', function () {
    if (typeof Fancybox !== 'undefined') {
        Fancybox.bind('[data-comment-gallery] [data-fancybox]', {});
    }

    document.querySelectorAll('[data-comment-file]').forEach(function (wrapper) {
        const input = wrapper.querySelector('input[type="file"]');
        const name = wrapper.querySelector('[data-comment-file-name]');
        if (!input || !name) {
            return;
        }
        const empty = name.textContent;
        input.addEventListener('change', function () {
            const names = Array.from(input.files).map(function (file) {
                return file.name;
            });
            name.textContent = names.length > 0 ? names.join(', ') : empty;
        });
    });
});
