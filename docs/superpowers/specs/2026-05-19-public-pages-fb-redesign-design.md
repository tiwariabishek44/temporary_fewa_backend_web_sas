# Public Detail Pages — Facebook-Style Redesign — Design

**Date:** 2026-05-19
**Scope:** Redesign the two public detail pages shipped on 2026-05-18 — business
detail (`/businesses/{slug}`) and member detail (`/members/{id}`) — into a
Facebook-profile-style layout, and fix the SEO, consistency, and UI gaps found
in the post-deploy browser review.

## Problem

The two new detail pages are functional and tested but visually bare and have
real defects, found by browser review on production:

- **UI/UX:** a single white card floating in grey whitespace; no hero/header
  band; dynamic image custom-fields render as raw, unsized `<img>` tags.
- **SEO:** `<title>` and canonical are correct, but the meta description and
  `og:title`/`og:description` fall back to the generic site default; no
  JSON-LD structured data.
- **Consistency:** no breadcrumb (other public pages have one); the page
  structure diverges from the site's public-page template.

## Goals

1. Give both pages a Facebook-profile-style layout: cover band, overlapping
   avatar, name/meta header, action buttons, content cards below.
2. Fix SEO: page-specific meta description + Open Graph tags + JSON-LD.
3. Restore consistency: breadcrumb, theme tokens, public-page conventions.
4. Render dynamic image fields properly (constrained, not raw).

## Non-Goals

- No embedded interactive map (the "Get Directions" button covers wayfinding;
  an embedded map would need a Maps API key).
- No change to the controllers' visibility/authorization logic, the
  `module:business_directory` gate, or the member `publiclyListed` scope.
- No change to the `/businesses` or `/members` index pages.
- The member page stays public-safe — no phone/email/address added.

## Architecture

Both pages keep their existing controller + Blade structure. Three kinds of
change:

1. **New shared component** `resources/views/components/public/profile-header.blade.php`
   — the Facebook-style header, used by both pages.
2. **View rewrites** — `public/businesses/show.blade.php` and
   `public/members/show.blade.php` consume the header component and stack
   content cards.
3. **Controller additions** — each controller passes page-specific SEO data
   (description, OG image) and a JSON-LD array to its view.

### Shared component: `<x-public.profile-header>`

Props:

- `cover` — cover image URL, or `null` → render a themed brand gradient.
- `avatar` — avatar image URL (always has a value; caller supplies a fallback).
- `avatarShape` — `'circle'` (member) or `'rounded'` (business Page style).
- `name` — the `h1` text.
- `subtitle` — slot or string: category badge / membership-type line.
- `meta` — slot: the inline meta row (location, code, status …).
- `actions` — slot: action buttons.
- `breadcrumbs` — array of `['label' => , 'url' => ]`; last item is the current
  page (no link).

Layout: breadcrumb row → cover band (`h-60`, `bg-cover bg-center`, gradient
fallback) → avatar overlapping the cover's bottom-left with a white ring →
name + subtitle + meta + actions. Theme tokens throughout (`text-text`,
`text-text-muted`, `border-border`, `bg-brand-primary`, `card`); sharp edges
consistent with the tenant design language.

### Business page

- **Cover:** the listing banner — `banner_path` if set, else the "Banner Image"
  dynamic custom-field value, else `null` (gradient fallback).
- **Avatar:** the "Profile Image" dynamic custom-field value, else the
  category icon, else a themed initial.
- **Header actions:**
  - **Call** — `tel:` link to `phone_primary` (always, when phone present).
  - **Get Directions** — Google Maps link, rendered only when `gps_lat` and
    `gps_lng` are both set.
- **Content cards:**
  - **About** — phone, full location (province / district / local level),
    category.
  - **Details** — the dynamic custom fields. Non-image fields render as
    label/value pairs. Image fields render in a constrained thumbnail grid
    (`aspect-video`/`aspect-square`, `object-cover`, capped width) — never raw
    `<img>`. Only definitions flagged `is_public` are shown (unchanged from
    current behaviour).
- **Breadcrumb:** Home › Business Directory › `{business_name}`.

### Member page

- **Cover:** themed brand gradient (members have no cover image).
- **Avatar:** `profilePhotoUrl()` (always returns a value), circular.
- **Header actions:** **View Business** — links to
  `public.business-directory.show` when the member has an active business
  listing (via `user->businessListing`, status `active`, guarded by
  `Route::has`). No button otherwise.
- **Content card:** **Membership** — member code, status, member since (year),
  membership type. Public-safe only — no phone, email, or address.
- **Breadcrumb:** Home › Members › `{name}`.

### SEO (both pages)

Each controller computes and passes:

- `description` — page-specific. Business: `"{name} — {category} in
  {district}, {province}. Contact {phone}."` (omit missing parts). Member:
  `"{name}, {membershipType} member of {org name}."`
- `ogImage` — business: banner or profile image; member: profile photo;
  fallback to the site default the component already uses.

The views pass `:title`, `:description`, `:image` to the existing
`<x-seo.meta>` component (it already supports these override props). The
implementation plan must first determine how `layouts/public` currently
renders `<x-seo.meta>` and wire the per-page override accordingly (a `@section`
or a `@push`/stack).

**JSON-LD** — each view emits one `<script type="application/ld+json">`:

- Business → `LocalBusiness`: `name`, `telephone`, `address`
  (`PostalAddress` with `addressLocality` = local level, `addressRegion` =
  province, `addressCountry` = `NP`), and `geo` (`GeoCoordinates`) when GPS is
  present.
- Member → `Person`: `name`, `jobTitle`/`memberOf` = the organization name,
  `image` = profile photo.

All emitted JSON must be encoded safely (`json_encode` with
`JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE`, output unescaped inside the
script tag).

## Testing

The five existing test files must keep passing unchanged — in particular
`PublicMemberShowTest::test_member_page_hides_pii` (the redesign must not
introduce phone/email/address into the member view).

New assertions to add (extending the existing test files):

- **Business** (`PublicBusinessShowTest`): the response contains a breadcrumb
  (`Business Directory` link); the meta description contains the business name
  (i.e. is not the generic default); the page contains a
  `application/ld+json` script with `"@type":"LocalBusiness"`.
- **Member** (`PublicMemberShowTest`): the response contains a breadcrumb; the
  meta description contains the member name; the page contains a
  `application/ld+json` script with `"@type":"Person"`; PII-absence assertion
  still holds.

## Delivery

One branch, `feature/public-pages-fb-redesign`, off `main`, in an isolated
worktree. TDD per the implementation plan. Then: merge to `main` → fast-forward
`production` → CI build + deploy → browser re-verification of both pages
(layout, SEO tags, JSON-LD, breadcrumb).

## Risks

- **Member PII regression** — the redesign touches the member view. Mitigation:
  the existing `test_member_page_hides_pii` assertion runs unchanged; the
  "View Business" action is the only new outbound element and carries no PII.
- **`<x-seo.meta>` wiring** — if `layouts/public` renders the component in a way
  that the page cannot override, the plan's first SEO task is to make the
  layout accept a per-page override before the description/OG work.
- **Missing image data** — businesses without a banner or profile image, and
  the gradient fallback, must be exercised; the plan includes a no-image test
  case.
