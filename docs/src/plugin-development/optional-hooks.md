# Optional Hooks

Plugins implement additional interfaces only for the capabilities they need. Each interface is auto-registered via
`#[AutoconfigureTag]` — no manual service config required.

---

## Capabilities at a glance

| Interface                                                    | When to use it                                        | Key method                                             |
|--------------------------------------------------------------|-------------------------------------------------------|--------------------------------------------------------|
| `Plugin` (base interface)                                    | Serve CSS/JS assets from your plugin                  | `getStylesheets()`, `getJavascripts()`                 |
| `AdminNavigationInterface`                                   | Add sections and links to the admin sidebar           | `getAdminNavigation()`                                 |
| `EventFilterInterface`                                       | Control which events are visible                      | `getEventIdFilter()`                                   |
| `CmsFilterInterface`                                         | Control which CMS pages are visible                   | `getCmsPageSlugs()`                                    |
| `ReservedSlugProviderInterface`                              | Reserve slugs the CMS editor must refuse to assign    | `getReservedSlugs()`                                   |
| `HeadHtmlProviderInterface`                                  | Add markup to the document `<head>`                   | `getHeadHtml()`                                        |
| `Publisher\PageHeading\PageHeadingProviderInterface`         | Replace the heading of a core list page               | `getPageHeading()`                                     |
| `Footer\BarProviderInterface`                                | Add a full-width bar under the footer columns         | `getFooterBarHtml()`                                   |
| `CmsPage\NoteProviderInterface`                              | Add a note below the body of a CMS page               | `getNoteHtml()`                                        |
| `Member\DirectoryCaptionProviderInterface`                   | Add a caption beside the member directory headline    | `getDirectoryCaptionHtml()`                            |
| `MemberFilterInterface`                                      | Filter which members appear in lists                  | `getUserIds()`                                         |
| `ModerationFilterInterface`                                  | Refuse a moderation action on a member                | `mayModerate()`                                        |
| `EventFilterFormContributorInterface`                        | Add fields to the event filter form                   | `addFields()`                                          |
| `NotificationProviderInterface`                              | Add informational items to the notification bell      | `getNotifications()`                                   |
| `ReviewNotificationProviderInterface`                        | Add approve/deny items to the review page             | `getReviewItems()`, `approveItem()`, `denyItem()`      |
| `EntityActionInterface`                                      | React to core entity lifecycle events                 | `handleEntityAction()`                                 |
| `MetaEnricherInterface`                                      | Enrich metadata on all activity types                 | `enrich()`                                             |
| `MessageInterface`                                           | Define a new activity type with display rendering     | `getType()`, `validate()`, `render()`                  |
| `SitemapPublisherInterface`                                  | Contribute URLs to `/sitemap.xml`                     | `getPriority()`, `getSitemapUrls()`                    |
| `SitemapUrlFilterInterface`                                  | Keep a published URL out of `/sitemap.xml`            | `isListed()`                                           |
| `WellKnownProviderInterface`                                 | Serve a document under `/.well-known/`                | `getSuffix()`, `getPriority()`, `provide()`            |
| `UrlOwnerProviderInterface`                                  | Name the host that owns a route                       | `getOwnerHost()`                                       |
| `Support\AudienceProviderInterface`                          | Decide who reads a contact-form message               | `getAudience()`                                        |
| `FollowerEventNotificationFilterInterface`                   | Drop follower-RSVP email recipients per event         | `isFollowerAllowed()`                                  |
| `ImageAttributionFilterInterface`                            | Narrow which attributed images `/attributions` shows  | `getVisibleImageIdFilter()`, `getCacheScope()`         |
| `DataHotfixInterface`                                        | Ship a one-off data repair that runs once per DB      | `getIdentifier()`, `execute()`                         |
| `Module\Task\Contract\TaskInterface`                         | Run periodic work on a cron cadence                   | `getIdentifier()`, `getCadence()`, `run()`             |
| `Module\Task\Contract\WakeableInterface`                     | Run a task at the moment its next work is due         | the same, and `nextDue()`                              |
| `Module\Task\Contract\ActionInterface`                       | Offer an admin-started job on the Maintenance page    | `getParameters()`, `run()`                             |
| `Item\Location\CityDefaultProviderInterface`                 | Pre-fill the city of a new location                   | `getDefaultCityId()`                                   |
| `Item\Location\ValueKeeperInterface`                        | Keep a location's values outside its row              | `getNotice()`, `save()`, `getOriginal()`               |
| `Item\Location\PickerInterface`                             | Offer existing places before the new-location form    | `render()`                                             |
| `SecurityProviderInterface`                                  | Participate in live security event detection          | `observe()`, `scanRetrospective()`                     |
| `DescriptorInterface`                                        | Add a settings section to your plugin's settings page | `getFormType()`, `createDefault()`, `applyForm()`      |
| `ScopedDataInterface`                                        | Delete the rows you keep under a settings scope       | `purgeScope()`                                         |
| `TaggableTypeProviderInterface`                              | Give an item type a tag vocabulary                    | `getPluginKey()`, `getTypeKey()`, `getLabelKey()`      |
| `ReportableTypeProviderInterface`                            | Let any visitor report an item of your type           | `getItemLabel()`, `getItemPath()`, `getItemAuthorId()` |
| `Tag\CreationHandlerInterface`                               | Claim a tag row the moment it is created              | `onTagCreated()`                                       |
| `Tag\DeletionHandlerInterface`                               | Release what you attached before a tag row is removed | `onTagDeleted()`                                       |
| `Event\ImageBoxProviderInterface`                            | Replace the event page's image box with your own      | `getPluginKey()`, `renderImageBox()`                   |
| `Event\EventScopeProviderInterface`                          | Run request-less work under an event's own narrowing  | `runForEvent()`                                        |
| `Comment\TargetProviderInterface`                            | Host the shared comment section on your own pages     | `getTypeKey()`, `getReturnUrl()`, `canComment()`       |
| `Comment\AttachableTargetInterface`                          | Let members attach files to comments on your target   | `canRead()`, `isTextOptional()`                        |
| `Comment\Encryption\KeyProviderInterface`                    | Choose the key comment attachments are sealed under   | `keyForTarget()`, `keyById()`                          |
| `Module\Circulation\Contract\ParticipationProviderInterface` | Let your item type circulate as physical copies       | `isEnabled()`                                          |
| `Module\Circulation\Contract\ContextProviderInterface`       | Decide which shelf circulation rows are filed under   | `getContext()`, `getPriority()`                        |
| `Module\Circulation\Contract\EligibilityProviderInterface`   | Decide who may join a circulation waiting list        | `canRequest()`                                         |
| `Module\Circulation\Contract\DashboardTabInterface`          | Add a tab to the circulation dashboard                | `supports()`, `render()`                               |
| `ContributorInterface`                                       | Carry an item type through export archives            | `exportItems()`, `importItems()`                       |
| `UploadsInterface`                                           | Leave out uploads their uploader did not share        | `getUploaderIds()`                                     |
| `PluginSectionInterface`                                     | Carry your plugin's member data through archives      | `export()`, `import()`                                 |
| `Module\Proposal\Contract\Change\TargetProviderInterface`    | Let members propose reviewable edits to your entities | `validate()`, `apply()`, `canPropose()`, `canReview()` |
| `ConfigPrivacyToggleProviderInterface`                       | Add a privacy toggle, with an optional info line      | `getToggle()`                                          |
| `Module\Email\Contract\SendingIdentityProviderInterface`     | Decide the name, logo and links a mail is sent under  | `resolve()`                                            |
| `AudienceFilterInterface`                                    | Narrow who receives installation-wide mail            | `filterInstallationWideAudience()`                     |
| `EventAnnouncementAudienceFilterInterface`                   | Narrow who receives an event announcement             | `filterEventAnnouncementAudience()`                    |
| `EventDetailVisibilityFilterInterface`                       | Hide an event's details from some viewers             | `isDetailVisible()`                                    |
| `Module\Acknowledgement\Contract\AudienceFilterInterface`    | Narrow who is asked to read a new page version        | `filterAudience()`, `concernsEveryone()`               |
| `App\Service\Member\RestrictionProviderInterface`           | Make a member read-only, with a reason and a way out  | `getRestrictions()`                                    |
| `App\Service\Member\RestrictionManagerInterface`            | Say who decides about a restriction, and lift it      | `mayDecide()`, `lift()`                                |
| `App\Service\Member\RestrictionScopeInterface`              | Take over the restrict button of the member page      | `covers()`, `restrict()`                               |
| `Module\Email\Contract\PushDispatcherInterface`              | Notice a queued message and deliver it another way    | `dispatch()`                                           |

---

## Plugin Assets

Plugins can serve their own CSS and JavaScript through Symfony AssetMapper by implementing two methods on the base
`Plugin` interface.

### Directory structure

Place assets inside your plugin's `assets/` directory:

```
plugins/your-plugin/
└── assets/
    ├── styles/        ← CSS/SCSS files
    ├── js/            ← JavaScript files
    ├── images/        ← Plugin-specific static images
    └── fonts/         ← Plugin-specific fonts (rare)
```

This directory is auto-discovered by the AssetMapper configuration — no core changes needed.

### Returning asset paths from Kernel.php

```php
public function getStylesheets(): array
{
    return ['styles/myplugin.css'];  // relative to plugins/your-plugin/assets/
}

public function getJavascripts(): array
{
    return ['js/myplugin.js'];  // relative to plugins/your-plugin/assets/
}
```

### How paths resolve

| What you return       | File on disk                                     | Logical asset path                        | `asset()` output                                         |
|-----------------------|--------------------------------------------------|-------------------------------------------|----------------------------------------------------------|
| `styles/myplugin.css` | `plugins/your-plugin/assets/styles/myplugin.css` | `plugins/your-plugin/styles/myplugin.css` | `/assets/plugins/your-plugin/styles/myplugin-{hash}.css` |
| `js/myplugin.js`      | `plugins/your-plugin/assets/js/myplugin.js`      | `plugins/your-plugin/js/myplugin.js`      | `/assets/plugins/your-plugin/js/myplugin-{hash}.js`      |

The `PluginExtension` Twig service prefixes your paths with `plugins/your-plugin/` automatically. The base template
wraps each path in `{{ asset(...) }}` — you never call `asset()` yourself from `Kernel.php`.

### Referencing plugin images in CSS

From `plugins/your-plugin/assets/styles/myplugin.css`, images are at `../images/`:

```css
.my-icon {
    background-image: url('../images/icon.svg');
}
```

### Referencing plugin images in Twig

```twig
<img src="{{ asset('plugins/your-plugin/images/icon.svg') }}" alt="">
```

---

## Navigation

### AdminNavigationInterface

**Purpose:** Add sections and links to the admin sidebar (the modern approach — replaces the deprecated
`getAdminSystemLinks()`).

**File:** `src/Admin/Navigation/AdminNavigationInterface.php`

**When called:** When rendering any admin page.

