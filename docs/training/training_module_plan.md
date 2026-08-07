# Training Module — Mobile App Integration Plan

> **Context:** The training module is fully live on the web (admin panel + REST API).
> The Flutter app just needs to **consume the existing API** — no backend changes needed.
>
> Unlike the loan module (read-only), training **does** allow two member actions:
> **enrolling** in a training and **marking it complete**. Everything else (creating
> trainings, uploading materials, issuing templates) stays admin-only on the web.

---

## What the API gives you

All endpoints are under `/api/v1/` and behind a **module guard** (`module:training`).
Some are public, some require a **Bearer token** (Sanctum).

| Endpoint | Auth | What it returns |
|---|---|---|
| `GET /training/categories` | Public | Active training categories (localized name/description) |
| `GET /training` | Public* | List of published trainings the caller is allowed to see |
| `GET /training/{slug}` | Public* | Full training detail + materials list |
| `POST /training/{slug}/enroll` | Required | Enrolls the logged-in member; idempotent |
| `POST /training/enrollments/{id}/complete` | Required | Marks an enrollment complete; issues certificate if configured |
| `GET /training/enrollments` | Required | The logged-in member's enrollments |
| `GET /training/enrollments/{id}/certificate` | Required | Certificate serial + signed download URL |

> *Public endpoints behave better **with** a token: the access tier the caller sees
> depends on auth state (see "Access tiers" below). Always send the token if you have one.

---

## Access tiers (important)

Every training has an `access_tier`. The API filters the list and gates `show`/`enroll`
based on **who is calling**:

| Caller | Can see / enroll in |
|---|---|
| Not logged in | `public` only |
| Logged in, **not** a member | `public` + `registered` |
| Logged in **and** a member | `public` + `registered` + `member` |

You do **not** need to enforce this client-side — the API does it. But you should know
why a training may be missing from the list or return `403`: the caller's tier is too low.

---

## Key data you'll work with

### Category object (from `GET /training/categories`)
```
id            → int
slug          → string
name          → localized string (already resolved for ?lang)
description   → localized string (nullable)
```

### Training listing object (from `GET /training`)
```
id                → int
slug              → string  (use this as the route key, not id)
title_en          → string
title_ne          → string  (nullable)
summary_en        → string  (nullable)
summary_ne        → string  (nullable)
access_tier       → "public" | "registered" | "member"
has_certificate   → bool    (true if a certificate is issued on completion)
cover_image_url   → string  (nullable, absolute URL)
```

### Training detail object (from `GET /training/{slug}`)
```
id, slug
title_en, title_ne
summary_en, summary_ne
description_en, description_ne   → long-form HTML/text body
cover_image_url                  → nullable absolute URL
access_tier
has_certificate
materials[]                      → see below
```

### Material object (inside training detail)
```
id         → int
type       → "file" | "link"
label_en   → string
label_ne   → string (nullable)
file_url   → absolute URL  (set when type = "file", else null)
url        → external URL  (set when type = "link", else null)
```
> A material is **either** a file **or** a link, never both. Pick `file_url` or `url`
> based on `type`.

### Enrollment object (from `POST /enroll`, `POST /complete`, `GET /enrollments`)
```
id                    → int  (use this for /complete and /certificate)
training_id           → int
training_slug         → string
training_title        → string (English title)
enrolled_at           → ISO 8601 timestamp
completed_at          → ISO 8601 timestamp (null until completed)
certificate_issue_id  → int (null until a certificate is issued)
```

### Certificate object (from `GET /enrollments/{id}/certificate`)
```
serial        → string
download_url  → signed private URL to the PDF (nullable)
```

---

## Response envelope

Every response uses the standard envelope:
```json
{ "data": { ... }, "meta": { ... }, "error": null }
```
List endpoints return `data.items` (array) and `meta.count` (int).
Errors return `data: null` and a populated `error: { code, message, details }`.

---

## Screens to build

### 1. Training List Screen
**Route:** `/training`

1. Call `GET /training/categories` → render a category filter (chips or dropdown).
2. Call `GET /training` (optionally `?category_id=`) → render one card per training.

Each card shows:
- `cover_image_url` (placeholder if null)
- Localized title + summary
- A small badge if `has_certificate` is true (e.g. "🏅 Certificate")
- Optionally an access-tier hint for `member`-only trainings

Tapping a category chip re-fetches `GET /training?category_id={id}`.
Tap a card → Training Detail Screen (pass the `slug`).

Empty state: "No trainings available yet."

---

### 2. Training Detail Screen
**Route:** `/training/{slug}`

Call `GET /training/{slug}` — returns everything in one shot.

**Sections:**
- **Header:** cover image, title, summary
- **Description:** render `description_en` / `description_ne` body
- **Materials list:** one row per material
  - `type = file` → open/download `file_url`
  - `type = link` → open `url` in browser/webview
- **Enrollment action** (bottom button — see state machine below)

**Enrollment button state machine** (cross-reference with `GET /training/enrollments`):

| Member state | Button |
|---|---|
| Not enrolled | **"Enroll"** → `POST /training/{slug}/enroll` |
| Enrolled, not completed | **"Mark as Complete"** → `POST /training/enrollments/{id}/complete` |
| Completed, no certificate | Show "Completed ✓" (disabled) |
| Completed, `has_certificate` true | **"Download Certificate"** → certificate flow |

