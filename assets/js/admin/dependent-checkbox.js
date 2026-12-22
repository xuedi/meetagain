/**
 * Dependent Checkbox - a checkbox that is only available while another one is ticked
 *
 * A checkbox carrying data-enabled-by="{id}" is disabled and cleared while the checkbox with that id is unticked.
 * Inside a [data-dependent-field] that whole field is hidden meanwhile.
 * The server ignores the dependent value on its own, so the form is safe without this script.
 *
 * Loaded in:  modules/acknowledgement/templates/admin/show.html.twig
 * Used by:    [data-enabled-by], [data-dependent-field]
 */

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-enabled-by]').forEach(dependent => {
        const master = document.getElementById(dependent.dataset.enabledBy);
        if (!master) {
            return;
        }
        const sync = () => {
            dependent.disabled = !master.checked;
            dependent.closest('[data-dependent-field]')?.classList.toggle('is-hidden', !master.checked);
            if (!master.checked) {
                dependent.checked = false;
            }
        };
        master.addEventListener('change', sync);
        sync();
    });
});