```php
namespace Plugin\YourPlugin\Controller\Admin;

use App\Controller\Admin\AbstractAdminController;
use App\Controller\Admin\AdminNavigationConfig;
use App\Controller\Admin\AdminNavigationInterface;
use App\Entity\AdminLink;
use App\Enum\CoreRole;

class DashboardController extends AbstractAdminController implements AdminNavigationInterface
{
    public function getAdminNavigation(): ?AdminNavigationConfig
    {
        return new AdminNavigationConfig(
            section: 'Your Plugin',
            links: [
                new AdminLink(
                    label: 'menu_admin_dashboard',
                    route: 'app_admin_plugin_dashboard',
                    active: 'dashboard',
                ),
                new AdminLink(
                    label: 'menu_admin_settings',
                    route: 'app_admin_plugin_settings',
                    active: 'settings',
                    role: CoreRole::Admin, // Optional — restrict this link by role
                ),
            ],
            sectionRole: CoreRole::Organizer, // Optional — hide entire section by role
        );
    }
}
```

**AdminLink parameters:**

- `label` — Translation key for link text
- `route` — Symfony route name
- `active` — State identifier (used to highlight the active link)
- `role` — Optional `RoleInterface` value (hides this link if user lacks that role)

**AdminNavigationConfig parameters:**

- `section` — Section heading in the sidebar
- `links` — Array of `AdminLink` objects
- `sectionRole` — Optional `RoleInterface` value (hides the entire section)

### Profile config pages

**Purpose:** Add a page to the member's settings area at `/profile/config`, with its own entry in that area's side
menu.

**How:** Return the entries from `getLinkCollection()` with `withProfileConfigLinks()`. Each `Link` carries the page
URL, a translation key and a priority; the core entries sit at 10 to 100, and "Delete my account" always comes last.
An entry is marked active on its own URL and on every page below it, so `/profile/your-page/new` keeps
`/profile/your-page` highlighted.

The page joins the area by extending `profile/config/_layout.html.twig` and filling two blocks: `config_main` for the
form or list, and `config_info` for an info box that explains it. Leave `config_info` out and `config_main` takes the
full width.

```twig
{% extends 'profile/config/_layout.html.twig' %}

{% block config_main %}
    <div class="box">
        <h1 class="title is-5">{{ 'your_plugin.page_heading'|trans }}</h1>
        ...
    </div>
{% endblock %}

{% block config_info %}
    <div class="box has-background-info-light">
        <h2 class="title is-5">{{ 'your_plugin.info_heading'|trans }}</h2>
        <div class="content"><p>{{ 'your_plugin.info_body'|trans }}</p></div>
    </div>
{% endblock %}
```

A privacy toggle on the Settings page comes from `ConfigPrivacyToggleProviderInterface`; set `hintKey` on the
returned `ConfigPrivacyToggle` to explain it in the row's info icon (desktop only) and in the Privacy info box, or `helpKey` (with
`helpParameters` for its placeholders) for a grey line directly under the row, such as which part of the site the
setting belongs to. The toggle posts only its CSRF token to `toggleUrl`; the handler flips the
value and answers `{"newStatus": bool}` to an AJAX request, or redirects back to the Settings page otherwise.

---

## Filters

Filter interfaces use AND logic with a priority chain: a filter with `getEventIdFilter()` returning a non-empty array
will restrict results to that set. Returning an empty array means "no filtering from this provider."

### EventFilterInterface

**Purpose:** Restrict which events are visible to the current user.

**File:** `src/Filter/Event/EventFilterInterface.php`

**Tag:** `#[AutoconfigureTag('app.event_filter')]`

**When called:** Every event query — lists, searches, and detail pages.

```php
namespace Plugin\YourPlugin\Filter;

use App\Filter\Event\EventFilterInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('app.event_filter')]
readonly class PrivateEventFilter implements EventFilterInterface
{
    public function getPriority(): int
    {
        return 100; // Higher runs first
    }

    public function getEventIdFilter(): array
    {
        // Return IDs of events that SHOULD be visible.
        // Empty array = no filtering from this provider.
        return $this->getVisibleEventIds();
    }

    public function isEventAccessible(int $eventId): bool
    {
        return $this->canUserAccessEvent($eventId);
    }
}
```

**Use cases:** Private/public event visibility, group-based access control.

---

### CmsFilterInterface

**Purpose:** Restrict which CMS pages are visible.

**File:** `src/Filter/Cms/CmsFilterInterface.php`

**Tag:** `#[AutoconfigureTag('app.cms_filter')]`

**When called:** When querying CMS pages.

```php
namespace Plugin\YourPlugin\Filter;

use App\Filter\Cms\CmsFilterInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('app.cms_filter')]
readonly class CmsContextFilter implements CmsFilterInterface
{
    public function getPriority(): int
    {
        return 100;
    }

    public function getCmsPageSlugs(): array
    {
        // Return slugs of pages that SHOULD be visible.
        // Empty array = no filtering.
        return $this->getVisiblePageSlugs();
    }
}
```

---

### Event\ImageBoxProviderInterface

**Purpose:** Take over the image box on the event detail page and render your own in its place. Unlike `getEventTile()`,
which *adds* a box, this *replaces* one that already exists - so your surface inherits the position core gave the image
box instead of appearing somewhere else on the page. The photos plugin uses it to turn a plain image upload into a real
photo album for that event.

**File:** `src/Service/Event/ImageBoxProviderInterface.php`

**Tag:** auto-applied by `#[AutoconfigureTag]` on the interface - just implement it, no attribute needed.

**When called:** Once per event detail page, for signed-in visitors only. Providers are tried in order and the **first**
one returning a non-null string wins; core's own image box renders when nobody claims the slot. `getPluginKey()` must
return your plugin's key - a provider whose plugin is not active for the request is skipped before it is asked.

**Return `null` whenever you do not want the slot**, including when your own setting is off. That is what lets an
installation switch the takeover back off and get core's box again.

```php
namespace Plugin\YourPlugin\Event;

use App\Service\Event\ImageBoxProviderInterface;
use Override;

final readonly class ImageBoxProvider implements ImageBoxProviderInterface
{
    public function __construct(
        private ConfigService $configService,
        private Environment $twig,
    ) {}

    #[Override]
    public function getPluginKey(): string
    {
        return 'your-plugin';
    }

    #[Override]
    public function renderImageBox(int $eventId): ?string
    {
        if (!$this->configService->getConfig()->isEventBox()) {
            return null;
        }

        return $this->twig->render('@YourPlugin/event/image_box.html.twig', ['eventId' => $eventId]);
    }
}
```

**If the box you replace can already hold content, keep showing it.** Core's image box lists images uploaded before your
plugin existed; suppressing the box must not hide them, so render what is there read-only underneath your own surface.

---

### Event\EventScopeProviderInterface

**Purpose:** Let request-less code read an event's world the way a visitor of that event would. A scheduled task, an
import, a data hotfix and a test all run without a request, so anything your installation narrows by - host, language,
whatever else - has nothing to narrow by, and reads come back either empty or from the wrong place.

**File:** `src/Service/Event/EventScopeProviderInterface.php`

**Consumed through:** `App\Service\Event\EventScope::runForEvent(int $eventId, callable $work): mixed` - inject that,
not the interface. Every registered provider is nested around the callback; with none registered the callback simply
runs, which is why a plugin may call it unconditionally.

```php
$photoIds = $this->eventScope->runForEvent($eventId, fn(): array => $this->photoService->getListIds());
```

Implement the interface only if your plugin *is* the thing that narrows. Everyone else consumes `EventScope`.

---

### Event\AdminEntryProviderInterface

**Purpose:** Offer a way into an event's admin page when the current request cannot open it. The public event pages
show an edit pencil to whoever may edit an event. If the admin would refuse the viewer here but would let them in
after a switch your plugin controls, return an entry: a form that performs the switch and then opens the route.

**File:** `src/Event/AdminEntryProviderInterface.php`

**Returns:** `App\Event\AdminEntry` - the form's `action` URL and its hidden `fields` - or `null` when you have nothing
to offer. The first non-null entry wins. The pencil posts the form, so the target must accept POST, check its own
CSRF token, and still run every access check of the page it redirects to.

```php
public function entryFor(int $eventId, string $route, array $parameters): ?AdminEntry
```

Keep it cheap: it is asked once per event on the event list, for every logged-in viewer who cannot edit the event
directly.

---

### ReservedSlugProviderInterface

**Purpose:** Reserve URL slugs so the CMS editor refuses to assign them to a page. Useful when your plugin registers a
fixed route (e.g. `/pricing`) that takes precedence over the CMS catch-all: without reserving the slug, an editor could
save a `pricing` page that silently never renders because your route wins.

**File:** `src/Cms/ReservedSlug/ReservedSlugProviderInterface.php`

**Tag:** auto-applied by `#[AutoconfigureTag]` on the interface - just implement it, no attribute needed.

**When called:** When the CMS editor validates a page slug on save. All providers' results are unioned: a slug any
provider returns is reserved.

```php
namespace Plugin\YourPlugin\Cms\ReservedSlug;

use App\Cms\ReservedSlug\ReservedSlugProviderInterface;

final readonly class MyRouteSlugProvider implements ReservedSlugProviderInterface
{
    public function getReservedSlugs(): iterable
    {
        // Slugs your plugin's fixed routes claim. Keep in sync with your routes.
        return ['pricing', 'features'];
    }
}
```

---

### HeadHtmlProviderInterface

**Purpose:** Contribute markup to the document `<head>` on every page. Use it for anything that has to live in the head
and cannot be expressed as a plain asset path - a tag carrying `data-*` attributes, a `<link>` with computed
attributes, structured data. Plain CSS and JS files belong in `getStylesheets()` / `getJavascripts()` instead.

**File:** `src/Publisher/HeadHtml/HeadHtmlProviderInterface.php`

**Tag:** auto-applied by `#[AutoconfigureTag]` on the interface - just implement it, no attribute needed.

**When called:** Once per rendered page, from `base.html.twig`. All providers are unioned; returning `null` or an empty
string contributes nothing, so gate inside the method and stay silent when your conditions are not met.

**The output is rendered unescaped.** Escape every value you interpolate - a value that reaches an attribute
unescaped is an XSS hole on every page of the site.

```php
namespace Plugin\YourPlugin\Publisher\HeadHtml;

use App\Publisher\HeadHtml\HeadHtmlProviderInterface;

final readonly class MyHeadProvider implements HeadHtmlProviderInterface
{
    public function __construct(private MySettings $settings) {}

    public function getHeadHtml(): ?string
    {
        $value = $this->settings->getValue();
        if ($value === null) {
            return null;
        }

        return sprintf(
            '<meta name="my-plugin" content="%s">',
            htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
        );
    }
}
```

---

### User action markers in templates

**Purpose:** Frontend templates name the user actions their elements stand for, so a plugin can listen to them - to
count how often a form is submitted or a call to action is used, for example - without the core knowing who
listens. The markers are plain data attributes and do nothing on their own.

- An element carries `data-action="{area}-{object}-{verb}"`: `event-rsvp-click`, `register-form-submit`,
  `profile-privacy-toggle`. The verb is one of `click`, `submit`, `toggle`, `select`, `open`, `error` and
  `success`.
- Optional properties sit beside it as `data-action-place` (which instance of a repeated element: `hero`,
  `sidebar`), `data-action-value` (a fixed option key on a tab, radio or `<option>`), `data-action-field` (the
  names of the form fields that failed validation) and `data-action-reason` (a fixed key for why a form without field
  errors was refused). They never carry ids, names or anything a visitor typed.
