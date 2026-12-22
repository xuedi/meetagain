/**
 * Date Picker - Flatpickr on every .flatpickr-field
 *
 * Each field shows its value in the visitor's chosen format through an alternate input and
 * submits the hidden original in ISO (data-date-format), so the server-side transformers never
 * see the display format. Every option is read from data-* attributes the form theme writes
 * onto the field, so the script needs no configuration of its own.
 *
 * Loaded in:  templates/admin/base.html.twig, templates/_form/date_picker_assets.html.twig
 * Used by:    .flatpickr-field elements rendered by templates/_form/bulma.html.twig
 * Depends on: flatpickr.min.js (Flatpickr), its l10n file for non-English locales
 */

document.addEventListener('DOMContentLoaded', function () {
    if (typeof flatpickr === 'undefined') {
        return;
    }

    const LOCALE_KEYS = {zt: 'zh_tw'};

    document.querySelectorAll('.flatpickr-field').forEach(function (el) {
        const enableTime = el.dataset.enableTime === 'true';
        const noCalendar = el.dataset.noCalendar === 'true';
        const localeKey = LOCALE_KEYS[el.dataset.locale] || el.dataset.locale || 'en';
        const locale = flatpickr.l10ns && flatpickr.l10ns[localeKey] ? localeKey : 'default';
        const fallbackFormat = noCalendar ? 'H:i' : (enableTime ? 'Y-m-d H:i' : 'Y-m-d');
        flatpickr(el, {
            wrap: true,
            enableTime: enableTime || noCalendar,
            noCalendar: noCalendar,
            dateFormat: el.dataset.dateFormat || fallbackFormat,
            altInput: Boolean(el.dataset.altFormat),
            altFormat: el.dataset.altFormat || fallbackFormat,
            time_24hr: el.dataset.time24hr !== 'false',
            locale: locale
        });
    });
});
