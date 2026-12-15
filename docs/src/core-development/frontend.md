# Frontend

Templates, CSS, admin UI conventions, translations, and HTML sanitization.

---

## Template layout

Templates live in `templates/` and mirror the controller structure:

```
templates/
├── base.html.twig              ← Public site base layout
├── admin/
│   └── base.html.twig          ← Admin section base layout
├── events/
│   ├── index.html.twig         ← Full page
│   ├── details.html.twig       ← Full page
│   └── _event_card.html.twig   ← Fragment (underscore prefix = reusable partial)
├── _components/                ← Reusable snippets across multiple pages
│   └── confirm_modal.html.twig
└── cms/
    └── blocks/                 ← CMS content-block renderers
```

**Naming conventions:**
- `snake_case` for all template files
- Prefix fragments (partials) with `_` — e.g. `_event_card.html.twig`
- `templates/_components/` for snippets included in multiple different pages
- `templates/{page}/_partials/` for sub-sections specific to one page

**Key blocks** in `base.html.twig` to override in child templates:

| Block | Purpose |
|---|---|
| `title` | `<title>` content |
| `content` | Main page content |
| `stylesheets` | Extra `<link>` tags |
| `javascripts` | Extra `<script>` tags |

---

## Twig namespaces

| Namespace | Resolves to |
|---|---|
| (no prefix) | `templates/` |
| `@PluginName/` | `plugins/plugin-name/templates/` |

Plugin templates always use their own namespace:

```twig
{# In a plugin template: #}
{% extends '@MyPlugin/base.html.twig' %}

{# Core template including a plugin partial: #}
{{ plugin.getEventTile(event.id)|raw }}
```

---

## Asset Pipeline

Assets are managed by **Symfony AssetMapper** — no Node.js required.

### Directory layout

```
assets/
├── styles/
│   ├── app.scss          ← SCSS entry point (imports Bulma, fonts, custom)
│   ├── custom.scss       ← theme overrides and custom rules
│   ├── fonts.scss        ← @font-face declarations
│   └── vendor/           ← vendored CSS/SCSS (leaflet, fancybox, flatpickr, etc.)
├── js/
│   ├── app.js            ← minimal AssetMapper entry point
│   ├── custom.js         ← main app JS (progressive enhancement)
│   └── vendor/           ← vendored JS (leaflet, fancybox, chart.js, etc.)
├── images/               ← static images (flags, logo, 404, defaults, leaflet markers)
└── fonts/                ← web fonts (Inter, FontAwesome, captcha)
```

### Referencing assets in templates

Always use `{{ asset('...') }}` — never hard-code paths:

```twig
{# Core CSS (compiled from app.scss) #}
<link rel="stylesheet" href="{{ asset('styles/app.css') }}">

{# Core JS #}
<script src="{{ asset('js/custom.js') }}" defer></script>

{# Page-specific vendor libraries — in {% block stylesheets %} / {% block javascripts %} #}
{% block stylesheets %}
    {{ parent() }}
    <link rel="stylesheet" href="{{ asset('styles/vendor/leaflet.css') }}">
{% endblock %}

{% block javascripts %}
    {{ parent() }}
    <script src="{{ asset('js/vendor/leaflet.js') }}" defer></script>
{% endblock %}

{# Images #}
<img src="{{ asset('images/logo.webp') }}" alt="Logo">
```

### Development workflow

```bash
just appAssetsWatch    # watch SCSS for changes during development
just appAssets         # compile + version all assets for production
```

### Adding custom styles

Edit `assets/styles/custom.scss`. It is imported last in `app.scss` so rules here
override Bulma defaults. Use Bulma's CSS custom properties (`var(--bulma-*)`) for
theme-aware overrides.

---

## Bulma CSS

