# Email

> The engine every outgoing mail runs through: the guard chain, the queue, templates, the layout, the blocklist, the
> send log, scheduled sweeps, dispatch and delivery status. It knows no email type: the application's types - and any
> a plugin adds - describe a message; the module decides whether it goes out, freezes how it looks, and sends it.
> Built and guarded as described in [modules/README.md](../README.md).

## One pipeline, whatever triggered the mail

A type only **composes**. Calling `send()` on it hands the type to `MailerInterface::send()`, and the scheduled sweep
calls the same method once per recipient, so a triggered mail and a scheduled mail take the same path and meet the
same checks.

```mermaid
flowchart TD
    subgraph req["Request or sweep - the caller is waiting; a rule Error is the caller's bug"]
        S["EmailAbstract::send(context)"] --> M["MailerInterface::send(type, context)"]
        Sch["scheduled sweep<br/>per due context, per recipient"] --> M
        M --> G{"guard chain<br/>type rules + provider rules"}
        G -->|Error| X["send() throws /<br/>the sweep logs it once"]
        G -->|Skip| N["nothing queued"]
        G -->|Pass| Co["type.compose(context)<br/>list of TemplatedEmail"]
        Co --> B{"recipient on<br/>the blocklist?"}
        B -->|yes| N
        B -->|no| E["enqueue: identity, enrichers,<br/>render, freeze the row, push"]
    end
    subgraph wrk["Worker time - retryable, resolves nothing"]
        E -.->|"drain message after the flush"| D["dispatch: max_send_by, wrap, SMTP"]
        D -.-> P["delivery status sync"]
    end
```

The guard chain is the type's own `getGuardRules()` followed by every `GuardRuleProviderInterface`'s rules for that
identifier; the first result that is not a pass decides.

**The blocklist is checked on the composed recipient address**, so it covers every type, including ones whose
recipient is not a member, without a rule having to be declared. A row queued before an address was blocked is still
sent; dispatch does not re-check.

**The context array is opaque.** It carries whatever the type needs - entities included - from the caller back to the
same type's `compose()` and rules. The module passes it through and never reads it; the sweep only merges the
recipient in under the `user` key. The guard cannot see inside an array, so this rule is written here rather than
enforced.

## The module owns the engine, not the messages

What a message says and who may receive it is domain code, so it stays in the application: the email types and their
base `App\Emails\EmailAbstract`, the guard rules, the shipped template bodies, the fallback sending identity, and
`AudienceFilterService`, which narrows installation-wide recipient lists before a type is ever called.

## Enqueue decides everything, the send path resolves nothing

Enqueue resolves the sending identity, runs the context enrichers, renders subject and body, and freezes the result
onto the queue row: the rendered fragment, and the identity as a `_layout` snapshot. Dispatch, on a worker, reads
only the row, lookups keyed by stored values, the layout template and the translation catalogue - no request, no
membership query, no provider chain.

Two things stay unfrozen on purpose: the layout template and its footer strings are rendered at send time, so a
layout or wording change reaches mail already queued. A row that carries no `_layout` is sent as the bare body with a
logged warning rather than branded from live state.

`host`, `url` and `greeting` belong to enqueue: it takes them from the resolved identity and overwrites whatever a
type or an enricher set, so a mail's links land on the same place its logo and footer name.

### Who is sending

`EmailInterface::getOrigin()` names the entity a message is about. Each `SendingIdentityProviderInterface`, in
priority order, may turn it into a `SendingIdentity` - name, URL, logo URL, sign-off, footer links, optional
attribution, optional accent colour - and the first non-null answer wins. Without an accent the layout takes the
global theme colours. The application registers `SiteSendingIdentityProvider` at the
lowest priority, answering from the configured host; if every provider defers, enqueue throws. Every URL in an
identity comes from stored data, never from the request's `Host` header, because a mail link carries a token to
whoever controls that host. A provider that answers for types with no origin may use the request host to look up a
stored record, never as the URL itself, and never relies on anything only a worker lacks.

