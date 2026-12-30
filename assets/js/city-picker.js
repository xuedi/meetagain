/**
 * city-picker — Two search boxes, each filtering a list box under it: countries, then cities.
 *
 * Every `[data-city-picker]` block holds a country filter over the country list, a city search over
 * a city list, and a hidden city id. The country filter hides the countries that do not match;
 * the city side stays locked until a country is chosen. Until something is typed, the city list
 * shows the country's largest cities, with a closing hint when there are more. Typing in the city
 * box asks the geo module's city search for matches in that country; choosing one fills the hidden
 * id. Any later keystroke or a new country clears the id, so the form only ever submits a city the
 * directory returned. Arrow down moves from a box into its list; Enter in a box picks the first
 * match.
 *
 * A `[data-city-overlay]` block holds such a picker in a popover modal, working on a draft id. Apply
 * copies the draft into the form's own hidden id and names the city on the page; closing the modal
 * any other way puts the lists back to where they were when it opened.
 *
 * Loaded in:  templates/base.html.twig (all pages), App\AssetMapper\AppBundle::SOURCES
 * Used by:    templates/_form/city.html.twig ([data-city-picker], [data-city-picker-country-filter],
 *             [data-city-picker-country], [data-city-picker-search], [data-city-picker-results],
 *             [data-city-picker-id], [data-city-overlay] and its -name, -open, -value, -apply parts)
 * Depends on: ma-fetch.js (maFetch)
 */

document.addEventListener('DOMContentLoaded', function () {
    const MIN_LENGTH = 2;
    const DELAY_MS = 250;

    const fold = (text) => text.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase().trim();
    const firstVisible = (select) => Array.from(select.options).find((option) => !option.hidden && !option.disabled);

    document.querySelectorAll('[data-city-picker]').forEach((picker) => {
        const filter = picker.querySelector('[data-city-picker-country-filter]');
        const country = picker.querySelector('[data-city-picker-country]');
        const search = picker.querySelector('[data-city-picker-search]');
        const results = picker.querySelector('[data-city-picker-results]');
        const id = picker.querySelector('[data-city-picker-id]');
        if (!country || !search || !results || !id) return;

        let timer = null;
        let latest = 0;
        let listedQuery = '';
        const placeholder = search.placeholder;

        const currentQuery = () => {
            const query = search.value.trim();
            return query.length < MIN_LENGTH ? '' : query;
        };

        const cancelLookup = () => {
            clearTimeout(timer);
            latest++;
        };

        const lock = () => {
            const locked = !country.value;
            search.disabled = locked;
            results.disabled = locked;
            search.placeholder = locked ? picker.dataset.cityPickerLocked : placeholder;
        };

        const chooseCity = () => {
            const option = results.selectedOptions[0];
            id.value = option && !option.disabled ? option.value : '';
        };

        const appendNote = (text) => {
            const note = new Option(text || '', '');
            note.disabled = true;
            results.append(note);
        };

        const render = (cities, cutOff) => {
            const chosen = id.value === '' ? null : Array.from(results.options).find((option) => option.value === id.value);
            results.replaceChildren();
            if (chosen && !cities.some((city) => String(city.id) === chosen.value)) results.append(chosen);
            cities.forEach((city) => results.append(new Option(city.label, city.id)));
            if (cities.length === 0) appendNote(picker.dataset.cityPickerEmpty);
            if (cutOff) appendNote(picker.dataset.cityPickerCutOff);
            if (chosen) results.value = chosen.value;
        };

        const lookup = () => {
            cancelLookup();
            if (!country.value) return;
            const query = currentQuery();
            const url = new URL(picker.dataset.cityPickerUrl, window.location.origin);
            url.searchParams.set('q', query);
            url.searchParams.set('country', country.value);
            const request = latest;
            maFetch(url.toString(), true).then((answer) => {
                if (request !== latest || !Array.isArray(answer?.cities)) return;
                render(answer.cities, answer.cutOff);
                listedQuery = query;
            }).catch(() => {
                if (request === latest && query !== '') results.replaceChildren();
            });
        };

        const pickFirst = (select, event) => {
            const option = firstVisible(select);
            if (!option) return;
            event.preventDefault();
            select.value = option.value;
            select.dispatchEvent(new Event('change', {bubbles: true}));
        };

        if (filter) {
            filter.addEventListener('input', () => {
                const query = fold(filter.value);
                Array.from(country.options).forEach((option) => {
                    option.hidden = query !== '' && !fold(option.text).includes(query);
                });
            });
            filter.addEventListener('keydown', (event) => {
                if (event.key === 'ArrowDown') {
                    event.preventDefault();
                    country.focus();
                }
                if (event.key === 'Enter') pickFirst(country, event);
            });
        }

        country.addEventListener('change', () => {
            id.value = '';
            search.value = '';
            results.replaceChildren();
            lock();
            lookup();
        });

        search.addEventListener('input', () => {
            id.value = '';
            clearTimeout(timer);
            timer = setTimeout(lookup, DELAY_MS);
        });
        search.addEventListener('keydown', (event) => {
            if (event.key === 'ArrowDown') {
                event.preventDefault();
                results.focus();
            }
            if (event.key === 'Enter' && currentQuery() !== '') {
                event.preventDefault();
                if (currentQuery() === listedQuery) pickFirst(results, event);
            }
        });

        results.addEventListener('change', chooseCity);
        picker.addEventListener('city-picker:open', () => {
            if (currentQuery() === '') lookup();
        });
        picker.addEventListener('city-picker:restored', () => {
            cancelLookup();
            listedQuery = currentQuery();
            lock();
        });
        lock();
        if (!picker.closest('[data-city-overlay]')) lookup();
    });

    document.querySelectorAll('[data-city-overlay]').forEach((overlay) => {
        const modal = overlay.querySelector('[popover]');
        if (!modal) return;

        const name = overlay.querySelector('[data-city-overlay-name]');
        const open = overlay.querySelector('[data-city-overlay-open]');
        const value = overlay.querySelector('[data-city-overlay-value]');
        const apply = overlay.querySelector('[data-city-overlay-apply]');
        const picker = modal.querySelector('[data-city-picker]');
        const country = modal.querySelector('[data-city-picker-country]');
        const search = modal.querySelector('[data-city-picker-search]');
        const results = modal.querySelector('[data-city-picker-results]');
        const draft = modal.querySelector('[data-city-picker-id]');
        if (!name || !open || !value || !apply || !country || !search || !results || !draft) return;

        const snapshot = () => ({
            country: country.value,
            search: search.value,
            options: Array.from(results.options),
            id: draft.value,
        });
        let saved = snapshot();

        const restore = () => {
            country.value = saved.country;
            search.value = saved.search;
            results.replaceChildren(...saved.options);
            results.value = saved.id;
            draft.value = saved.id;
            picker.dispatchEvent(new Event('city-picker:restored'));
        };

        modal.addEventListener('beforetoggle', (event) => {
            if (event.newState === 'open') {
                saved = snapshot();
                picker.dispatchEvent(new Event('city-picker:open'));
            } else {
                restore();
            }
        });

        modal.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' && event.target.matches('input')) event.preventDefault();
        });

        apply.addEventListener('click', () => {
            const hasCity = draft.value !== '';
            value.value = draft.value;
            name.textContent = hasCity ? results.selectedOptions[0].text : overlay.dataset.cityOverlayNone;
            name.classList.toggle('has-text-grey', !hasCity);
            open.textContent = hasCity ? overlay.dataset.cityOverlayChange : overlay.dataset.cityOverlaySet;
            saved = snapshot();
            modal.hidePopover();
        });
    });
});