The entire UI uses [Bulma](https://bulma.io/) compiled from SCSS source — no other CSS framework. Keep styling minimal.

**Use these elements:**

```twig
{# Layout #}
<div class="container">
<div class="columns">
<div class="column is-6">

{# Tables #}
<table class="table is-fullwidth">

{# Forms #}
<div class="field">
<div class="control">
<input class="input" type="text">
<div class="select">
<textarea class="textarea">

{# Buttons — only for form submits #}
<button class="button is-primary">Save</button>
<a href="..." class="button is-light">Cancel</a>
```

**Avoid:** `box`, `card`, `notification`, `message`, `hero`, `section`, `tag` (for status),
`buttons` group wrapper. These add visual weight without benefit.

**Icons:** Font Awesome via `<span class="icon"><i class="fa fa-edit"></i></span>`.

---

## Admin UI conventions

The admin interface follows a minimal design philosophy. See the full spec in
the internal admin design guidelines.

### Table lists

The standard pattern for list pages:

```twig
<div class="container">
    <table id="filteredTable" class="table is-fullwidth">
        <thead>
        <tr>
            <th>Name</th>
            <th>Status</th>
            {# Create action in last header column #}
            <th>
                <a href="{{ path('app_admin_entity_create') }}">
                    <span class="icon"><i class="fa fa-plus"></i></span>
                </a>
            </th>
        </tr>
        </thead>
        <tbody>
        {% for item in items %}
            <tr class="{{ item.canceled ? 'has-background-danger-light' : '' }}">
                <td>{{ item.name }}</td>
                <td>{{ item.active ? 'Active' : 'Inactive' }}</td>  {# plain text, not tags #}
                <td>
                    <a href="{{ path('app_admin_entity_edit', {'id': item.id}) }}">
                        <span class="icon"><i class="fa fa-edit"></i></span>
                    </a>
                    <a href="{{ path('app_admin_entity_delete', {'id': item.id}) }}">
                        <span class="icon"><i class="fa fa-trash"></i></span>
                    </a>
                </td>
            </tr>
        {% endfor %}
        </tbody>
    </table>
</div>
```

**Standard action icons:**

| Icon | FA class | Use for |
|---|---|---|
| Edit | `fa-edit` | Navigate to edit form |
| Delete | `fa-trash` | Navigate to delete confirmation |
| Create | `fa-plus` | In table header only |
| Cancel | `fa-ban has-text-danger` | Destructive state change |
| Approve | `fa-check has-text-success` | Positive state change |

### Row colour coding

Use light background variants to indicate row state:

| Class | When to use |
|---|---|
| `has-background-danger-light` | Canceled / inactive |
| `has-background-info-light` | Recurring / special |
| `has-background-warning-light` | Featured / next |

### Confirmations

Every confirmation before a consequential action is the confirm modal, an overlay that opens wherever the page is
scrolled. Native browser dialogs are refused by leak-guard's `native-dialog` pattern, and an inline panel revealed
in place is not used for confirmations either.

A one-sentence question needs no template work: `data-confirm` opens the shared modal from `base.html.twig`, on a
`data-post` link, a plain link or a submit button.

```twig
<a href="{{ path('app_admin_entity_delete', {'id': entity.id}) }}" data-post
   data-csrf-token="{{ csrf_token('app_admin_entity_delete' ~ entity.id) }}"
   data-confirm="{{ 'admin_entity.confirm_delete'|trans }}">{{ 'global.button_delete'|trans }}</a>
```

A richer body declares its own modal and opens it from a button:

```twig
<button type="button" class="button is-light" data-confirm-open="entity-delete-confirm">
    {{ 'global.button_delete'|trans }}
</button>

{% include '_components/confirm_modal.html.twig' with {
    'id': 'entity-delete-confirm',
    'title': 'admin_entity.delete_title'|trans,
    'text': 'admin_entity.delete_text'|trans({'%name%': entity.name}),
    'buttonLabel': 'admin_entity.delete_button'|trans,
    'buttonUrl': path('app_admin_entity_delete', {'id': entity.id}),
    'csrfToken': 'app_admin_entity_delete' ~ entity.id,
} only %}
```

`text` is escaped, so it is safe for names and anything else a user typed. `content` is printed raw: use it only
for markup the template builds itself, such as the fields of a modal with its own form, and never put user data
into it. The component's header lists the rest of its parameters. From a script, `maConfirm(text)` asks through the
shared modal and resolves to `true` or `false`.

---

## Translations

Translation keys use `snake_case` and are scoped by concept:

```twig
{# In templates #}
{{ 'event.title.label'|trans }}
{{ 'action.save'|trans }}
{{ 'user.email.placeholder'|trans }}
```

Translation files live in `translations/`:

```
translations/
├── messages.en.yaml
├── messages.de.yaml
└── messages.zh.yaml
```

YAML format — quote values that contain special characters:

```yaml
event.title.label: 'Event title'
event.rsvp.confirm: 'Are you sure you want to RSVP?'
action.save: 'Save'
```

**Workflow for adding new keys:**

1. Add the key and English value to `translations/messages.en.yaml`
2. Run `just translationExtract` to scan all templates for new keys
3. Use your AI agent's translation workflow to fill missing DE/CN keys

---

## HTML sanitization

CMS page content can contain HTML entered by admins. Never use
`|raw` in CMS templates — use `|sanitize_html` instead:

```twig
{# ✅ Safe — strips disallowed tags #}
{{ block.content|sanitize_html('cms.content') }}

{# ❌ Dangerous — XSS risk #}
{{ block.content|raw }}
```

The allowlist is configured in `config/packages/html_sanitizer.yaml`. The `cms.content`
profile allows common formatting tags (`<p>`, `<a>`, `<strong>`, `<ul>`, `<img>`, etc.)
while stripping scripts and event attributes.

For non-CMS content (descriptions entered through validated Symfony forms), standard Twig
auto-escaping is sufficient — no `|raw` or `|sanitize_html` needed.

---

## JavaScript

JavaScript is **progressive enhancement only**. The site must be fully functional without JS.

```twig
{# ✅ Works with and without JS #}
<a href="{{ path('app_event_toggle_rsvp', {event: event.id}) }}"
   class="button is-primary"
   data-action="ajax-toggle-rsvp">
    RSVP
</a>
{# Without JS: full page navigation to controller and back
   With JS: AJAX intercepts, updates UI in place #}

{# ❌ Broken without JS #}
<button onclick="submitRsvp({{ event.id }})">RSVP</button>
```

No inline `<script>` blocks in templates. Use `data-action` attributes and external JS files.
