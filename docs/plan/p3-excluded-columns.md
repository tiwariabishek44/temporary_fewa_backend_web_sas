# Hybrid i18n — deliberately EXCLUDED suffix columns

These `_en`/`_ne` columns exist but are **not** authored bilingual content, so they were consciously NOT converted to hybrid JSON. Recorded here so a future sweep doesn't "finish the job" incorrectly.

| Table.column | Why excluded |
|---|---|
| `users.pan_number_en` / `_ne` | PAN tax **identifier** — same number in ASCII digits (`_en`) vs Devanagari digits (`_ne`). Numeral transliteration of an ID, not translation. Indexed, API-validated as a fixed-length string. |
| `membership_requests.pan_number_en` / `_ne` | Same as above — a denormalized snapshot of `users.pan_number_*` at request time. |
| `member_documents.remarks_en` | Denormalized single-language copy of `review_notes` (`remarks_ne` always null). No bilingual authoring path exists. |
| `accounting_transactions.description_ne` | **Orphaned** `_ne` with no matching `_en` — a lone single-language column, not a bilingual pair. Nothing to JSONify; left plain. |

Non-suffix single-language columns like `users.name` / `user_name` are ordinary columns, never part of the `_en`/`_ne` system.

## Coverage summary
- **85 content tables** converted to hybrid JSON (`{en,ne,ko}` canonical + STORED generated `_en`/`_ne`/`_ko`), across Batches A–D.
- **4 columns** excluded (above).
- All genuinely translatable tenant content is now multilingual-ready for up to 5 languages behind the `dynamic_i18n` flag.