- `error` and `success` markers are hidden `<span>` elements present on page load: a form re-rendered with errors, or
  the page that confirms an outcome.
- An outcome behind a redirect is a flash of type `action` whose message is the action name; `base.html.twig`
  renders it as a hidden marker on the next page.

```twig
<form method="post" data-action="login-form-submit">
<a href="..." class="button" data-action="event-share-click" data-action-place="sidebar">
```

```php
$this->addFlash('action', 'support-form-success');
```

A listener is one script, delivered through `getJavascripts()` or a `HeadHtmlProviderInterface`, that binds
delegated `click`, `change` and `submit` handlers on the document and reads the attributes. Admin templates carry no
markers. Your own plugin's templates can carry them too; name the area after your plugin key.

---

### Footer\BarProviderInterface

**Purpose:** Contribute markup to a full-width bar under the footer columns, on every page that renders the footer -
a copyright line, a licence note, a row of small links. Content for the left footer column belongs in
`getFooterAbout()` instead.

**File:** `src/Publisher/Footer/BarProviderInterface.php`

**Tag:** auto-applied by `#[AutoconfigureTag]` on the interface - just implement it, no attribute needed.

**When called:** Once per rendered page, from `base_footer.html.twig`. All providers are unioned; returning `null` or an
empty string contributes nothing, and core renders no bar at all when every provider is silent. Core adds no wrapper
or styling, so ship your own wrapper element and its CSS through `getStylesheets()`.

**The output is rendered unescaped.** Render it from a Twig template, which escapes for you, rather than concatenating
strings.

```php
namespace Plugin\YourPlugin\Footer;

use App\Publisher\Footer\BarProviderInterface;
use Twig\Environment;

final readonly class FooterBar implements BarProviderInterface
{
    public function __construct(private Environment $twig) {}

    public function getFooterBarHtml(): ?string
    {
        return $this->twig->render('@YourPlugin/footer_bar.html.twig');
    }
}
```

---

### CmsPage\NoteProviderInterface

**Purpose:** Put a small note below the body of a CMS page, such as when its text was last approved.

**File:** `src/Publisher/CmsPage/NoteProviderInterface.php`

**Tag:** auto-applied by `#[AutoconfigureTag]` on the interface - just implement it, no attribute needed.

**When called:** Once per CMS page view, with the page id and the reader's locale. It runs outside the page's cached
body, so it may change without clearing a cache, and has to be cheap for pages it says nothing about. All providers are
unioned; `null` or an empty string contributes nothing. Core supplies the container.

**The output is rendered unescaped.** Render it from a Twig template, which escapes for you.

---

### Member\DirectoryCaptionProviderInterface

**Purpose:** Put a short caption to the right of the `/members` headline, for example to say whom the directory lists
when your plugin keeps a member list of its own that visitors could mistake it for.

**File:** `src/Service/Member/DirectoryCaptionProviderInterface.php`

**Tag:** auto-applied by `#[AutoconfigureTag]` on the interface - just implement it, no attribute needed.

**When called:** Once per directory page. The first provider that returns a string wins; return `null` to leave the
slot to the next one. Core renders the headline alone when every provider is silent.

**The output is rendered unescaped.** Render it from a Twig template, which escapes for you.

```php
namespace Plugin\YourPlugin\Member;

use App\Service\Member\DirectoryCaptionProviderInterface;
use Twig\Environment;

final readonly class DirectoryCaption implements DirectoryCaptionProviderInterface
{
    public function __construct(private Environment $twig) {}

    public function getDirectoryCaptionHtml(): ?string
    {
        return $this->twig->render('@YourPlugin/directory_caption.html.twig');
    }
}
```

---

### MemberFilterInterface

**Purpose:** Restrict which members appear in member lists.

**File:** `src/Filter/Member/MemberFilterInterface.php`

**Tag:** `#[AutoconfigureTag('app.member_filter')]`

**When called:** When rendering member lists.

```php
namespace Plugin\YourPlugin\Filter;

use App\Filter\Member\MemberFilterInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('app.member_filter')]
readonly class GroupMemberFilter implements MemberFilterInterface
{
    public function getPriority(): int
    {
        return 100;
    }

    public function getUserIds(): array
    {
        // Return IDs of users that SHOULD be visible.
        // Empty array = no filtering.
        return $this->getVisibleUserIds();
    }
}
```

---

### SitemapPublisherInterface

**Purpose:** Contribute URL entries to the sitemap served at `/sitemap.xml`.

**File:** `src/Publisher/Sitemap/SitemapPublisherInterface.php`

**Tag:** Auto-tagged via `#[AutoconfigureTag]` on the interface.

**When called:** On each `/sitemap.xml` request. The core `SitemapService` collects all publishers in priority order
(higher first) and writes their URLs into a single flat `<urlset>`.

```php
namespace Plugin\YourPlugin\Publisher\Sitemap;

use App\Publisher\Sitemap\SitemapPublisherInterface;
use App\Publisher\Sitemap\SitemapUrl;
use DateTimeImmutable;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

readonly class YourPluginSitemapPublisher implements SitemapPublisherInterface
{
    public function __construct(
        private UrlGeneratorInterface $urlGenerator,
    ) {}

    public function getPriority(): int
    {
        return 10;
    }

    public function getSitemapUrls(): array
    {
        return [
            new SitemapUrl(
                loc: $this->urlGenerator->generate('your_plugin_page', [], UrlGeneratorInterface::ABSOLUTE_URL),
                lastmod: new DateTimeImmutable(),
                priority: 0.7,
            ),
        ];
    }
}
```

Return an empty array to skip on the current request (e.g. a marketing-route publisher that only emits on the platform
host).

**What belongs in a sitemap:**

- Public pages only - skip anything behind `IsGranted` stronger than `PUBLIC_ACCESS`. Crawlers cannot follow auth-gated
  routes; emitting them just bounces them off your login page.
- Skip token/POST flows (`/register/verify/{code}`, password-reset confirms, redirect handlers).
- Auth utility pages (login, register, reset, cookie) belong in core's publisher only - plugins should not duplicate
  them. Use a low priority (`0.3`) so they don't steal crawl budget from content pages.
