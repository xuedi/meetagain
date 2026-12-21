/**
 * city-picker — Two search boxes, each filtering a list box under it: countries, then cities.
 *
 * Every `[data-city-picker]` block holds a country filter over the country list, a city search over
 * a city list, and a hidden city id. The country filter hides the countries that do not match;
 * the city side stays locked until a country is chosen. Typing in the city box asks the geo
 * module's city search for matches in that country and lists them; choosing one fills the hidden
 * id. Any later keystroke or a new country clears the id, so the form only ever submits a city
 * the directory returned. Arrow down moves from a box into its list; Enter in a box picks the
 * first match.
 *
 * Loaded in:  templates/base.html.twig (all pages), App\AssetMapper\AppBundle::SOURCES
 * Used by:    templates/_form/city.html.twig ([data-city-picker], [data-city-picker-country-filter],
 *             [data-city-picker-country], [data-city-picker-search], [data-city-picker-results],
 *             [data-city-picker-id])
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
        const placeholder = search.placeholder;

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

        const render = (cities) => {
            results.replaceChildren();
            if (cities.length === 0) {
                results.append(new Option(picker.dataset.cityPickerEmpty || '', '', false, false));
                results.options[0].disabled = true;
                return;
            }
            cities.forEach((city) => results.append(new Option(city.label, city.id)));
        };

        const lookup = () => {
            const query = search.value.trim();
            if (query.length < MIN_LENGTH) {
                results.replaceChildren();
                return;
            }
            const url = new URL(picker.dataset.cityPickerUrl, window.location.origin);
            url.searchParams.set('q', query);
            url.searchParams.set('country', country.value);
            const request = ++latest;
            maFetch(url.toString(), true).then((cities) => {
                if (request === latest && Array.isArray(cities)) render(cities);
            }).catch(() => results.replaceChildren());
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
            if (event.key === 'Enter') pickFirst(results, event);
        });

        results.addEventListener('change', chooseCity);
        lock();
    });
});
