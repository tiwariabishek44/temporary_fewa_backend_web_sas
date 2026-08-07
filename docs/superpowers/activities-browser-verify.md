# Activities — Real-Browser Verification

- **Date:** 2026-06-19
- **Tenant:** `ncda` (local, `http://ncda.local:8002/our-works`), activities module enabled, 1 published demo activity (banner + 5 photos = 6 images, 2 member tags).
- **Tool:** Chrome DevTools MCP. Screenshots: `/tmp/ourworks_feed.png`, `/tmp/ourworks_lightbox.png`, `/tmp/ourworks_lightbox6.png`.

## Results

| # | Check | Result |
|---|---|---|
| 1 | Public feed renders FB-style post cards | ✅ PASS — org-avatar header + name + "May 12, 2026" timestamp + "COMMUNITY EVENTS" badge + bold title + description + tag line + "View Details" |
| 2 | Photo mosaic (4 visible tiles + `+N` overlay for 6 images) | ✅ PASS — 2×2 mosaic with a **`+2`** overlay on the 4th tile |
| 3 | Lightbox opens + navigates the FULL gallery | ✅ PASS — clicking the `+2` tile opened the modal at **4 / 6**; Next advanced to 5/6 then **6 / 6**; Prev/Close present; next-arrow correctly hidden at the last image. (The earlier "clamped to 4" bug is fixed.) |
| 4 | Public nav wiring | ✅ PASS — "Our Works" appears in the navbar (the `MenuTree` fix); category filter pills ("All" / "Community Events" → `?category=community-events`) present |
| 5 | Rich-text formatting preserved | ✅ PASS — "blood donation camp" renders **bold** in the description (the `clean()` fix; `strip_tags` would have flattened it) |
| 6 | Member tags | ✅ PASS — "with **Arjun Distillery** , Guest Volunteer" — linked member resolves to `/members/1`, free-text name renders plain |
| 7 | Image URL resolution | ✅ PASS — lightbox image URL resolves via `/tenancy/assets/placeholders/...` (correct tenant asset path from `File::url()`) |

## Notes
- The mosaic/lightbox images display as broken placeholders **only** because the reused demo `File` rows point to placeholder paths with no actual files on the local dev disk — the generated URLs are correct (`/tenancy/assets/...`). On a tenant with real uploaded photos the images render normally.
- Minor cosmetic: the tag line shows a space before the comma ("Distillery , Guest") — non-blocking polish.

## Local dev state changed for this verification (revert if undesired)
- `tenants.sector_id` for `ncda` set `NULL → 1 (generic)` (it was an anomaly; generic is ncda's actual sector).
- `activities` module enabled for local `ncda`; 4 activity migrations applied to the local `ncda` tenant DB; 1 `is_example` demo activity + 1 demo category seeded.
- These are LOCAL-only (ncda.local); production ncda is unaffected.
