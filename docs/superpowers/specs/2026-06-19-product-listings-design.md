# Product Listings — Design Spec

- **Date:** 2026-06-19
- **Branch:** `feature/product-listings` (worktree `web/.worktrees/feature-product-listings`)
- **Module key:** `product_listings`
- **Status:** Approved design; round 1 = web + API (mobile buyer UI deferred to round 2).

## 1. Summary

Let a verified business publish its **products** as social-post-style cards. Products are
children of an existing `BusinessListing` (the business owner self-services them), every
product is **admin-verified** before going public, and buyers can reach the seller through a
**Call** button, a **WhatsApp** link, and — via the API for the mobile app — an in-chat
**enquiry** that drops a product card into a normal DM conversation with the seller.

The feature reuses three mature subsystems:

- **Business Directory** — supplies the seller identity (`BusinessListing`, one per user),
  the `phone_primary` that powers Call/WhatsApp, and the proven `pending → active/rejected/unlisted`
  moderation state machine + service/audit-log pattern.
- **Services / Professionals** — supply the category-CRUD and first-install seeding patterns.
- **Chat** — supplies idempotent DMs and the FCM push fan-out. We extend chat **additively** so
  a message can reference a product, without changing any existing chat behavior.

## 2. Decisions (locked)

| Decision | Choice |
| --- | --- |
| Seller entity | Reuse `BusinessListing`; module `requires: ['business_directory']`. |
| Who creates | Business owner self-service (web + API) + **mandatory** admin verification. |
| Field model | Fixed columns (not the dynamic field engine). |
| Round-1 surfaces | Web (admin + owner + public) and v1 API. Mobile buyer UI is round 2. |
| Order request | Just **start a conversation** — no order entity, no status machine. The enquiry posts a message carrying a product reference; a product card renders at the start, the seller is notified, then it's a normal chat. |
| Public web buyer actions | **Call** (`tel:`) + **WhatsApp** (`wa.me/`), both derived from `phone_primary`. In-chat enquiry is API-only this round. |
| Verification strictness | Per-product `pending → approved`, plus a tenant **auto-approve** setting (default **OFF**). |

### Default decisions (carried into the design)

- Image gallery capped at **6** images; first/`is_primary` is the cover. Public disk under
  `product-listings/{id}/...` via a `ProductImageStore` mirroring `ListingImageStore`.
- Pricing = `price` (nullable) + `is_negotiable` + `is_available`. Single tenant currency
  (no per-product currency column).
- WhatsApp number is derived from `BusinessListing.phone_primary` (normalized to international
  form); the WhatsApp button is hidden when the number can't be normalized. No new phone field.
- Product **categories are a new tenant taxonomy** (`product_categories`), not a reuse of
  `business_categories`.
- Status enum mirrors Business Directory's four-state machine (`pending|active|rejected|unlisted`).
- A `ProductListingAuditLog` is included for parity with `BusinessDirectoryAuditLog`.

## 3. Architecture

Standalone tenant module `product_listings`, dependent on `business_directory`. It owns its own
migrations, models, service layer, Livewire components, routes, permissions, nav entry, and
module gate. The **only** change to an existing table is one additive nullable column on
`chat_messages`.

```
BusinessListing (existing, 1:1 user)
  └── hasMany ProductListing
        ├── belongsTo ProductCategory (nullable)
        ├── hasMany ProductImage (gallery, ≤6)
        └── moderation: pending|active|rejected|unlisted  (mirrors BusinessListing)

ChatMessage (existing)  +  product_listing_id (nullable FK)  → renders as a product card
```

## 4. Data model

### 4.1 New table: `product_listings`

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint PK | |
| `business_listing_id` | FK → `business_listings.id` | `cascadeOnDelete` |
| `product_category_id` | FK → `product_categories.id` nullable | `nullOnDelete` |
| `name` | string(160) | |
| `description` | text nullable | |
| `price` | decimal(12,2) nullable | single tenant currency |
| `is_negotiable` | boolean default false | |
| `is_available` | boolean default true | in/out of stock badge |
| `status` | enum `pending|active|rejected|unlisted` | default `pending` |
| `submitted_at` | timestamp nullable | |
| `approved_at` / `approved_by` | timestamp / FK `admin_users` nullable | |
| `rejected_at` / `rejected_by` / `reject_reason` | timestamp / FK / text nullable | |
| `unlisted_at` / `unlisted_by` / `unlist_reason` | timestamp / FK / text nullable | |
| `sort_order` | integer default 0 | |
| `deleted_at` | soft delete | |
| timestamps | | |

