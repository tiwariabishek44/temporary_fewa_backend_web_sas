# Board Members — Redesign + Detail page (mobile + backend)

**Date:** 2026-06-10
**Scope:** NCDA Flutter app (primary) + minimal web backend (API + admin) to feed it.
**Web branch:** `feature/board-members-detail` (off `main` @ 2673cd7)
**Mobile branch:** `feature/board-members-redesign` (off committed HEAD @ 38923a0)

## Context — feature already exists

The Board Members feature is already built end-to-end:

- **Web:** `board_members` table, `BoardMember` model, admin Livewire CRUD
  (`App\Livewire\Admin\Board\MemberForm` / `MemberTable`), API
  `GET /api/v1/board/members` (index, module-gated `module:board_members`),
  `HomeFeedService::buildBoardMembers`.
- **Mobile:** `BoardMember` model, `BoardCubit`/`BoardState`, `HomeBoardMembersSection`
  (home preview), and a **dead** `BoardPage` grid (never referenced).

The DB **already has `bio_en` / `bio_ne`** columns and the admin form already edits
them — but the API never returns bio and the app never shows it.

This effort is therefore a **redesign + detail page + more-info enhancement**, not a
new build. It is **purely additive** — the existing index endpoint contract is unchanged.

## Locked decisions (user-approved 2026-06-10)

1. **Platform scope:** mobile + backend only. Web *public* board section is **not**
   redesigned this round.
2. **Detail "more info":** bio (existing) **plus** new admin-editable fields —
   term/tenure, email, phone, Facebook, LinkedIn.
3. **Home placement:** move the board section to sit **directly below the latest-update
   (`HomeHighlightsCard`)**, above the President's-message section.
4. **View All:** revive the dead `BoardPage` as a dedicated, redesigned board list;
   tapping any card (home preview or list) opens the new detail page.
5. **Card visual:** **2:3** portrait photo, `BoxFit.cover`, dark bottom gradient scrim,
   **name (bold, white) + role (white70) overlaid** at the bottom.

## New schema (web, tenant migration — reversible)

Add to `board_members` (all `nullable`):

| Column          | Type            | Notes                              |
|-----------------|-----------------|------------------------------------|
| `term_en`       | `string`        | e.g. "2024–2026" / tenure label    |
| `term_ne`       | `string`        | Nepali term label                  |
| `email`         | `string`        | contact email                      |
| `phone`         | `string`        | contact phone                      |
| `facebook_url`  | `string`        | social link                        |
| `linkedin_url`  | `string`        | social link                        |

`bio_en` / `bio_ne` already exist. Add the six columns to `BoardMember::$fillable`.

## API contract (the single source both sides build against)

**New:** `GET /api/v1/board/members/{id}` — module-gated `module:board_members`.
Returns only `publish_status = published` AND `is_active = true`; otherwise **404**.
Locale via `?lang=en|ne`, same fallback rule as index
(`$locale === 'ne' && $x_ne ? $x_ne : $x_en`).

```json
{
  "success": true,
  "data": {
    "id": 1,
    "full_name": "Ram Bahadur Thapa",
    "role_title": "President",
    "photo_url": "https://ncda.fewaoms.com/storage/board/ram.jpg",
    "bio": "Long bilingual bio text…",
    "term": "2024–2026",
    "email": "ram@ncda.org.np",
    "phone": "+9779800000000",
    "facebook_url": "https://facebook.com/…",
    "linkedin_url": "https://linkedin.com/in/…",
    "order_index": 1,
    "published_at": "2024-01-01T00:00:00+05:45"
  },
  "meta": {},
  "errors": []
}
```

Nullable fields return `null` when empty. Build the array directly via
`ApiResponse::success([...])` (mirror `MemberController::index`'s hand-built array; no
JsonResource needed). **Index endpoint stays exactly as-is** (lean: id, full_name,
role_title, photo_url, order_index, published_at).

**Mandatory:** add the new route to `database/seeders/ApiEndpointDescriptionsSeeder.php`
in the same commit (API-tester sync rule).

## Web tasks (`feature/board-members-detail`)

1. Migration: add the six nullable columns (reversible `down()`).
2. `BoardMember` model: extend `$fillable`.
3. `MemberController@show`: new method + route `Route::get('board/members/{member}', …)`
   inside the existing `module:board_members` group in `routes/tenant-api.php`.
   Enforce published+active (404 otherwise).
