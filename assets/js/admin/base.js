/**
 * Admin Base - JSTable Initialisation
 *
 * Initialises JSTable on the #filteredTable element (sortable, searchable,
 * paginated). The date pickers live in date-picker.js.
 *
 * Loaded in:  templates/admin/base.html.twig (all admin pages)
 * Used by:    #filteredTable
 * Depends on: jstable.min.js (JSTable)
 */

document.addEventListener('DOMContentLoaded', function () {
    const table = document.getElementById('filteredTable');
    if (table && typeof JSTable !== 'undefined') {
        new JSTable('#filteredTable', {
            sortable: true,
            searchable: true,
            perPage: 15,
            perPageSelect: [5, 10, 15, 25, 50, 100]
        });
    }
});
