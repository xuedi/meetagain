/**
 * Online Link - show the meeting link field only when it applies
 *
 * The field is visible while the venue dropdown stands on Online (its empty entry), or while it
 * holds a link: an event with both a venue and a link must not keep one nobody sees.
 *
 * Loaded in:  templates/admin/event/edit.html.twig, new.html.twig
 * Used by:    [data-online-link] with data-venue-select
 */

document.addEventListener('DOMContentLoaded', function () {
    const wrapper = document.querySelector('[data-online-link]');
    if (!wrapper) return;

    const select = document.getElementById(wrapper.dataset.venueSelect);
    const input = wrapper.querySelector('input');
    if (!select || !input) return;

    function sync() {
        wrapper.classList.toggle('is-hidden', select.value !== '' && input.value.trim() === '');
    }

    // Deferred, because venue-quick-create.js reverts its sentinel entry in the same change event.
    select.addEventListener('change', () => setTimeout(sync));
    sync();
});
