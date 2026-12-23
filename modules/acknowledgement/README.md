# Acknowledgement

> Versions of a watched page, and who has read them. An admin watches a page, approves its live content as a version
> and is warned when the two drift apart; a version with consent implications is put to the members it concerns.
> Inert until a page is watched. Built and guarded as described in [modules/README.md](../README.md).

## The admin approves, the members answer

```mermaid
flowchart TB
    subgraph admin ["Admin - approves only the text that was reviewed"]
        W[Watch a page] --> D{Live checksum equals<br/>the newest version?}
        D -->|yes| OK[Nothing to do]
        D -->|no| B[Warn in the bell and the summary mail]
        B --> R[Review the diff] --> A[Approve: copy the live page as a version]
    end
    subgraph member ["Member - derived on every read, nothing is written ahead"]
        Q{Newest consent version<br/>concerns this member?} -->|yes| H[Review hub leads to the version's page]
        H --> P[Record: acknowledged or declined]
        P -->|declined a mandatory text| X[Member restricted] -->|accepts after all| P
    end
    A -.->|with consent implications| Q
```

## A version is a copy, not a pointer

A version stores the title and every block of every locale: type, position, payload and plain text. What a member
agreed to stays readable after the page moved on or was deleted. The payload renders the page again; the plain text is
what a diff compares.

Checksums nest: block, locale, page. A payload is key-sorted before it is hashed, so the order in which an editor
writes its keys is not a change, while the order of a list is. An empty field counts as a missing one, so saving an
older block untouched, which adds the fields it never stored, is not a change either.

The approval form carries the checksum of the content the admin was looking at. When the page changed in between, the
approval is refused rather than applied to a text nobody reviewed.

## Who is asked is a rule, not a list

Approving writes no row per member. A version waits for a member when all of this holds:

- it is the page's newest version with consent implications, and the page is published;
- the member is active, registered before the approval, and passes the audience filters, which leave out whoever the
  page came to concern only later;
- the text of the locale the member reads was introduced by a version with consent implications, this one or an
  earlier one;
- nothing they answered settles that text.

A member reads the version in their own locale, else English, else the first one stored. An edit to one translation
therefore asks only the members who read it.

## The text decides, not the version number

`TextHistory` groups neighbouring versions that say the same in a locale, and weighs a member's answers to that text or
that version. Asking, restricting and answering all read its one verdict:

| Text      | Acknowledged | Declined while it was optional | Declined while it was mandatory | No answer |
|-----------|--------------|--------------------------------|---------------------------------|-----------|
| optional  | settled      | settled                        | cannot occur                    | open      |
| mandatory | settled      | open, asked again              | refused, member restricted      | open      |

A text is mandatory as soon as one version that carries it is. So an approval that only touches another translation
neither lifts a restriction nor starts one, and a new mandatory text is asked before it can restrict anybody.

## Declining a mandatory text restricts the member

`Refusal` derives the state on every request and hands it to the application as one more cause of being restricted
(`App\Service\Member\RestrictionProviderInterface`); the application decides what a restricted member can still do.
Not answering restricts nobody. Admins never are, so a wrong text can always be corrected. Only a page that concerns
everyone can be mandatory, because the restriction covers the whole account.

Accepting afterwards revises the member's record and lifts it. The version's own page offers that button for as long as
the refusal stands.

## The full text comes first, the diff is a second view

A member always lands on the full text. When the approval offers the changes, a button switches to a diff against the
version the *member* answered last, so skipped versions are included; a member who never answered compares with the
newest earlier version. Versions whose text is the same in the member's locale are passed over, and without one that
differs there is no button.

Blocks are paired by their content rather than their position, so a block inserted on top is one added block, not a
change to every block below it.

## History outlives the question

A page is unwatched, and its versions deleted, only while no version ever had consent implications. A page that was
deleted keeps its versions and answers and stops asking; `forget()` removes them for content that must not outlive its
owner. Erasing a member deletes that member's records.

## The live page names the date of its text

Below its body, a page whose live content equals the newest version shows a date: that of the version that introduced
the text in the reader's locale, so an edit to another translation does not make this one look new. A page that drifted
shows nothing, in any locale. The line carries no version number, because a legal text may name a version of its own, and
no checksum, because a visitor cannot reproduce it. It comes through `App\Publisher\CmsPage\NoteProviderInterface` and
stays outside the cached body, so an approval clears no cache.

## The seams

| Chain shape      | Seam                      | Answers                                | With nothing registered |
|------------------|---------------------------|----------------------------------------|-------------------------|
| one, required    | `PageSourceInterface`     | which pages exist, their content, HTML | the module cannot run   |
| one, required    | `MemberSourceInterface`   | who is an active member since when     | the module cannot run   |
| AND intersection | `AudienceFilterInterface` | which members a page concerns          | every active member     |

The application implements the first two: `App\Service\Cms\PageSource` and `App\Service\Member\Roster`.

## Traps

- **A picture replaced behind the same id is not a change.** The payload stores the id, and the checksum cannot see
  the file.
- **A stored version renders through today's block classes.** A renamed block type or a changed payload field has to
  keep reading what older versions stored.
- **A version without consent implications closes no question.** The newest consent version stays open for whoever has
  not answered it.

## Becoming a consumer

Inject `Module\Acknowledgement\Contract\AcknowledgementsInterface`. `waitingFor()` lists what a member has yet to
answer, `latestAnswer()` gives their last answer for a page, `watchedId()` leads to a page's versions in the admin
area. These are read-only: answers are given on the module's own pages.

## Related

- [modules/README.md](../README.md) - how a module is built, wired and guarded