> To know the current state, load `GET /training/enrollments` once (cache it) and match
> by `training_slug`. After a successful enroll/complete call, update local state from
> the returned enrollment object — no need to refetch the whole list.

If `GET /training/{slug}` returns `403` → the member's tier is too low; show a friendly
"This training is for members only" message instead of the content.

---

### 3. My Trainings Screen
**Route:** `/training/enrollments`

Call `GET /training/enrollments`. Show the member's enrollments, newest first:
- `training_title`
- Enrolled date (`enrolled_at`)
- Status: "In progress" (no `completed_at`) or "Completed" (`completed_at` set)
- If `certificate_issue_id` is set → a "Certificate" action

Tap a row → Training Detail Screen for that `training_slug`.

---

### 4. Certificate flow
When the member taps "Download Certificate":
1. Call `GET /training/enrollments/{id}/certificate`.
2. If `404` (`NOT_FOUND`) → certificate not issued yet; show "Certificate is being
   generated, check back shortly."
3. If success → open `download_url` (a signed URL — open it directly, do not append
   the auth token; the signature authorises it).
4. Optionally show the `serial` on screen.

---

## Flow diagram

```
Member taps "Training" in bottom nav
        |
        v
  GET /training/categories  +  GET /training
        |
   +----+----+
   |         |
No data   Training cards (filter by category)
   |         |
Empty      Tap a card
state          |
               v
       GET /training/{slug}
               |
        Training Detail Screen
        [ Header | Description | Materials | Action button ]
               |
   +-----------+-----------+-------------------+
   |           |           |                   |
 Enroll    Mark Complete   Download Cert     403 -> "members only"
   |           |           |
POST enroll  POST complete  GET .../certificate
```

---

## Handling the module guard

The training endpoints are behind the `module:training` guard — if the organisation
has not enabled the training module, the API returns **404**.

In Flutter:
- Probe once at app start / login (e.g. `GET /training/categories`).
- If it returns `404` → hide the "Training" tab from the bottom nav entirely.
- Store the flag in app state; do not re-probe on every screen.

---

## Localization

- Send `?lang=en` or `?lang=ne` on **every** request.
- Categories come back **pre-localized** (`name`, `description` already resolved).
- Trainings and materials return **both** `_en` and `_ne` fields — pick the right one
  client-side based on the current locale, falling back to `_en` if the `_ne` value is
  empty.
- `description_*` may contain HTML — render with a safe HTML widget.

---

## Error handling

| Situation | API response | What the app should do |
|---|---|---|
| Module disabled | `404` | Hide Training from nav |
| Training tier too high for caller | `403` `FORBIDDEN` | "This training is for members only" |
| Training slug not found | `404` | "Training not found", go back |
| Enroll when not allowed | `403` `FORBIDDEN` | "You can't enrol in this training" |
| Certificate not issued yet | `404` `NOT_FOUND` | "Certificate not ready yet" |
| Not authenticated on a protected call | `401` | Route to login |

Never show raw API error strings — translate `error.code` to friendly localized copy.

---

## Implementation order (suggested)

1. **API layer** — add a `TrainingRepository` with:
   `fetchCategories()`, `fetchTrainings({categoryId})`, `fetchTraining(slug)`,
   `enroll(slug)`, `complete(enrollmentId)`, `fetchEnrollments()`,
   `fetchCertificate(enrollmentId)`.
2. **Module probe** — wire the `404` check into app-start state; conditionally show the
   Training tab.
3. **Training List Screen** — categories filter + cards.
4. **Training Detail Screen** — header, description, materials.
5. **Enrollment state machine** — load `/enrollments`, drive the action button.
6. **My Trainings Screen** — enrollment list.
7. **Certificate flow** — fetch + open signed URL.
8. **Empty + error states** — no trainings, network error, module disabled, 403/404.

---

## What you DO implement (member actions allowed)

- **Enroll** in a training (`POST /training/{slug}/enroll`)
- **Mark complete** (`POST /training/enrollments/{id}/complete`)
- View own enrollments and download own certificates

## What you do NOT implement

- Creating / editing trainings or categories — **admin web only**
- Uploading or editing training materials — **admin web only**
- Marking *other* members complete, or admin-driven completion — not exposed
- Per-material progress tracking, quizzes, or scoring — not part of this module
- Viewing other members' enrollments or certificates — every protected endpoint is
  scoped to the authenticated user; there is no member-ID switching

---

## Notes & gotchas

- **Use `slug`, not `id`,** as the route key for trainings (`show`/`enroll` take a slug).
  Enrollment endpoints (`complete`, `certificate`) take the **enrollment `id`**.
- **Enroll is idempotent** — calling it twice returns the same enrollment, no error.
- `cover_image_url` and material `file_url` are **public-disk** URLs — load them directly.
  The certificate `download_url` is a **signed private** URL — also open directly, but it
  expires, so fetch it fresh each time the member wants the certificate.
- A training with `has_certificate = false` will never produce a certificate — don't show
  a certificate button for it even after completion.

---

> **Rule of thumb:** Members can *discover, enrol, and complete* trainings in the app.
> Anything that creates or edits training content belongs on the web admin panel.