4. Admin `MemberForm`: add inputs + validation for term (EN/NE), email (`email`),
   phone, facebook_url (`url`), linkedin_url (`url`). **Tenant design tokens only**
   (`text-text`, `text-text-muted`, `border-border`, `bg-brand-primary`, sharp edges,
   no `dark:` variants) — match existing admin forms.
5. `ApiEndpointDescriptionsSeeder`: register the show route.
6. Tests:
   - API: `show` returns full payload EN + NE; 404 for unpublished/inactive; envelope shape.
   - Admin: `MemberForm` saves the new fields; validation rejects bad email/url.
   - Note: tenant-API feature tests may 404 locally without tenant context — verify the
     `show` logic via a controller/service-level test or assert on the model+resolver,
     per `feedback_tenant_api_tests_404_locally`.

## Mobile tasks (`feature/board-members-redesign`)

1. `BoardMember` model: add nullable `bio, term, email, phone, facebookUrl, linkedinUrl`;
   `fromJson` reads them when present (list omits → null; detail includes). Keep
   `sortByDisplayOrder` + existing props; add new fields to `props`.
2. `ContentRepository.fetchBoardMember({required int id, String? locale})` →
   `GET /api/v1/board/members/{id}` → `BoardMember.fromJson(response.data)`.
   Add to both the abstract interface and `HttpContentRepository`.
3. **`BoardMemberCard`** (new reusable widget): 2:3 `AspectRatio`, `Image.network`
   `BoxFit.cover` with person-icon fallback, a bottom→top dark gradient
   (`LinearGradient`, e.g. `Colors.black.withOpacity(0.75)` → transparent), name
   (bold white) + role (white70) overlaid bottom-left. Used by BOTH the home preview
   and the list page. `onTap` → push `BoardMemberDetailPage`.
4. `HomeBoardMembersSection`: replace `_BoardPreviewCard` with `BoardMemberCard`
   (sized for the horizontal rail). Wire **View All** → `BoardPage.route()`
   (currently points at `MembersPage` — change it).
5. `home_page.dart`: reorder so `HomeBoardMembersSection` renders **directly below
   `HomeHighlightsCard`**, above `HomePresidentMessageSection`. Keep the
   `boardEnabled`/`cmsEnabled` module gates.
6. **`BoardPage`** (revive): redesigned grid of `BoardMemberCard` (2:3); keep
   loading/empty/failure states; cards tap → detail.
7. **`BoardMemberDetailPage`** (new): `BlocProvider` + a `BoardMemberDetailCubit`
   (or reuse repo `fetchBoardMember`); large 2:3 hero photo, name, role, term, bio
   (bilingual via current locale), tappable email (`mailto:`) + phone (`tel:`),
   social-link buttons (hidden when null). `AppTopBar.standard` header. Loading/error states.
8. l10n: add any new keys (detail labels: bio/term/contact/email/phone/follow). Existing
   `homeBoard*` / `board*` / `membersBoard*` keys are present — reuse where possible.
9. Tests: `BoardMemberCard` (2:3 + gradient + overlaid text), detail page render +
   contact/social visibility, tap→detail navigation from home + list,
   `fetchBoardMember` repo test (mock ApiClient).

## Build sequence & integration

1. **Contract is frozen** (above). Web + mobile subagents build **in parallel**.
2. Each diff gets an **adversarial review** pass before merge.
3. **Merge gate (confirm with user):** web PR → `main` → **deploy first** (the API
   must be live), then run the mobile app against the deployed NCDA API and verify on
   the Pixel emulator (**prod** flavor) before merging mobile.
4. Mobile/home overlap note: the home hero-banner WIP (uncommitted on mobile `main`)
   also edits `home_page.dart`. The board branch is off committed HEAD, so reconcile
   the section ordering with that WIP at the mobile merge gate.

## Definition of done

- Migration applied; admin can enter term/email/phone/socials; bio editable (already).
- `GET /api/v1/board/members/{id}` live, locale-correct, 404-gated; API tester updated.
- App: 2:3 gradient cards on home + list; section directly below latest-update;
  View All → BoardPage; tap → detail with bio + term + contact + socials.
- Web tests + mobile tests green; both diffs review-approved; emulator-verified.