- Detail pages should carry a `lastmod` (use the entity's `updatedAt` or `createdAt`); index pages rarely need one.
- Respect visibility filters: if your repository already applies the filter chains (e.g. `getApprovedList()`), reuse
  that path so a sitemap only lists content the serving host can actually show.

**Taking a URL out again:** implement `SitemapUrlFilterInterface` (`src/Filter/Sitemap/SitemapUrlFilterInterface.php`)
when another publisher - core's included - emits a URL your plugin knows is not canonical, for example a page your
plugin serves under a second path and canonicalises elsewhere. A row is listed only when every filter returns `true`
from `isListed()`, and the filter runs before the duplicate check.

---

### WellKnownProviderInterface

**Purpose:** Serve a discovery document under `/.well-known/` - the namespace RFC 8615 reserves for machine-readable
site metadata. Typical uses are app-association files (`assetlinks.json`, `apple-app-site-association`) or a protocol
manifest your plugin actually implements.

**File:** `src/Publisher/WellKnown/WellKnownProviderInterface.php`

**Tag:** Auto-tagged via `#[AutoconfigureTag]` on the interface.

**When called:** On a `GET /.well-known/{suffix}` request whose suffix matches `getSuffix()`. Providers sharing a
suffix are tried highest priority first, and the first non-null `WellKnownDocument` wins. Core uses priority `0`;
use `100` to override a core document.

```php
namespace Plugin\YourPlugin\Publisher\WellKnown;

use App\Publisher\WellKnown\WellKnownDocument;
use App\Publisher\WellKnown\WellKnownProviderInterface;
use Symfony\Component\HttpFoundation\Request;

readonly class AssetLinksProvider implements WellKnownProviderInterface
{
    public function getSuffix(): string
    {
        return 'assetlinks.json';
    }

    public function getPriority(): int
    {
        return 0;
    }

    public function provide(Request $request): ?WellKnownDocument
    {
        return WellKnownDocument::json([
            [
                'relation' => ['delegate_permission/common.handle_all_urls'],
                'target' => ['namespace' => 'android_app', 'package_name' => 'org.example.app'],
            ],
        ]);
    }
}
```

`WellKnownDocument` has three factories: `of($body, $contentType, $maxAge)` for arbitrary content,
`json($data, $contentType, $maxAge)`, and `redirect($url)` for documents specified as a redirect.

**Rules:**

- Return `null` to decline - the next provider runs, and a fully unclaimed suffix stays a 404. That 404 is load-bearing:
  core scores `/.well-known/*` probes as scanner activity, so never claim a suffix just to return an empty 200.
- Only advertise what exists. A manifest describing an endpoint your plugin does not actually serve is worse than no
  manifest at all.
- Generate per-request from `$request` rather than returning a constant, so multi-domain installations get the right
  host in every URL.
- Plugins can only contribute under `/.well-known/`. Root-level files such as `llms.txt` need a core route, because the
  site root is shared with the CMS slug router.

---

### PushDispatcherInterface

Called once for every message the mail queue accepts, right after the row is persisted and before the flush. Use it
to deliver the same event over another channel without touching the code that triggered it: every notification the
installation sends passes through this one seam, so you do not have to hook each trigger separately.

```php
final readonly class MyDispatcher implements PushDispatcherInterface
{
    #[Override]
    public function dispatch(string $identifier, string $recipient, ?DateTimeImmutable $deadline): void
    {
        // $identifier is the stable template identifier, $deadline the sender's own cut-off.
    }
}
```

Three rules:

- **Never throw.** A failure here must not stop the message being sent. Catch everything and log it.
- **Never flush.** Persist what you need and let the caller's flush carry it, or you will break callers that
  enqueue in bulk and flush once.
- **Decide for yourself whether the identifier is yours.** Every identifier is offered to every implementation.
  Account and security mail reaches you too, and pushing a password reset somewhere is a phishing lesson nobody
  needs.

Messages nothing actually happened about - a preview sweep, an operator sending a test - never reach your
dispatcher, and neither does mail from a type whose `pushOnEnqueue()` is false. That type's sender pings through
`MailerInterface::dispatchPush()` instead, which reaches your dispatcher without a queued message.

### UrlOwnerProviderInterface

**Purpose:** Decide which host owns a route. The owner is the host whose pages declare the canonical URL and the only
host whose `/sitemap.xml` advertises them. Core resolves ownership to the configured `website_host`, so an installation
with no implementation keeps every page self-canonical and one complete feed.

**File:** `src/Publisher/UrlOwner/UrlOwnerProviderInterface.php`

**Tag:** Auto-tagged via `#[AutoconfigureTag]` on the interface.

**Contract:** return an absolute origin (`https://host`, no path) to claim the route for that host, or `null` to defer
to the next provider. A route no provider claims belongs to whichever host serves it - so only claim a route when it
genuinely belongs somewhere else, never to restate the obvious.

**Example:** a plugin that serves the same application on several domains, where sign-up should rank on one of them.

```php
namespace Plugin\YourPlugin\Seo;

use App\Publisher\UrlOwner\UrlOwnerProviderInterface;

readonly class UrlOwnerProvider implements UrlOwnerProviderInterface
{
    public function getOwnerHost(string $route, array $parameters): ?string
    {
        if (!in_array($route, ['app_login', 'app_register', 'app_reset'], true)) {
            return null;
        }

        return $this->isOnTheSignUpDomain() ? null : 'https://signup.example.org';
    }
}
```

**Replaces `SitemapEventVisibilityFilterInterface`.** That interface was an all-or-nothing veto on event URLs and could
not express "these events, not those". Ownership subsumes it: an event URL is emitted by the host that owns it, so a
plugin that used the veto to keep events off a secondary domain now claims `app_event_details` for the primary one.

---

## Permissions and access control

Event-scoped action gating (RSVP, comments, uploads) and custom runtime permission checks are implemented as standard
Symfony voters — no custom interfaces or tags required.

See [Permissions](permissions.md) for the full guide.

---

## Content

### EventFilterFormContributorInterface

**Purpose:** Add custom fields to the event filter form.

**File:** `src/Form/EventFilterFormContributorInterface.php`

**Tag:** `#[AutoconfigureTag('app.event_filter_form_contributor')]`

**When called:** When building the event filter form.

```php
namespace Plugin\YourPlugin\Form;

use App\Form\EventFilterFormContributorInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;

#[AutoconfigureTag('app.event_filter_form_contributor')]
readonly class CategoryFilterContributor implements EventFilterFormContributorInterface
{
    public function addFields(FormBuilderInterface $builder): void
    {
        $builder->add('category', ChoiceType::class, [
            'label' => 'Category',
            'choices' => [
                'All Categories' => null,
                'Indoor' => 'indoor',
                'Outdoor' => 'outdoor',
            ],
            'required' => false,
        ]);
    }
}
```

---

### Comment\TargetProviderInterface

**Purpose:** Make one of your entities commentable, reusing the core comment table, routes, sanitization and
templates. Anything with a detail page - a photo, a recipe, a book - can host the same discussion surface the
event page uses.

**File:** `src/Comment/TargetProviderInterface.php`

**Tag:** `#[AutoconfigureTag]` on the interface - implementing it is enough, no manual service config.

**When called:** When a page renders `comment_section()`, and on every POST to the comment routes.

```php
namespace Plugin\YourPlugin\Comment;

use App\Comment\TargetProviderInterface;
use Override;
use Plugin\YourPlugin\Repository\PhotoRepository;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class PhotoTargetProvider implements TargetProviderInterface
{
    public function __construct(
        private PhotoRepository $photos,
        private UrlGeneratorInterface $urlGenerator,
    ) {}

    #[Override]
    public function getTypeKey(): string
    {
        return 'photo';
    }

    #[Override]
    public function getReturnUrl(int $targetId): ?string
    {
        return $this->photos->find($targetId) === null
            ? null
            : $this->urlGenerator->generate('app_plugin_yourplugin_photo_show', ['id' => $targetId]);
    }

    #[Override]
    public function canComment(int $targetId): bool
    {
        return $this->photos->find($targetId)?->isPublished() === true;
    }

    #[Override]
    public function onCommentCreated(int $targetId, int $userId): void
    {
        // optional: log activity, notify the uploader, invalidate a cache
    }
}
```

Then embed the surface in your detail template with one line:

```twig
{{ comment_section('photo', photo.id) }}
```

Notes:

- `getReturnUrl()` is also the existence check. Returning `null` makes the controller respond 404, so a POST for a
  deleted target cannot create an orphan row.
- `onCommentCreated()` receives ids, never the comment entity. Load whatever the side effect needs yourself;
  `EntityManagerInterface::getReference(User::class, $userId)` gives you the author without a query.
- Deletion is **not** yours to decide: the comment's author or a `ROLE_ADMIN` may remove it, always.
- Content is sanitized to plain text on write and re-filtered on render. Do not re-implement either.
- Your delete path **must** call `CommentService::deleteAllFor('photo', $id)`. Comments carry no foreign key to
  your table, so nothing cascades for you.
- To let authors send their own comment to your target's audience by email, also implement
  `App\Comment\SendableTargetInterface`: `canSend()`, `countRecipients()`, `send()` and `sendWording()`. The section
  then shows a send button and a confirm overlay, and core sends each comment at most once. Without the interface
  nothing changes. `App\Comment\EventTargetProvider` is the reference.
- To let members attach files, also implement `App\Comment\AttachableTargetInterface`. `canRead()` is asked on every
  download, so return what your detail page itself checks; `isTextOptional()` says whether a comment that carries a file
  may go without text. The section then shows a file input, images render in the post with a gallery overlay, and
  core stores every file encrypted in the private storage behind a download route that answers 404 to anyone your
  `canRead()` refuses. Deleting comments through `CommentService` deletes their files too.
  `App\Comment\TopicTargetProvider` is the reference.
- Attachments are sealed under one install-wide key unless a `Comment\Encryption\KeyProviderInterface` answers
  first. A plugin that separates content by owner can return a key per owner from `keyForTarget()` and recognise its
  own ids in `keyById()`; return `null` for everything else. Store the key sealed with `SecretBox` and implement
  `SecretBoxConsumerInterface` too, or a key rotation loses every file sealed under it.

---

### Circulation seams

**Purpose:** Turn your item type into something members lend each other in person. The circulation module owns
the copies, the per-title waiting list, the two-sided handover with its own private chat, and the append-only
ledger that records every move; your plugin supplies three answers.

**Files:** `modules/circulation/src/Contract/ParticipationProviderInterface.php`,
`ContextProviderInterface.php`, `EligibilityProviderInterface.php`, `DashboardTabInterface.php` and
`TrustEnabledProviderInterface.php` in the same directory. Import only from `Module\Circulation\Contract\`: the
build fails on anything under the module's `Internal` namespace. `modules/circulation/README.md` describes the
whole system.

**Tag:** `#[AutoconfigureTag]` on each interface - implementing one is enough.

**`ParticipationProviderInterface`** is the switch. The chain takes the first non-null answer, so return
`null` for every type that is not yours. With no implementation anywhere, nothing circulates.

```php
namespace Plugin\YourPlugin\Circulation;

use Module\Circulation\Contract\ParticipationProviderInterface;
use Override;
use Plugin\YourPlugin\Service\ConfigService;

final readonly class ParticipationProvider implements ParticipationProviderInterface
{
    public function __construct(private ConfigService $config) {}

    #[Override]
    public function isEnabled(string $itemType): ?bool
    {
        return $itemType === 'recipe' ? $this->config->getConfig()->isCirculation() : null;
    }
}
```

Wire the surfaces into your templates and you are done - all three Twig functions return nothing while the
switch is off, so they need no guard:

```twig
{{ circulation_warm('recipe', itemIds) }}   {# once per list page, before the loop #}
{{ circulation_badge('recipe', recipe.id) }}
{{ circulation_panel('recipe', recipe.id) }}
<a href="{{ circulation_dashboard_url('recipe') }}">…</a>
```

**`ContextProviderInterface`** mints the opaque string every circulation row is filed under - one shelf per
string. The module registers a fallback returning the item type key at the lowest priority, so implement this only
when one installation needs several separate shelves for the same type. Return the highest priority you want
to win; circulation never parses what you return.

**`EligibilityProviderInterface`** narrows who may join a waiting list. Verdicts compose with AND, `null`
abstains, and a refusal carries the translation key that explains itself to the member:

```php
return EligibilityVerdict::refused('your_plugin.circulation_refused', ['%needed%' => 3]);
```

It is consulted when someone *requests*, not when the copy changes hands, so a refused member is told before
they ever join the queue. It receives the member as `int $userId`, never as an entity.

**`DashboardTabInterface`** appends a tab to `/circulation/{itemType}`. Return your own markup from
`render()` and decide in `supports()` whether the tab applies to the item type and context on screen.

**`TrustEnabledProviderInterface`** switches on trust scoring for your type's circulation, when the trust module
is in use. AND your own trust flag with your circulation flag, so a stale setting cannot turn trust on alone.

---

### NotificationProviderInterface

**Purpose:** Contribute informational items to the notification bell - items that link to a page but need no
approve/deny action (e.g. open polls, unread messages).

**File:** `src/Service/Notification/User/NotificationProviderInterface.php`

**When called:** When rendering the notification menu.

```php
namespace Plugin\YourPlugin\Notification;

use App\Entity\User;
use App\Service\Notification\User\NotificationItem;
use App\Service\Notification\User\NotificationProviderInterface;

readonly class MyNotificationProvider implements NotificationProviderInterface
{
    public function getNotifications(User $user): array
    {
        $activePoll = $this->pollService->getActivePoll();
        if ($activePoll === null) {
            return [];
        }

        return [
            new NotificationItem(
                label: 'Open poll - cast your vote!',
                icon: 'fa-vote-yea',
                route: 'app_plugin_myplugin_poll',
            ),
        ];
    }
}
```

---

### ReviewNotificationProviderInterface

**Purpose:** Surface approve/deny items on the central review page at `/profile/review`. The navbar shows a single
consolidated count entry for all pending review items; the review page renders each item with Approve and Deny buttons.

**File:** `src/Service/Notification/User/ReviewNotificationProviderInterface.php`

**When called:** When the navbar count is computed and when the review page renders.

```php
namespace Plugin\YourPlugin\Notification;

use App\Entity\User;
use App\Service\Notification\User\ReviewNotificationItem;
use App\Service\Notification\User\ReviewNotificationProviderInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

readonly class MyReviewProvider implements ReviewNotificationProviderInterface
{
    public function getIdentifier(): string
    {
        return 'myplugin.pending_items'; // stable forever - never change after deployment
    }

    /** @return ReviewNotificationItem[] */
    public function getReviewItems(User $user): array
    {
        if (!$this->security->isGranted('ROLE_ORGANIZER')) {
            return [];
        }

        return array_map(
            static fn($item) => new ReviewNotificationItem(
                id: (string) $item->getId(),
                description: sprintf("Item '%s' pending approval", $item->getName()),
                canDeny: true,
                icon: 'check',
                fields: [
                    ['label' => 'Name', 'value' => $item->getName()],
                    ['label' => 'Title', 'value' => $item->getPendingTitle(), 'before' => $item->getTitle()],
                ],
            ),
            $this->repository->findPending(),
        );
    }

    public function approveItem(User $user, string $itemId): void
    {
        if (!$this->security->isGranted('ROLE_ORGANIZER')) {
            throw new AccessDeniedException();
        }
        $this->myService->approve((int) $itemId);
    }

    public function denyItem(User $user, string $itemId): void
    {
        if (!$this->security->isGranted('ROLE_ORGANIZER')) {
            throw new AccessDeniedException();
        }
        $this->myService->reject((int) $itemId);
    }
}
```

**Key rules:**

- `getIdentifier()` is embedded in form action URLs - never change it once deployed
- Both `approveItem()` and `denyItem()` must check authorisation themselves and throw `AccessDeniedException` if denied
- `itemId` is always cast to/from string; use `(int) $itemId` to recover the DB id
- `fields` lists one row per field under the description. A row with `before` renders the old and new value side
  by side with the changed words marked; a row without it renders as label and value. Use `longDescription` for free
  text that is not a field
- `image` shows that image's thumbnail in place of the icon, for an item about an image

---

## Lifecycle

### EntityActionInterface

**Purpose:** React to core entity lifecycle events — creation, update, deletion.

**File:** `src/EntityActionInterface.php`

**Tag:** `#[AutoconfigureTag('app.entity_action')]`

**When called:** Whenever a core entity changes state.

```php
namespace Plugin\YourPlugin\Action;

use App\Entity\Action\EntityActionInterface;
use App\Enum\EntityAction;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('app.entity_action')]
readonly class MembershipActionHandler implements EntityActionInterface
{
    public function handleEntityAction(EntityAction $action, int $entityId): void
    {
        match ($action) {
            EntityAction::MemberCreated => $this->onMemberCreated($entityId),
            EntityAction::MemberDeleted => $this->onMemberDeleted($entityId),
            default => null,
        };
    }
}
```

**EntityAction enum values** — the full list of actions you can react to:

| Value                         | Triggered when            |
|-------------------------------|---------------------------|
| `EntityAction::MemberCreated` | A new member joins        |
| `EntityAction::MemberDeleted` | A member is removed       |
| `EntityAction::EventCreated`  | A new event is created    |
| `EntityAction::EventUpdated`  | An event is updated       |
| `EntityAction::EventDeleted`  | An event is deleted       |
| `EntityAction::RsvpAdded`     | A user RSVPs to an event  |
| `EntityAction::RsvpRemoved`   | A user removes their RSVP |

!!! tip Return `null` from the `default` branch of your `match` — it signals "nothing to do"
without throwing an error for unknown future actions.

---

## Activity Logging

### Adding activity message types

Plugins define their own activity types by creating message classes. `MessageFactory` auto-discovers all
`MessageInterface` implementations — no service configuration needed.

**File location:** `plugins/<name>/src/Activity/Messages/<ClassName>.php`

**Naming convention:** Type keys follow `<plugin_key>.<action>` (e.g. `bookclub.suggestion_created`).

```php
namespace Plugin\YourPlugin\Activity\Messages;

use App\Activity\MessageAbstract;

class ItemCreated extends MessageAbstract
{
    public const string TYPE = 'yourplugin.item_created';

    public function getType(): string
    {
        return self::TYPE;
    }

    public function validate(): MessageAbstract
    {
        $this->ensureHasKey('item_id');
        $this->ensureIsNumeric('item_id');

        return $this;
    }

    protected function renderText(): string
    {
        return sprintf('Created item #%d', $this->meta['item_id']);
    }

    protected function renderHtml(): string
    {
        return sprintf('Created item <strong>#%d</strong>', $this->meta['item_id']);
    }
}
```

Then call `ActivityService::log()` from your controller after the state-changing action:

```php
$this->activityService->log(ItemCreated::TYPE, $user, ['item_id' => $item->getId()]);
```

!!! warning When logging destructive actions (delete, reject), read the entity name/title **before**
calling the service method, since the entity may be removed during the operation.

---

### Enriching activity metadata

Implement `MetaEnricherInterface` to inject context into **all** activity types — for example, adding the current group
or domain to every logged action.

```php
namespace Plugin\YourPlugin\Activity;

use App\Activity\MetaEnricherInterface;
use App\Entity\User;

readonly class GroupContextEnricher implements MetaEnricherInterface
{
    public function enrich(string $type, User $user, array $meta): array
    {
        $groupId = $this->resolveCurrentGroupId();
        if ($groupId === null) {
            return [];
        }

        return ['_yourplugin_group_id_' => $groupId];
    }
}
```

**Key rules:**

- Return only the keys to **add**. The original caller's keys always win.
- Use a `_<plugin_key>_` prefix to avoid collisions with other plugins.
- Must not throw — enrichment is best-effort. Failures are logged as warnings.

---

## Email Types

### Adding a custom email type

An email type describes a message; the Email module decides whether it goes out and sends it. Extend
`App\Emails\EmailAbstract` (or implement `Module\Email\Contract\EmailInterface` yourself) and the type appears in
the admin template list, the planned-mail page, the debugging page and the preview sweep on its own.
Only `Module\Email\Contract\` may be imported from the module; `modules/email/README.md` describes the pipeline.

```php
namespace Plugin\YourPlugin\Email;

use App\Emails\EmailAbstract;
use App\Emails\Guard\Rule\RecipientNotBlocklistedRule;
use App\Emails\Guard\Rule\RecipientUserPresentRule;
use App\Emails\MockSampleFactory;
use App\Service\Config\ConfigService;
use Module\Email\Contract\BlocklistInterface;
use Module\Email\Contract\MailerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;

readonly class MyPluginEmail extends EmailAbstract
{
    public function __construct(
        BlocklistInterface $blocklist,
        MockSampleFactory $samples,
        MailerInterface $mailer,
        private ConfigService $config,
    ) {
        parent::__construct($blocklist, $samples, $mailer);
    }

    public function getIdentifier(): string
    {
        return 'myplugin_custom_email';
    }

    public function getTriggerLabel(): string
    {
        return 'myplugin_email.trigger_custom';
    }

    public function getDisplayMockData(string $locale): array
    {
        $sample = $this->samples->create($locale);

        return [
            'subject' => 'My Plugin Notification',
            'context' => ['username' => $sample->recipientName, 'host' => $sample->host, 'lang' => $locale],
        ];
    }

    public function getGuardRules(): array
    {
        return [new RecipientUserPresentRule(), new RecipientNotBlocklistedRule($this->blocklist)];
    }

    public function compose(array $context): array
    {
        $user = $context['user'];

        $email = new TemplatedEmail();
        $email->from($this->config->getMailerAddress());
        $email->to((string) $user->getEmail());
        $email->locale($user->getLocale());
        $email->context(['username' => $user->getName(), 'lang' => $user->getLocale()]);

        return [$email];
    }
}
```

Send it by injecting the class wherever the event happens:

```php
$this->myPluginEmail->send(['user' => $user]);
```

`send()` runs every rule `getGuardRules()` declares, then `compose()`, then drops any message whose recipient is on
the blocklist, and queues the rest; a message worker sends them. `compose()` may return several messages or none.
A rule that answers `Error` means the context you passed is incomplete, and `send()` throws. The context array is
yours: the module hands it back to your rules and `compose()` without reading it.

Optional overrides on `EmailAbstract`:

- `getMaxSendBy()` - a deadline after which the mail is useless (a reminder after the event started). Leave it
  `null` for mail carrying a token with its own expiry.
- `getOrigin()` - the entity the mail is about, which decides who it is sent as (see below).
- `getAttachments()` - file paths, read again at dispatch, so they must outlive the queue row.
- `pushOnEnqueue()` - return `false` when you ping the member yourself and the mail only follows up.

**Templates.** The subject and body an admin edits are keyed by `getIdentifier()`. Ship a default through
`Module\Email\Contract\TemplateProviderInterface`, returning one `TemplateDefinition` (identifier, subject, body,
variables) per type and language; `app:email-templates:seed` stores it. Every variable is HTML-escaped when it is
substituted unless the definition lists it in `htmlVariables`. Reusing a shipped identifier replaces that template.

**Mock data rules:**

- `getDisplayMockData()` receives the locale the viewer selected, and every value it returns must be the
  one that locale would really produce. `lang` is that locale; names, titles and free text are written in
  it; hosts, ids, tokens and amounts do not vary.
- A mock mirrors what the type's `compose()` actually produces, defects included. If `compose()` hardcodes an
  English label, the mock keeps it English - the preview sweep exists to make that visible.
- `MockSampleFactory::create()` returns a shared per-locale sample (people, group, event, dates, sample
  text) so each type composes its context from one table rather than inventing its own.
- `app:email:preview` queues every registered type in every enabled language for the dev mailbox (a message worker
  sends them), so a mock that is missing a template variable shows up as a `{{placeholder}}` in a
  rendered mail.

For **scheduled emails** (sent by the `scheduled-emails` task), implement
`Module\Email\Contract\ScheduledEmailInterface` additionally:

- `getDueContexts(DateTimeImmutable $now): DueContext[]` - return what is due now; return `[]` to skip. Each
  context names its potential recipients; the module sends to each one through the same rules as `send()`.
- `markContextSent(DueContext $context): void` - persist the "sent" state; called once per context
- `getPlannedItems(DateTimeImmutable $from, DateTimeImmutable $to): ScheduledMailItem[]` - shown on
  `/admin/email/planned`
- `getPreviewContexts(DateTimeImmutable $for): DueContext[]` - what the planned page evaluates the rules against

Scheduled mail only goes out between 07:00 and 22:00; your type does not check the time.

To add a rule to types you do not own, implement `Module\Email\Contract\GuardRuleProviderInterface`: its rules
run after the type's own, for the identifiers it returns them for.

### Who a mail looks like it came from

By default every mail is branded from the live request, which is right for a single-site install but wrong
for anything sent from a task or a message worker - neither has a request. Two hooks let a plugin decide it from
stored data instead.

`EmailInterface::getOrigin(array $context): ?object` reports **the entity a message is about**, taken from
the send context. `EmailAbstract` returns `null`, so overriding it is optional; the shipped event mails
return their `Event`, the welcome mail its `User`.

```php
public function getOrigin(array $context): ?object
{
    $event = $context['event'] ?? null;

    return $event instanceof Event ? $event : null;
}
```

`SendingIdentityProviderInterface` turns an origin into the identity the mail is sent under. It is a
provider chain - the first implementation to return non-null wins, and returning `null` defers.

```php
namespace Plugin\YourPlugin\Email;

use Module\Email\Contract\SendingIdentity;
use Module\Email\Contract\SendingIdentityProviderInterface;

readonly class MySendingIdentityProvider implements SendingIdentityProviderInterface
{
    public function resolve(?object $origin, string $locale): ?SendingIdentity
    {
        if (!$origin instanceof MyEntity) {
            return null;
        }

        return new SendingIdentity(
            siteName: $origin->getName(),
            siteUrl: 'https://' . $origin->getDomain(),
            logoUrl: ..., logoHeight: ..., logoImageId: ...,
            greeting: 'The ' . $origin->getName() . ' team',
            links: [['label' => 'Imprint', 'url' => '...']],
            attribution: null,
        );
    }
}
```

Three rules that are easy to get wrong:

- **Resolve from repositories, never from the request.** The whole point is that a send from a task reaches
  the same answer as a web send. Injecting `RequestStack` defeats it.
- **A deferring chain means "ask the request", not "the installation".** If your plugin owns the concept of
  a site, answer for the installation's own site explicitly instead of deferring, or request-time mail
  picks up whichever site the sender happened to be browsing.
- **`attribution` is stored pre-rendered and printed through `|raw`**, so escape every user-supplied part
  before assembling it. It replaces the layout's default `Sent by` line when set.

The result is frozen onto the queue row at enqueue. Nothing is re-resolved at send time, so a later change
to the origin does not retro-brand mail that is already queued. The queue also owns the `host`, `url` and
`greeting` context keys and takes them from the identity - do not set them in `compose()`.

### Who receives installation-wide mail

`AudienceFilterInterface` narrows the recipient list of mail addressed to the installation as a whole -
announcements and the weekly digest. It is a filter chain: every implementation runs, results intersect,
and an implementation may only remove recipients.

```php
public function filterInstallationWideAudience(array $recipients): array
{
    return array_values(array_filter($recipients, $this->belongsHere(...)));
}
```

With no implementation registered the list passes through untouched, which is the correct answer when
there is only one site to belong to.

### Who receives an event announcement

An organizer can send the announcement of a published one-off event once. `EventAnnouncementAudienceFilterInterface`
narrows its recipients - active members who have not switched the announcement off and have not said yes yet - for
that one event. It is the same kind of filter chain: every implementation runs, results intersect, and an
implementation may only remove recipients. Narrow to the people the event belongs to, and return an empty list for
an event that should never be announced.

### Who is asked to read a new page version

An admin can ask the members to read an approved version of a CMS page. Implement
`Module\Acknowledgement\Contract\AudienceFilterInterface` when a page concerns only some of them. `filterAudience()`
gets the page id, the candidate user ids and the moment the version was approved, and returns the ids to keep; drop a
member the page came to concern only after that moment. Filters are applied one after the other, so a filter can only
drop members, never add them. `concernsEveryone()` says whether the page is meant for all members: only then can a
version be mandatory, which restricts whoever declines it. The version pages count and list exactly the members the filters keep.

### What a restricted member can still do

A restricted member reads everything and changes almost nothing: every request that writes is refused, your plugin's
included. Put `#[App\Security\OpenWhileRestricted]` on a controller action, or on the class, when it has to stay open:
deleting one's own content, withdrawing, cancelling, or a private setting. Leave it off for anything that adds content
other members see. In a template, `is_restricted_here()` tells you to show
`_components/restricted_notice.html.twig` in place of an input.

`RestrictionProviderInterface` adds a cause of your own. Return one `Restriction` per cause; `isInForce` says whether
it closes the current request. All providers are asked, and one cause never lifts another. Without a `resolveUrl` the
member gets a form that writes to the people who decided, and reads their answers in the same place.

`RestrictionManagerInterface` names who decides about your restriction. They see its reason, the conversation with the
member and a lift button on the member page. Without a manager only the member can end it, through the `resolveUrl`.

`RestrictionScopeInterface` replaces what the restrict button on the member page does. The first scope that covers the
member acts; without one the whole account is restricted, which only an administrator may do.

### Who sees an event's details

`EventDetailVisibilityFilterInterface` decides per event and viewer whether the description, the venue, the online
link, the attached items, who said yes and the comments are shown. The viewer is `null` for a guest. Any
implementation answering `false` hides them; the title, date, teaser, preview image and hosts stay. Every page, feed
and API payload that shows an event detail asks the chain, and an administrator always sees everything.

```php
public function isDetailVisible(Event $event, ?User $viewer): bool
{
    return !$this->isMembersOnly($event) || ($viewer !== null && $this->isMember($viewer, $event));
}
```

---

## Follower Event Notification Filter

Implement `FollowerEventNotificationFilterInterface` to drop follower-RSVP email recipients per
`(recipient, attendee, event)` triple. Returning `false` silently drops that recipient/attendee pair from the aggregated
email and the in-app notification - no email is sent and no fallback runs. The chain is AND-combined: any filter
returning `false` vetoes.

```php
namespace Plugin\YourPlugin\Filter;

use App\Entity\Event;
use App\Entity\User;
use App\Filter\Event\FollowerEventNotificationFilterInterface;

readonly class MyFollowerFilter implements FollowerEventNotificationFilterInterface
{
    public function isFollowerAllowed(User $recipient, User $attendee, Event $event): bool
    {
        // Return true to allow, false to drop the pair.
        return true;
    }
}
```

Other plugins may register implementations too; a filter you add layers on top of them via AND-intersection.

---

## Background work

A periodic task (`Module\Task\Contract\TaskInterface`), an admin-started maintenance action
(`Module\Task\Contract\ActionInterface`) and work a request hands off to a message worker are described in
[Required Hooks](required-hooks.md#periodic-and-background-work).

---

## Cities

The geo module keeps a local copy of the GeoNames gazetteer once an admin has imported it. Read it through
`Module\Geo\Contract\DirectoryInterface`, never its entities; `modules/geo/README.md` describes the whole module.

- **Store a plain integer city id** on your own rows, without a foreign key. The import never deletes a city, so the
  id stays valid. Resolve a page of ids with one `findCities($ids, $locale)` call; names arrive in the requested
  language, falling back to English.
- **Check `hasCities()` first.** Until an admin imports cities, leave your city field and any feature built on it
  out, so an installation without the directory loses nothing.
- **Use the shared field.** `App\Form\CityType` is a country select with an autocomplete and a hidden id, validated
  against the directory. With `'overlay' => true` the form shows one line naming the city and the lists open in a modal.
- **Print a city id by its name.** The Twig filter `{{ location.cityId|city_name }}` gives the name in the page's language,
  or an empty string without a city. In PHP, `App\Item\Location\AddressFormatter` does the same and builds address lines.
- **Export the GeoNames id** (`CityView::$geonameId`), not the local id, which differs between installations.
- **Show the attribution** - `{% include '@Geo/attribution.html.twig' %}` - on every public page that renders
  names or positions from the directory. GeoNames data is CC BY 4.0.

### Item\Location\CityDefaultProviderInterface

**Purpose:** Suggest the city a new location starts with in the admin location form.

**Chain:** first non-null wins. Return `null` when you have no opinion; with no answer anywhere the field starts
empty. The field itself only exists while the directory holds cities.

```php
use App\Item\Location\CityDefaultProviderInterface;

final readonly class HomeCityDefault implements CityDefaultProviderInterface
{
    public function __construct(
        private YourSettings $settings,
    ) {}

    public function getDefaultCityId(): ?int
    {
        return $this->settings->homeCityId();
    }
}
```

### Item\Location\ValueKeeperInterface

**Purpose:** Hold a location's values somewhere other than in its row, for example because they come from an external
register or belong to somebody else.

**Chain:** the first keeper with a non-null `getNotice()` takes the location; with no answer the row is edited as
usual. For a kept location the admin form shows the notice and hands the edited values to `save()`, members cannot
correct it, and an export uses `getOriginal()`. The caller never writes the row, so your keeper does when it wants the
change to show.

### Item\Location\PickerInterface

**Purpose:** Let an organizer choose an existing place instead of typing a new location, on the add-location page and in
the event form's quick-create dialog.

**Chain:** first non-null markup wins; with no answer the form stands alone. The markup reports a choice with the
bubbling browser event `location:picked`, whose `detail` holds the `id` and `name` of a location that exists by then.

---

## Data Hotfix

Implement `DataHotfixInterface` to ship a one-off data repair that runs once per database lifetime. A migration
does not run it: the administrator starts it from Admin, System, Hotfixes, which lists every registered hotfix as done
or pending. A successful run writes the hotfix's per-identifier AppState lock. Throwing leaves the lock unwritten, so
the hotfix stays pending. Throw `App\DataHotfix\DeferredException` when the data the hotfix needs is not there yet:
it is reported as deferred, not as a failure. Keep a hotfix to a few seconds - it runs inside the admin's request.

A new database never runs a hotfix: `app:bootstrap` ends with `app:data-hotfix:baseline`, which records every hotfix
as done without executing it. A hotfix therefore must not be the only code that creates something a new install
needs - seed that in your plugin's own setup or fixtures, and let the hotfix bring older databases up to the same
state.

```php
namespace Plugin\YourPlugin\DataHotfix;

use App\DataHotfix\DataHotfixInterface;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;

readonly class FixOrphanedThings implements DataHotfixInterface
{
    public function __construct(
        private UserRepository $userRepository,
        private EntityManagerInterface $em,
    ) {}

    public function getIdentifier(): string
    {
        // Date-prefixed snake_case. Plugin authors should namespace with the plugin slug
        // when there is any risk of collision with core or other plugins.
        return 'yourplugin_2026_05_15_fix_orphaned_things';
    }

    public function execute(): void
    {
        $i = 0;
        foreach ($this->userRepository->iterateAll() as $user) {
            // ... mutate via entity API ...
            if (++$i % 200 === 0) {
                $this->em->flush();
                $this->em->clear();
            }
        }
        $this->em->flush();
    }
}
```

Identifiers must be stable - they are AppState row keys. Once a hotfix has shipped, never rename its identifier; treat
it like a Doctrine migration version. To force a rerun on a single environment, delete the `app_state` row with key
`data_hotfix.{identifier}` and run it again from the Hotfixes tab.

---

## Security event detection

Implement `SecurityProviderInterface` to participate in the security pipeline that runs on every kernel-level 404,
access-denied, and rate-limit event. The core dispatches events to every registered provider in priority order; each
provider returns a `ProviderReport` with a threat level (0 - 100) and a recommendation.

### When to implement

- You want to detect a pattern across multiple events from the same session or IP and recommend a temporary block.
- You want to feed a separate counter or signal into the existing live-detection pipeline.

The simplest path is to extend `AbstractSecurityProvider`, which handles Redis-backed state load/save, the read-only
short-circuit path, and the report-building plumbing.

```php
final class MyPluginProvider extends AbstractSecurityProvider
{
    public function getKey(): string
    {
        return 'my_plugin';
    }

    public function getPriority(): int
    {
        return 0;
    }

    protected function handlesType(SecurityEventType $type): bool
    {
        return $type === SecurityEventType::AccessDenied;
    }

    protected function processEvent(
        SecurityEventType $type,
        Request $request,
        array $context,
        string $ip,
        array $state,
    ): array {
        $hits = (int) ($state['hits'] ?? 0) + 1;
        $threatLevel = min(100, $hits * 10);

        return [
            'state' => ['hits' => $hits],
            'threatLevel' => $threatLevel,
            'summary' => sprintf('%d events observed', $hits),
            'details' => ['hits' => $hits],
        ];
    }

    protected function scanLogs(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        return ['threatLevel' => 0, 'summary' => '', 'details' => []];
    }
}
```

A `threatLevel` of 100 is interpreted as "block this session" and the core writes an `Incident` row plus blocks the
session and IP in Redis with a 4h TTL. Lower threat levels are recorded but not acted on.

---

## Plugin settings page

Offer a configuration UI to operators without shipping your own admin chrome. Core gives every plugin its own settings
page at `/admin/plugin/{pluginKey}/settings`, renders each of that plugin's descriptors as a framed fieldset on it, and
links to it from the cog action in the plugin's row on `/admin/plugin`.

You define your settings surface **once** as a descriptor. Core renders and persists it at the global scope for free.
The same descriptor can also be rendered per override scope when a host plugin supplies one (see "Dual-scope settings"
below), with no extra work on your side.

### When to implement

- Your plugin needs operator-managed settings (API keys, defaults, integration toggles) and you do not want to maintain
  your own admin controller, sidebar entry, and template.

### What you implement

A **data object** implementing `Data`, a Symfony **FormType** for it, and a **descriptor**:

```php
final class MyPluginSettingsDescriptor implements DescriptorInterface
{
    public function getKey(): string { return 'my_plugin'; }
    public function getPluginKey(): string { return 'my_plugin'; }
    public function isScopable(): bool { return true; }
    public function getTitleKey(): string { return 'my_plugin_settings.page_title'; }
    public function getIntroKey(): ?string { return 'my_plugin_settings.intro'; }
    public function getFormType(): string { return MyPluginSettingsType::class; }
    public function getFormOptions(object $data, ?string $scopeId): array { return []; }
    public function createDefault(): object { return new MyPluginSettings(); }
    public function applyForm(object $data, FormInterface $form): void { /* map unmapped fields */ }
    public function getPriority(): int { return 0; }
}
```

`getKey()` must be unique across plugins; it routes the form submit and selects the store.

`getPluginKey()` names the plugin that owns the section. One plugin may publish more than one section - if yours does,
give each a distinct `getKey()` and have them all return the same
`getPluginKey()`.

`isScopable()` says whether the section may be overridden per scope (see **Dual-scope settings**
below). Return `false` when the record has nowhere per-scope to live - an encrypted API key kept in your own entity, for
instance - and a host plugin will pin the section to the global scope instead of offering it per scope.

`createDefault()` returns a fresh data object carrying your **neutral defaults** - the shape a plugin has before any
operator touches the page.

`getFormOptions()` derives extra `createForm()` options from the bound data (e.g.
`'api_key_set' => $data->getEncryptedKey() !== null`) and from the scope the form renders for: `$scopeId` is null on
the global page and the scope's id on a per-scope page, so a form can, for instance, offer a scope nothing above what
the global record allows.

`applyForm()` maps non-mapped form fields onto the data object before persistence (a common pattern when a password
field never round-trips the stored value into the form). The descriptor never touches the database - persistence is the
store's job.

`getPriority()` controls display order on the page (higher first).

`getIntroKey()` names a translation rendered as an info column beside the form, on the global page and on a host
plugin's per-scope page alike. Use it for what the operator must know before saving - what leaves the installation,
what cannot be changed later - and return null for none. The translation may hold simple HTML (`<p>`, `<b>`); it is
written by you, never by a user.

A descriptor that also implements `TopActionsInterface` adds buttons to the topbar of the global settings page, ahead
of Back - an action that is not a field, such as one that undoes what the plugin sent elsewhere before it is switched
off. Return `AdminTopActionForm` instances for anything that changes state, so the action is a POST with a CSRF token,
and keep the descriptor's own dependencies light: descriptors are built while settings resolve.

A descriptor that also implements `FormAsideInterface` renders a template of its own in the info column, below the
intro, on the global page and on a host plugin's per-scope page. The template receives the form view as `form` and the
form element's id as `formId`; a button it renders with `form="{{ formId }}"` submits the whole form, so a decision
that deserves its own spot - with a warning beside it - still saves through the page's normal path and its access
checks. Add the buttons as `SubmitType` fields, mark them rendered in the template, and read `isClicked()` in
`applyForm()`.

The descriptor does not persist anything itself: `GenericStore` saves your data object to a shared JSON table
automatically. Provide your own `StoreInterface`
only when the record needs a shape the JSON table cannot give it - own columns, a foreign key, or an encrypted secret.
See
`plugins/films/src/Publisher/PluginSettings/SettingsDescriptor.php` (descriptor) and
`SettingsStore.php` (custom store keeping an entity + encrypted key) for a working reference.

A custom store also implements `storedScopeIds($key)`: the scopes it holds a record for under that key, `null` for
the global record (`[null]` for a global-only store that has one). Without it, nothing outside a request can find
your records.

### Keeping secrets in settings

Store an API key or token as `SecretBox` ciphertext inside your data object, and name the `toArray()` keys that hold
it by implementing `SecretKeysInterface` on the data object. Those fields are left out of every export, and
`app:secretbox:rotate` re-encrypts them under a new `APP_SECRET_BOX_KEY` on every store and scope, so your plugin
needs no rotation code. To list the secret on `/admin/system/secretbox`, add a `SecretBoxConsumerInterface` whose
`count()` returns `Secrets::count('my_plugin')` and whose `reencrypt()` returns zero counts; see
`plugins/boardgames/src/Security/TokenConsumer.php`. A secret kept outside your settings - in your own table - is
re-encrypted by that consumer's `reencrypt()` instead: a value `SecretBox::reencrypt()` returns null for is already
current, and with `$write` false nothing is stored. See `plugins/association/src/Security/FinanceConsumer.php`.

A key a developer keeps in the gitignored `.env.local` makes a good runtime fallback: the films and board games plugins
read `TMDB_API_KEY`, `OMDB_API_KEY` and `BGG_API_TOKEN` whenever their settings store no key, so a local key survives
every database reset. A key or lookup source saved on the settings page always wins. See
`plugins/films/src/Service/FilmLookupResolver.php`.

### Reading the effective value

Inject `Resolver` and call `resolve('my_plugin')` to get the effective data object for the current request. Memoise it
in a thin service if you read it often (see
`plugins/glossary/src/Service/ConfigService.php`).

### Dual-scope settings

The global scope is all a standalone plugin needs. A **host plugin** can layer an override scope on top: it implements
`ScopeProviderInterface` to name the active scope for a request (an opaque id), and a
`StoreInterface` that persists one record per scope. When such a host is present, `resolve()` returns the override
record if the active scope has one, else the global record, else your neutral default - all transparent to your plugin,
because it reads the same resolver either way. The override-scope machinery lives entirely in the host plugin; core
registers no scope provider, so an install without such a host always resolves to the global record.

Work that runs outside a request - a scheduled task, a queued message - has no active scope. When it must act on
behalf of a known scope id, wrap it in `Resolver::runInScope($scopeId, $work)`: every scope provider's `runIn()` sets
its own context for the duration, so the resolver, the active plugin list and anything else that reads the request's
scope see that scope. A provider that does not know the id runs the work unchanged; compare
`Resolver::resolveScopeId()` inside the callback with the id you passed when you need to know the scope still exists.

### Data kept under a scope

A plugin can key its own rows by the opaque scope id instead of settings alone: read
`Resolver::resolveScopeId()` when a row is created, store it on one root row, and hang every other table off that
row. On a standalone install the id is always null, so the plugin holds exactly one set of data.

A host plugin that serves several communities from one install supplies a scope per community, and it can end one -
when a community closes, everything kept under its scope must go. Implement
`App\Publisher\PluginSettings\ScopedDataInterface` and delete your rows in `purgeScope(string $scopeId)`. The host
runs every implementation through `ScopePurge`, which sees switched-off plugins too, so rows a community left behind
after switching your plugin off are deleted as well. Make the purge idempotent, and delete children before a parent
whose foreign keys refuse a cascade. See `plugins/association/src/Service/ScopePurger.php`.

## Item tags

If your plugin owns an item type (a dish, a book, a film, a glossary term), you can let stewards tag each item from a
controlled vocabulary - useful for classifying and filtering a growing collection. Tags nest, so a vocabulary can carry
headings that are themselves selectable and filterable; a real example is the dishes plugin classifying dishes by
cuisine and by dietary flags like "vegan" or "quick".

### When to implement

Implement `App\Item\Tag\TaggableTypeProviderInterface` when your item type should carry tags. This is orthogonal to
the other item seams - `TypeProviderInterface` (whether the type attaches to events),
`App\Item\ListCellProviderInterface` (whether the type renders a cell in the shared item list) and
`App\Item\ListProviderInterface` (whether core can render the type's whole list) - and a type implements any combination
of them. A glossary-style type that is browsed and classified but never attached to an event implements the list,
list-cell and taggable seams and skips the event one.

A type that attaches to events names its own wording through `getEventHeadingKey()` (the event box heading, a
count-neutral collective noun such as "Reading"), `getAttachHeadingKey()` (the heading of the attach control) and
`getAttachHelpKey()` (the info bubble beside it). An event box that holds more than one type falls back to the core
heading.

### What you implement

1. **Register the provider.** Implement `TaggableTypeProviderInterface`: `getPluginKey()`, `getTypeKey()` (your
   item-type string) and `getLabelKey()` (a translation key for the type's name). There is nothing to configure and
   nothing to store - the tags themselves are rows core owns, and a type with no rows simply shows no tag UI.
   Stewards create and nest them on `/item/{itemType}/tags`, reachable from the pencil in the list's filter box;
   members can propose changes there, which arrive in the review hub.
2. **Edit the assignment.** In your item's steward edit form, call
   `AssignmentFormHelper::addAssignmentFields($builder, $typeKey, $itemId)`; on save, pass
   `extractAssignment($form)` to `TagService::setTags()`. Dispatch `ItemAction::Deleted` on item deletion so
   assignments are cleaned up. Tagging with a sub-tag stores every tag above it too, so filtering by a parent finds
   the whole branch.
3. **Hand core your list.** Implement `App\Item\ListProviderInterface` (usually on the class that already implements the
   other item seams) and move your list markup into a `plugins/<name>/templates/item/list_body.html.twig` partial that
   `renderList()` renders:

   ```php
   public function getItemIds(): array      { /* ids in display order, after your filter chain */ }
   public function renderList(): string     { /* your templates/item/list_body.html.twig */ }
   public function getListRoute(): string   { /* route name of your clean list page */ }
   public function getDetailRoute(): ?string { /* route name of your detail page, or null */ }
   public function getLastmodByItemId(array $itemIds): array { /* id => DateTimeInterface */ }
   ```

   Do **not** memoise `getItemIds()` per request - core evaluates it a second time with the facets suppressed to work
   out the unfiltered total and the per-option counts.

   Core generates the URLs from the two route names, so it can build absolute per-locale links your plugin never sees.
   Returning a detail route also enrolls the type in the core item sitemap publisher: every id `getItemIds()` yields
   gets a `<url>` entry per enabled locale, stamped with whatever `getLastmodByItemId()` reports. Return `null` from
   `getDetailRoute()` for a type whose items have no indexable page of their own.

4. **Display and filter.** Include `_components/item/list_layout.html.twig` from your list page and name your item type.
   It gives you the two-column page layout, a core-owned sidebar (filter box, view switcher, "about this list"
   box) and, above the list, a result header stating `Showing X of Y` with the active facets as removable chips - so you
   never place the filter, the count or the reload yourself:

   ```twig
   {% include '_components/item/list_layout.html.twig' with {
       'itemType': 'dish',
       'infoKey': 'dishes_dish.sidebar_info'
   } only %}
   ```

   | Parameter  | Meaning                                                                         |
   |------------|---------------------------------------------------------------------------------|
   | `itemType` | your item-type key (required)                                                   |
   | `modes`    | view-mode values your content suits; default all four (list/tiles/grid/gallery) |
   | `infoKey`  | translation key of your one-paragraph blurb; defaults to a neutral core string  |

   Your `list_body.html.twig` normally includes the shared `_components/item/list.html.twig` (pass `itemIds` and
   implement `ListCellProviderInterface` so it can ask you for each cell), or renders your own per-mode templates.
   `{% block item_sidebar_extra %}` adds one more box below the core sidebar boxes, and `{% block item_list_main %}`
   wraps the list region when you need markup around it - call `{{ item_list_body('dish') }}` inside that block and put
   your extra markup outside it, since only what the function emits is re-rendered on a facet click. Include
   `_components/item/tag_badges.html.twig` on cells and detail pages. If your list service funnels through
   `FilterService`, tag narrowing is automatic.

   A facet click reloads only the list region through the core fragment route; every chip is still a real link, so the
   page works unchanged with JavaScript disabled. If you enhance the rendered list from your own JS (a table plugin, a
   lightbox), bind through a `MutationObserver` on `[data-item-list-body]` - injected markup never runs inline scripts.

### Tags your plugin maintains itself

Sometimes a tag is not a classification a steward picks but a fact your plugin already knows - the photos plugin tags
every picture with the date of the event it belongs to, so its list can narrow to one event through the facet machinery
that is already there. Such a row is **managed**, and `App\Item\Tag\ManagedWriter` is how you write one:

- `resolve($itemType, $labels, $parent)` returns the row and creates it on first use; pass `null` as the parent for a
  root of your own.
- `assign($tag, $itemId)` and `unassign($tag, $itemId)` write and withdraw the assignment, materialising and unwinding
  the ancestor closure for you.
- A managed row facets, badges and filters exactly like any other, but it never appears as a checkbox
  (`getAssignableChoices()` leaves it out) and never in the steward's vocabulary editor, so nobody can rename,
  re-parent or delete it.
- `TagService::setTags()` protects it from both sides: saving an item's own tags neither drops a managed assignment nor
  accepts one that was submitted by hand.

You own the whole lifecycle in return. Whatever creates the assignment must withdraw it when the fact stops holding, and
remove the row once nothing carries it any more.

Reference implementation: the dishes plugin (`Plugin\Dishes\Item\DishTaggableTypeProvider`,
`Plugin\Dishes\Item\DishTypeProvider`, `Plugin\Dishes\Controller\DishController::edit`).

## Item reports

If your item type carries content its uploader may not own - song lyrics, recipes copied from a book, photos -
opt it into the report form any visitor can reach, guests included. A report records the reason, an explanation,
the notifier's name and email and a good-faith statement; the notifier gets a receipt and later the decision by
email, and the people who may manage the item see it on the review page.

Implement `App\Item\Report\ReportableTypeProviderInterface`:

- `getPluginKey()` and `getTypeKey()` - the same keys your tag or list provider uses.
- `getItemLabel(int $itemId)` - the item's display name, or `null` when it does not exist.
- `getItemPath(int $itemId)` - the path of the item's public page.
- `getItemAuthorId(int $itemId)` - the id of the member who added the item, or `null` when you do not track it.

Then show the link on the item page:

```twig
{% include '_components/item/report_link.html.twig' with {'itemType': 'song', 'itemId': song.id} only %}
```

Core checks visibility through the item filter chain before the form opens, so a visitor can only report what they
can see. Removing a reported item is your plugin's ordinary delete: as long as it dispatches `ItemAction::Deleted`,
every open report on the item is resolved, each notifier is told, and the member who added it gets the reasons. See `plugins/karaoke/src/Item/SongReportableTypeProvider.php`.

## Export and import

An export archive carries the core data - members, venues, events, RSVPs, pages, comments, tags - and any plugin data
whose plugin opts in. Without opting in, a community that moves to another instance loses its dishes, books, films or
glossary entries entirely, along with the tags assigned to them. The same archives build every development instance
(see [Demo Data](../core-development/demo-data.md)), so a plugin that opts in also gets its demo data carried for free.

### When to implement

Implement `App\Portability\Item\ContributorInterface` when your plugin owns an item type whose content is worth carrying
between instances. It is independent of the other item seams:
a type can be portable without being event-attachable, taggable, or list-cell renderable.

### What you implement

One class with both directions on it, because export and import must agree on the row shape:

```php
public function allItemIds(): array;
public function exportItems(array $itemIds, ImageWriterInterface $images): array;
public function importItems(array $rows, ImportContext $context): ImportResult;
```

1. **Export.** You are handed the ids to serialize - never ask who owns them; that is the caller's job and is what keeps
   your plugin usable in any deployment. Emit one row per item, each carrying
   `'ref' => $item->getId()`. The rest of the row is yours; nothing outside your plugin reads it. Write every image
   through `$images->addImage($image)` and store the returned archive path (or `null` when the file is gone). Core
   stores each image once, named by its image's file name, together with its attribution. `allItemIds()` returns the id of
   every item of your type; the whole-instance export (`app:export`) hands those back to `exportItems()`.
2. **Import.** Rebuild your entities from the rows, using
   `$context->importImage($row['preview_image'], ImageType::PluginDishesPreview)` for images and
   `$context->getSystemUser()` as the creator. Persist and **flush before returning** - the ids in your result map must
   be real. Then re-register each image with
   `ImageLocationService::addLocation()`, exactly as your normal create path does, or the imported images will not
   appear in the image-location admin surfaces.
3. **Deduplicate on your own key.** Core cannot know what makes two of your items the same. Pick the natural key - an
   ISBN, an external id, a phrase - and on a hit return the **existing** item's id for that `ref` and count it as
   `matched` instead of `created`. A type with no natural key (a dish)
   always creates, like events do. Where a unique column exists this is mandatory: without it a second import throws
   instead of merging. Import the item's image only on a miss: `importImage()` creates a new image on every call
   (one per archive path within an import), so calling it for a matched item leaves a stray copy.
4. **Do not dispatch `ItemAction`.** An import is not a user action, and the handlers behind those actions (activity
   log, notifications) must stay quiet.

Tag assignments are handled by core, keyed by the same `ref` you emitted - you write no tag code. Tag ids the target
instance does not offer are dropped and reported in the import summary.

Reference implementation: `Plugin\Dishes\Portability\DishContributor` (always creates, carries translations and a
gallery) and `Plugin\Books\Portability\BookContributor`
(mandatory ISBN dedup).

### Uploads members made

When your item type's rows are member uploads - photos, say - also implement `App\Portability\Item\UploadsInterface`
on the contributor:

```php
public function getUploaderIds(array $itemIds): array; // item id => uploader user id, or null
```

The exporter leaves out every row whose uploader did not agree to share their uploads, before any section reads the
scope, so no comment, tag or event link can point at a missing upload. Reference implementation:
`plugins/photos/src/Portability/PhotoContributor.php`.

### Member data your plugin keeps

Data a member keeps next to your items - a shelf, a wishlist, trainer progress - is not an item row. It travels as a
section of its own: implement `App\Portability\PluginSectionInterface`.

```php
public function getKey(): string;          // the archive block your rows live under
public function getOrder(): int;           // imports run in ascending order
public function getPluginKey(): string;
public function getKindLabels(): array;    // kind => translation key, for the import summary
public function export(Scope $scope, ImageWriterInterface $images): array;
public function import(array $rows, ImportContext $context): void;
```

1. **Export reads only what the scope names.** `$scope->itemIds` holds the ids per item type and `$scope->users` the
   members that travel. Before writing a row that belongs to a member, ask
   `$scope->grantsId($userId, DataCategory::Collections)` - or whichever of `Profile`, `Attendance`, `Interactions`,
   `Collections` and `Uploads` fits the row - and leave the row out when the answer is no. The whole-instance export
   grants every category.
2. **Name members by email and items by their `ref`.** Database ids do not survive the move.
3. **Import resolves and counts.** `$context->resolveRef(User::class, $email)` and
   `$context->resolveItem($itemType, $ref)` return what earlier sections mapped, so pick a `getOrder()` above the core
   sections you depend on (100 is safe for data hanging off members and items). Report every row with
   `$context->count($this->getKey(), Outcome::Created)` - or `Matched`, `Skipped`, `Dropped`. The importer flushes
   after each section.
4. **Your section runs only with your plugin.** It exports when the archive lists your plugin and imports while the
   plugin is active; otherwise its rows count as skipped, and `app:import --strict` fails.
5. **Files that are not images travel in the file slot.** `$images->addFile($name, $contents)` stores the bytes once
   under `files/` - the name is one plain segment, unique within the archive - and returns the path to keep in your
   row. On import, `$context->archivedFile($path, $maxBytes)` reads them back through the same path guard as images,
   or returns `null` for a missing or oversized file. The archive holds the bytes as given, so a file you keep
   encrypted is written decrypted and sealed again on import; skip storing it when `$context->isDryRun()`.

Reference implementations: `plugins/wishlist/src/Portability/EntriesSection.php` (entries keyed by member and item)
and `plugins/boardgames/src/Portability/ShelfSection.php` (member shelves, pledges and bring requests).

## Member change proposals

If your plugin owns an entity that members should be able to *suggest* edits to - rather than edit directly - the core
change-proposal tool gives you the whole review workflow: a member's edit is stored as a pending proposal with a
before/after diff, a reviewer applies or denies it per field on a core review page (or wholesale from
`/profile/review`), and an approved value is written back through your plugin. A real example is the glossary: members
propose corrections to a phrase or its explanation, and an organizer reviews them.

### When to implement

Implement `Module\Proposal\Contract\Change\TargetProviderInterface` when your entity has a moderated edit flow - some users may change
it directly, others only propose. If everyone with edit access writes directly, you do not need this seam.

### What you implement

1. **Register the target type.** Implement the interface: `getTargetType()` is a stable string key (stored on every
   proposal row), `getTargetLabel()` / `getTargetUrl()` give the review UI a display name and context link (return null
   for a label when the entity is gone - the UI treats that as 404), `getFieldLabel()` / `formatValue()` turn your field
   keys and stored values into display strings (e.g. resolving a tag id to its label).
2. **Delegate permissions.** `canPropose()` / `canReview()` are called with a user id and a target on every mutation -
   gate them on your roles and your entity's visibility rules. `isVisible()` answers whether the current viewer may
   see the target at all; a ballot on one of its fields is hidden wherever it returns false.
3. **Validate and apply.** `validate()` is called before every apply, including again at apply time as a staleness guard
   (the proposal may be days old - a referenced id may no longer exist). Return a pre-translated error string, or null
   when the value can be applied. `apply()` writes one field value onto your entity. Values travel as `string|null` -
   string-encode anything structured.
4. **Create proposals from your edit flow.** In your controller's non-privileged branch, build one
   `Module\Proposal\Contract\Change\FieldChange` per form field (before + after) and call
   `ChangeInterface::propose($targetType, $targetId, $userId, $changes)`. Unchanged fields are filtered out
   automatically; an all-unchanged submit creates nothing.
5. **Clean up on delete.** Call `ChangeInterface::removeForTarget()` wherever your entity is deleted, so proposals
   never outlive their target.
6. **Badge your surfaces.** The Twig function `pending_change_proposals(targetType, targetId)`
   returns the pending count; link reviewers to
   `path('app_review_proposals', {targetType: ..., targetId: ...})` for the per-field diff page.

Two optional interfaces change how a proposal is decided: `SoleReviewerTargetInterface` keeps it between the proposer
and the reviewer, without a ballot, and `JointTargetInterface` receives all fields of an approved proposal in one call.

Reference implementation: `Plugin\Glossary\Review\GlossaryChangeTarget` with the propose side in
`Plugin\Glossary\Contribution\GlossarySection::changesFrom()`. The module's own documentation is
`modules/proposal/change.md`.