Indexes: `(business_listing_id, status)`, `(status, sort_order)`.

Model `ProductListing`: relations `businessListing()`, `category()`, `images()`,
`primaryImage()`, `approvedBy()/rejectedBy()/unlistedBy()`; scopes `active()`, `pending()`,
`forBusiness()`, `search()`; status constants mirroring `BusinessListing`.

### 4.2 New table: `product_images`

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint PK | |
| `product_listing_id` | FK → `product_listings.id` | `cascadeOnDelete` |
| `image_path` | string(255) | public disk relative path |
| `is_primary` | boolean default false | exactly one true per product |
| `sort_order` | integer default 0 | |
| timestamps | | |

### 4.3 New table: `product_categories`

Mirrors `ServiceCategory`: `id`, `name_en`, `name_ne`, `sort_order`, `is_active`, timestamps.
Tenant-defined, admin-managed.

### 4.4 Additive change: `chat_messages.product_listing_id`

```php
$table->foreignId('product_listing_id')->nullable()
      ->constrained('product_listings')->nullOnDelete();
```

This mirrors the existing `attachment_file_id` column exactly. Existing messages have it `null`
and render/behave **identically**. `ChatService::sendMessage(..., array $payload)` already takes a
payload array, so the reference is carried with no signature change. **Regression gate: all
existing chat tests must remain green.**

## 5. Business owner self-service

- **Web:** `/you/products` (gated on the user owning an `active` `BusinessListing`):
  list own products, create/edit (name, category, price, negotiable, availability, image
  gallery), delete. Mirrors `App\Livewire\User\BusinessListing\Form` conventions.
- **API:** `GET /api/v1/products/me`, `POST /api/v1/products`, `PATCH /api/v1/products/{id}`,
  `DELETE /api/v1/products/{id}`.
- Create/edit submits to `pending` — unless the tenant's `product_listings.auto_approve` setting
  is ON, in which case it publishes straight to `active` (two audit rows: submitted + approved).
- Authorization is enforced by a `ProductListingPolicy` (owner = `businessListing.user_id`),
  mirroring `BusinessListingPolicy`. Owner actions do **not** require admin permissions.

## 6. Admin verification

`ProductListingService` with `submit / approve / reject(reason) / unlist(reason) / relist`, each in
a DB transaction, writing a `ProductListingAuditLog` row and firing an event. This mirrors
`App\Services\BusinessDirectory\ListingService` method-for-method.

Admin UI:

- `/admin/product-listings` — moderation queue (default filter **pending**, plus status filter +
  search; pending count badge). Permission `product_listings.view`.
- `/admin/product-listings/{product}` — detail + status-aware action bar (approve / reject+reason
  when pending; unlist+reason when active; relist when unlisted). Permission
  `product_listings.moderate`.
- `/admin/product-listings/categories` — category CRUD. Permission `product_listings.categories.manage`.
- `/admin/product-listings/settings` — toggles `auto_approve` and the public `public_enabled`
  kill-switch. Permission `product_listings.settings.manage`.

Tenant setting `product_listings.auto_approve` defaults **OFF**. When ON, owner submissions skip
`pending`.

## 7. Public web (round-1 buyer surface)

- `/products` — public catalog of `active` products (search + category/business filters,
  pagination). Honors a `product_listings.public_enabled` kill-switch (404 when disabled).
- `/products/{id}` — product detail: image gallery, price/negotiable, availability, business name,
  and **two buyer actions**:
  - **Call** — `tel:` link to the business `phone_primary`.
  - **WhatsApp** — `https://wa.me/<normalized phone_primary>`; hidden if the number can't be
    normalized.
- Active products also surface on the existing business directory detail page.
- No chat UI on web — consistent with the decision that in-chat enquiry is API-only this round.