The logo is a remote image URL, never a MIME part. The URL is frozen; the bytes behind it are not, so a changed logo
reaches mail already sent. A `null` logo URL means no header image.

## Templates are keyed by the type's identifier

`getIdentifier()` is the primary key of the whole system: the queue row stores it, the stored template is looked up
by it, and the admin pages list by it. Default subjects, bodies and variables come from `TemplateProviderInterface`
implementations, merged in priority order, so a provider registered after the application's can replace a shipped
template by reusing its identifier.

Substitution escapes every value except the variables a `TemplateDefinition` lists in `htmlVariables`, and keeps the
line breaks of an escaped value as `<br>`. The list is per template: reusing a variable name in another template does
not make it raw there. Subjects are never escaped.

A stored row must exist before an identifier can be queued. The seed - the `email-template-seed` action on the
Maintenance page or `app:email-templates:seed` - creates the missing ones in every enabled language, and with its
overwrite flag resets every translation to the shipped default, discarding admin edits. The seed reads the providers
of switched-off plugins too, so a plugin switched on later finds its templates stored. Editing a default on disk does
not otherwise reach an existing install; `TemplatesInterface` holds the calls that carry a changed default or a newly
enabled language into stored templates.

## Scheduled mail is swept, not triggered

A `ScheduledEmailInterface` returns `DueContext`s, each with its potential recipients. The sweep (task
`scheduled-emails`) runs every recipient through the pipeline above and marks each context sent once, not once per
recipient. Its cadence keeps it to daytime hours, so types do not check the time.

`getMaxSendBy()` lets a type refuse to be sent late: a reminder or a cancellation notice is useless after the event
starts. It is frozen at enqueue, and a row past its cap is marked `Late` instead of sent. Token-carrying mail does not
set one - the token has its own expiry.

## A queued row wakes a worker; the queue drains on a time budget

The row is the record and the message is only a doorbell (see [modules/task/README.md](../task/README.md)). Enqueue
dispatches a `Drain` message right after its flush, and the sweep does the same after each of its flushes, so a
triggered mail leaves at once. The task `email-queue` runs the same drain as the backstop for a message
that never arrived, or for a row committed inside a caller's own transaction, which a drain can claim only after that
commit.

- **A drain runs on a time budget, not a count** (`EmailService::SEND_BUDGET_SECONDS`), so it fits any transport;
  one that ran out with work left dispatches another `Drain` and ends. Rows are claimed with a token in one UPDATE, so
  two drains never send the same mail and need no deduplication.
- **Account mails are claimed first.** A type implementing `UrgentEmailInterface` (password reset, verification) is
  claimed ahead of every other row, so a bulk run delays it by at most one chunk.
- **A crash loses at most the mail in flight.** Each outcome is flushed as soon as it is known; a dead process leaves
  one claimed mail that a later run sends again after `EmailService::CLAIM_LEASE_SECONDS`. The sweep always flushes
  before it marks a context sent.

## Push notifications ride the enqueue

Every `PushDispatcherInterface` is called for each queued message, after the row is persisted and before the flush.
A dispatcher must not throw and must not flush; one that throws anyway is logged and skipped. A type whose mail
follows a ping sent elsewhere returns `false` from `pushOnEnqueue()`, and the sender of that ping calls
`MailerInterface::dispatchPush()` directly. The preview sweep and the debugging page never push.

## Delivery status is the sending provider's answer

`DeliveryProviderInterface` is a provider chain: the first implementation whose `isAvailable()` is true answers. The
shipped providers - Mailpit for the dev stack, Sweego for a `sweego*` DSN - read the same `MAILER_DSN` that decides who
sends, so the sender and the reporter cannot disagree. With none available, the send log hides its sync button and
the task `email-delivery-sync` reports "provider unavailable" instead of failing.

