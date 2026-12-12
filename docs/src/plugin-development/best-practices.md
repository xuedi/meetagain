# Best Practices

Coding patterns that keep plugins safe, correct, and removable.

---

## Return `null`, not empty string

`null` signals "nothing to render" and lets the core skip the render call entirely.
An empty string renders as blank HTML, which wastes a template render and may break layout.

```php
// Correct
public function getEventTile(int $eventId): ?string
{
    return null;
}

// Wrong
public function getEventTile(int $eventId): ?string
{
    return ''; // Empty string is not the same as "nothing to show"
}
```

---

## Make services `readonly`

Declare service classes `readonly` to make dependencies explicit and prevent accidental mutation:

```php
readonly class YourService
{
    public function __construct(
        private YourRepository $repository,
        private Environment $twig,
    ) {}
}
```

Exception: if you need a per-request memo field (e.g. a cached query result), the class cannot
be `readonly`. In that case, document why.

---

## Never modify core entities

Do not add properties to core entities (`Event`, `User`, `Member`, etc.) or create Doctrine
associations from core to plugin entities. Instead,
use [junction tables with INT IDs](architecture.md#use-int-ids-not-foreign-keys).

This keeps the plugin removable without leaving orphaned schema changes in core.

---

## Make item content multilingual

Store translatable content (name, description, ...) in a per-language side entity - a
`*Translation` with a `language` char(2) column, a unique `(language, item)` constraint, and one row
per language - not in single columns on the item. This keeps content editable in every language
independent of the visitor's UI language.

For the edit form, use the core helper `App\Item\TranslationFormHelper` with the shared
`_components/item/translation_fields.html.twig` partial: `addTranslatedFields()` builds one unmapped
`"{field}-{code}"` child per enabled language (seeded from the item's translations), and
`extractTranslations()` reads them back per language on save. The partial renders a language toggle
that is decoupled from the navbar UI switch. The dishes plugin (`Plugin\Dishes\Form\DishEditType`,
`Plugin\Dishes\Controller\DishController::edit`) is the reference implementation.

Never key content editing off `$request->getLocale()` - that ties which translation you can edit to
the UI language.

---

## Show dates through the display filters

Every visitor and every group can choose how dates look, so a plugin template never prints a date with a literal
format. Use `{{ value|display_date }}`, `{{ value|display_datetime }}` or `{{ value|display_time }}`; in PHP, inject
`App\DateFormat\Preference` and call `display($date, Kind::Date)`. Keep `|date('Y-m-d')` only for machine output -
an attribute value, a file name, a sort or grouping key.

A plugin email puts `Module\Email\Contract\DateValue::date($date)` (or `dateTime()`, `time()`) into its context
instead of a formatted string; the mail queue formats it for each recipient.

---

## Put help text in the info layout

A page that explains itself beside its content wraps that content in `_components/info_layout.html.twig` instead
of building its own side column. The component owns the column widths and lets a signed-in member hide the help; the
choice is remembered per key.

```twig
{% embed '_components/info_layout.html.twig' with {key: 'myplugin_page.info'} %}
    {% block info_main %}...your page content...{% endblock %}
{% endembed %}
```

The key is a translation prefix of your own namespace. Each box is `<key>_<n>_title`, paragraphs `<key>_<n>_p1`,
`_p2`, ... and list items `<key>_<n>_li1`, `_li2`, ..., counted from `_1` until a number is missing. A box that needs
links or conditions goes into your own `{% block info_boxes %}`; `{{ parent() }}` inside it renders the translated
boxes first. Pass `width: 'aside'` for a wide page that needs a narrow column, and `hideable: false` when the box
states what the member agrees to. The docblock of the component lists every parameter, and the component gallery in
the admin area shows it live.

---

## Use `#[AutoconfigureTag]` for auto-registration

Optional interface implementations are discovered automatically when you add the tag attribute.
No manual entry in `services.yaml` is needed:

```php
#[AutoconfigureTag('app.event_filter')]
readonly class MyFilter implements EventFilterInterface
{
    // ...
}
```

If you forget the tag, the interface will be ignored silently — this is the most common cause
of filters and handlers not firing. See [Troubleshooting](troubleshooting.md).

---

## Handle missing data gracefully

Always null-check before rendering templates. Do not let a missing database row cause an error:

```php
public function getEventTile(int $eventId): ?string
{
    $data = $this->repository->find($eventId);

    if ($data === null) {
        return null; // Nothing to show — not an error
    }

    return $this->twig->render('@YourPlugin/tile.html.twig', ['data' => $data]);
}
```

---

## Use priority for ordering

When multiple plugins implement the same interface, priority controls execution order.
Higher number runs first. The default for core is typically 100.

```php
public function getPriority(): int
{
    return 100; // Runs before priority 50, after priority 200
}
```

Avoid magic values — document why you chose a specific priority if it's not the default.

---

## No foreign key constraints

Plugin database tables must not add foreign key constraints to core tables.
Core tables must be droppable without affecting plugins, and plugins must be removable
without leaving broken FK references in core.

Use `INT` columns and resolve references in application code, not at the database layer.

---

## Document your plugin

Every plugin should have a `README.md` at its root. Minimum content:

- **Purpose** — what problem this plugin solves
- **Interfaces implemented** — which optional hooks are used
- **Configuration** — any settings or environment variables required
- **Quick start** - how to enable it on a dev instance

This is especially important for plugins that are published or shared with other developers.
