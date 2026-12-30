/**
 * Location Picker -- opens the picker over the empty form for a new location
 *
 * The overlay opens from here, so the page is a plain form without JavaScript. "Add my own" and the close button
 * uncover that form; a reported choice leads to the edit page of the chosen location.
 *
 * Loaded in:  templates/admin/location/edit.html.twig
 * Used by:    templates/admin/location/_picker.html.twig
 * Depends on: nothing
 */

document.addEventListener('DOMContentLoaded', function () {
    const modal = document.getElementById('location-picker-modal');
    if (!modal) return;

    modal.classList.add('is-active');
    const firstInput = modal.querySelector('input');
    if (firstInput) firstInput.focus();

    modal.querySelectorAll('[data-venue-close], [data-location-own]').forEach(function (trigger) {
        trigger.addEventListener('click', function () {
            modal.classList.remove('is-active');
        });
    });

    modal.addEventListener('location:picked', function (event) {
        window.location.href = modal.dataset.editUrl.replace('/0/', '/' + event.detail.id + '/');
    });
});
