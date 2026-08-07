# Liquor Association of Kathmandu — Documentation

This repository documents the bilingual (English/Nepali) membership platform:
- **Web**: Laravel + Livewire + REST API
- **App**: Flutter using `/api/v1`

## Structure
- `/docs/00-foundation`: product alignment, IA, RBAC, localization
- `/docs/10-design`: design system, pages, content templates
- `/docs/20-architecture`: tech blueprint, data model, API, auth, notifications
- `/docs/30-modules`: per-feature specs and APIs
- `/docs/40-quality`: NFRs, security/compliance, QA, acceptance criteria
- `/docs/50-ops`: deployment, CI/CD, observability, backups

## Decision Log (canonical)
All locked choices are reflected in the docs. Key highlights:
- Users table for auth; Members table for membership state (`users.is_member` flag)
- Term-based `memberships` per renewal; activation requires admin approval + confirmed payment
- Membership types are admin-defined, NPR-only prices; bilingual fields via `_en` and `_ne`
- Table-driven document requirements per membership type
- Notifications: in-app + push; optional SMS via Aakash
- Notices and News are separate models
- Publishing: `draft → published → archived`
- Storage: local disk (public and private), private files gated via controller
- RBAC: permissions-first, roles are bundles; seed one superadmin
- Admin IA: 14-section layout (Members, Requests, Types, Plans, Notices, News, Prices, Banners, Media, Downloads, Reports, RBAC, Settings)
- API: `/api/v1`, consistent envelope, cursor pagination, `?lang`, error schema parity
- Renewal cadence: auto-invoice D-30, reminders D-14, D-3, D0; admin-configurable

# fewaoms_web_saas