> Public pages have no Alpine.js (Alpine ships with Livewire = admin only). Any interactive bits
> on the public catalog/detail use vanilla JS via `@push('scripts')`, and are verified in a real
> browser (full-page tests can't catch this class of bug).

## 8. Chat enquiry ("order request") — API only this round

`POST /api/v1/products/{id}/enquiry` (buyer auth required):

1. Resolve the seller (the product's `businessListing.user_id`).
2. Find-or-create the idempotent DM between buyer and seller
   (`ChatService::findExistingDm` / `createDm`).
3. `sendMessage` with a payload carrying `product_listing_id` (+ a default opener body).
4. Return the chat.

The mobile client (round 2) renders any message with `product_listing_id` set as a **product card
at the start of the conversation**; from there it is an ordinary chat the two parties drive
themselves. Because DMs are idempotent (one thread per buyer↔seller pair), attaching the product
to the **message** (not the chat) lets a buyer enquire about several products over time in the
same thread — each enquiry drops a fresh card in.

## 9. Notifications

Reuse the existing path: `ChatMessageObserver → NotifyChatMessageJob → ChatPushNotifier`. When a
message has `product_listing_id`, **additively** enrich the FCM `data` payload (`product_id`,
`product_name`, primary image URL) so the push reflects the product. No change to existing chat
notification behavior or payload shape for non-product messages.

## 10. Module gating, permissions, seeding

- `config/modules.php` entry `product_listings`: `requires: ['business_directory']`,
  `default_sectors: ['*']`, `default_install: false`, `plan_capability: null`,
  `routes.admin_prefix: 'admin/product-listings'`.
- Permissions: `product_listings.view`, `product_listings.moderate`,
  `product_listings.categories.manage`, `product_listings.settings.manage`.
- Routes wrapped in `middleware('module:product_listings')` (404 when not installed).
- Admin sidebar: a `Product Listings` group in `AdminNavBuilder`, gated by
  `if ($modules['product_listings'])`.
- **Install seeding** (first-install-guarded, via a `SeedProductListingsDefaultsOnInstall`
  listener on `ModuleStateChanged`):
  - `ProductListingPermissionsSeeder` — idempotent `updateOrCreate`, synced to the superadmin role.
  - A few default `product_categories`.
  - `product_listings.auto_approve = false` setting.
- Per the new-module rollout note: add the **`ModuleSectorSeeder`** entry (central) so
  `setInstalled` doesn't throw `SectorDoesNotAllowException`, and add it to `deploy.sh`
  (deploy auto-runs migrations + permissions, but **not** `ModuleSectorSeeder`).

## 11. Out of scope (round 1)

- Mobile app UI (browse / enquiry / call) — the API is built to be ready for it.
- Any order / cart / payment / fulfilment entity or status tracking.
- Web chat UI (chat stays API/mobile).
- Per-product analytics, reviews, ratings, inventory counts.
- A dedicated WhatsApp number field (derived from `phone_primary` for now).

## 12. Testing

- **Models & relations:** `ProductListing`, `ProductImage`, `ProductCategory`; primary-image
  selection; soft deletes.
- **Service:** `ProductListingService` approve / reject / unlist / relist, audit rows, events,
  and the `auto_approve` path.
- **Owner self-service:** create/edit/delete, ownership policy, submit-to-pending vs auto-approve.
  HTTP-smoke the owner + public pages (full-page render), per the Livewire full-page testing gap.
- **Field validation & image store:** required fields, price coercion, gallery cap, primary image.
- **Public:** catalog filters, `public_enabled` kill-switch, Call/WhatsApp rendering and number
  normalization.
- **API:** browse + `me` + enquiry. Enquiry is verified at the **service level** (tenant API
  feature tests 404 locally) plus a live curl on a real tenant host.
- **Chat (additive):** message with `product_listing_id` persists/loads; payload enrichment;
  **all existing chat tests stay green**.
- **Seeders:** idempotency; module-registration test for the config entry + permissions.

> Worktree test caveat: running `php artisan test` from a `.worktrees/` worktree can autoload via
> the shared `vendor` and silently test `main`'s code. At implementation time, follow the
> documented parallel-worktree procedure (own vendor + dump-autoload, or apply-to-main-and-test)
> so results reflect this branch.

## 13. Build sequence (high level)

1. Migrations (3 new tables + additive `chat_messages` column) + models + factories.
2. `ProductImageStore` + `ProductListingService` (+ events, audit log) — unit tested.
3. Module config entry, permissions seeder, category + auto-approve seeding, `ModuleSectorSeeder`,
   nav entry, `deploy.sh` line.
4. Admin Livewire (queue, detail+actions, categories, settings).
5. Owner self-service (web `/you/products` + API CRUD), policy.
6. Public web (catalog, detail, Call/WhatsApp).
7. Chat enquiry endpoint + notification payload enrichment.
8. Full test pass + browser verification + adversarial review gate.