**A sent mail waits for its status, and one list request answers for all that wait.** After a drain that sent something
the task asks at `StatusSyncService::PACE_MINUTES`, then daily. A mail waits while its status is missing or `queued`, and
is given up after `StatusSyncService::GIVE_UP_DAYS`. Every run also asks for mails that came back later, so a bounce
replaces an earlier `delivered`. An open is stored as `delivered`: the log never records who read a mail.

## The send log forgets a body first and the row later

The task `email-retention` clears the rendered body and the template context of a sent row after
`Retention::EMAIL_BODY_RETENTION_DAYS`, keeping its recipient, subject, template and status, and deletes sent, late
and failed rows after `Retention::EMAIL_ROW_RETENTION_DAYS`. It never touches a pending row. A late row keeps its body
until it is deleted, because "Clear cap & retry" sends the frozen body again. `SendlogInterface` and
`BlocklistInterface` also forget pending mail per address or host, and everything at once, for anonymizing a copied
instance.

## The contract

Everything outside the module talks to `Module\Email\Contract\`.

| Chain shape          | Seam                                        | Answers                                   |
|----------------------|---------------------------------------------|-------------------------------------------|
| tagged, one per type | `EmailInterface`, `ScheduledEmailInterface` | what a type composes, when it is due      |
| union                | `GuardRuleProviderInterface`                | extra rules for an identifier             |
| first non-null wins  | `SendingIdentityProviderInterface`          | who a message is sent as                  |
| all run, in order    | `ContextEnricherInterface`                  | extra template variables at enqueue       |
| all run              | `PushDispatcherInterface`                   | a push for each queued message            |
| merged by priority   | `TemplateProviderInterface`                 | default subject, body and variables       |
| first available wins | `DeliveryProviderInterface`                 | delivery status from the sending provider |

The facades are `MailerInterface`, `TemplatesInterface`, `BlocklistInterface`, `SendlogInterface` and
`PreviewSweepInterface` (one mock mail per type and language, for dev and test). `TemplatedEmail` crosses the
boundary as Symfony substrate: `compose()` returns a list of them.

## Surfaces

The admin area behind `ROLE_ADMIN` holds the templates (edit per language, preview with mock data in the layout, reset), the planned
scheduled mail with every rule's verdict, a debugging page that queues any type with mock context to a chosen address
through the normal queue and blocklist, the send log with the frozen layout and delivery sync, and the blocklist,
where re-adding an address keeps its first reason. The module also contributes a bell entry for mail pending too long,
the `email_queue` metrics gauge, and the tasks `email-queue`, `scheduled-emails`, `email-delivery-sync` and
`email-retention`.

## Becoming a consumer: writing a type

1. Extend `App\Emails\EmailAbstract` (or implement `EmailInterface` yourself) and pick an identifier.
2. `compose()` returns the messages - one, several, or none - with sender, recipient, locale and context, and
   optionally a reply address (the mail settings hold one, `ConfigService::getReplyAddress()`), which the queue row
   keeps for dispatch. A date goes into the context as a `DateValue`, or inside pre-built HTML as a `DateText`;
   enqueue formats it for the recipient and the identity's scope through `DateFormatterInterface`, which core
   implements.
3. `getGuardRules()` declares every condition under which the mail must not go out; rules run before `compose()`.
4. Override `getMaxSendBy()` if the mail is useless after a deadline, `getOrigin()` if it is about an entity that
   decides who sends it, `getAttachments()` for files read again at dispatch.
5. `getDisplayMockData()` feeds the admin preview, the debugging page and the preview sweep. Mirror what production
   produces, not what it should.
6. Ship a default template through a `TemplateProviderInterface` and run `app:email-templates:seed`.

The suggestion module's `Internal\Emails\` - two types and their template provider - is the smallest complete
example; `modules/email/tests/Stub/` holds a stand-in for every seam.
