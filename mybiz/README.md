# BizPage — single-page business websites (Phase 1 MVP)

Implementation of [PRD-BizPage.md](PRD-BizPage.md), Phase 1 scope (§16): vanilla PHP 8.2, vanilla JS (ES modules), CSS, MySQL 8 — no frameworks. Runs entirely in Docker.

## Quick start

```bash
cp .env.example .env          # then set APP_KEY to a long random string
docker compose up -d --build  # app on http://localhost:8080
```

On boot the app container waits for MySQL, runs migrations and the idempotent seed (categories, templates, themes, features, plans, first super admin from `ADMIN_EMAIL` / `ADMIN_PASSWORD`).

| URL | What |
|---|---|
| http://localhost:8080 | Marketing home |
| http://localhost:8080/login | Owner sign-in (Google; plus **dev login** when `APP_ENV=local` and `DEV_LOGIN=true`) |
| http://localhost:8080/dashboard | Owner CMS |
| http://localhost:8080/admin | Super Admin (email + password + optional TOTP) |
| http://localhost:8080/plans | Public plans page (generated from DB) |
| http://localhost:8080/{slug} | Public business page |

Useful commands:

```bash
docker compose exec app php tests/run.php                   # unit tests
docker compose exec app php bin/migrate.php                 # run new migrations
docker compose exec app php bin/seed.php                    # re-sync feature modules / reference data
docker compose exec app php bin/create-admin.php a@b.com 'S3cure-pass!' super --totp
docker compose exec app php bin/cron.php                    # housekeeping (schedule hourly)
docker compose --profile tools up -d adminer                # DB UI on :8081
```

### Google OAuth
Create an OAuth client (Web) in Google Cloud, add `http://localhost:8080/auth/google/callback` as redirect URI, and set `GOOGLE_CLIENT_ID` / `GOOGLE_CLIENT_SECRET` in `.env`. Flow: Authorization Code + state + PKCE, ID token verified server-side.

## Architecture

```
public/            web root — index.php front controller, assets, uploads/
app/Core/          Env, DB (PDO wrapper), Router, Session, Csrf, Migrator
app/Services/      Entitlements, Sites, Slug, Collections, Media, SiteRenderer, Analytics, Hours, EventStatus, …
app/Controllers/   public, owner CMS, JSON API, Admin/*
app/Features/{key} self-contained feature modules: feature.json, data.php, render.php, admin.php (optional)
app/Views/         PHP templates (layouts, site/, dashboard/, admin/)
migrations/        NNN_name.sql, applied in order once
bin/               migrate, seed, create-admin, cron
tests/             zero-dependency test runner
docker/            Dockerfile (php:8.2-apache + GD/WebP), apache vhost, php.ini, entrypoint
```

### Key design points
- **Entitlements** (`app/Services/Entitlements.php`, PRD §4.8): one resolver — global off → site override → user override → plan → locked. All checks go through `Entitlements::can()/limit()`. Limits `-1` = unlimited. Overrides with `expires_at` revert automatically at read time.
- **Feature modules**: add a folder in `app/Features/` with a `feature.json` (tier, default limits, editable collections and field specs) and `data.php` / `render.php`; run `bin/seed.php`. The CMS editor, API, limit enforcement and Plans page pick it up automatically.
- **Never destroy data**: downgrades/disables trim public rendering (`data.php` applies limits), content is retained.
- **Same schema, different language**: categories only change labels, default sections/order, starter text and schema.org type.
- **Public page**: server-rendered, cookie-free, cached to disk (60 s TTL, invalidated on every save), OG/Twitter tags, JSON-LD `LocalBusiness` subtype with hours and aggregate rating, sitemap.xml, robots.txt, floating Call/WhatsApp/Directions, privacy-friendly beacon analytics (hashed IPs).
- **Security**: prepared statements only, output escaping, CSRF tokens (header for JSON API), same-origin check on visitor endpoints, CSP/HSTS/XFO headers, rate limiting (admin login lockout, reviews, likes, reports, tracking), honeypot on reviews, uploads re-encoded with GD (EXIF stripped) and served from a non-executable directory, Argon2id admin passwords, optional TOTP.

## Phase 1 scope status

Implemented: Google login (owner) + admin login (+2FA), onboarding wizard, slug engine (validation, reserved words, live availability, 301 history), My Sites, CMS (General, Design, Sections & order with drag-drop, per-feature tabs, Analytics, Share & QR, Settings), live preview (mobile/desktop), media upload with client resize + server re-encode + quota, features C01–C10 (hero/about, contact & locations, hours with open-now badge, catalog, gallery, events with auto status/expiry, reviews with moderation, likes, custom links, social & share), 3 templates × 6 free + 2 premium themes, Plans page from DB, plan & usage widget, setup checklist, report abuse, basic analytics (G03), admin: dashboard, users (suspend, plan assignment, impersonation), sites (suspend/unpublish/transfer), feature registry, per-user/per-site overrides with expiry, plans manager, categories/templates/themes managers, moderation queue, audit log, settings (reserved slugs, maintenance, cache).

## Phase 2 — Monetise & Engage (implemented)

- **Billing** (`app/Services/Billing.php`, `app/Services/Payments/*`): gateway abstraction with a **sandbox** driver (local simulated hosted checkout, HMAC-signed webhooks) and a **Stripe** driver (Checkout Sessions, `Stripe-Signature` verification). Monthly/yearly, no-card trials (one per account), mid-period **upgrade with proration credit**, downgrade scheduled at period end, cancel/resume, idempotent webhooks, invoices + PDF receipts, refunds, **dunning** (3 attempts, 3 days apart, then cancel → 7-day grace). Billing writes `user_plans`, so the entitlement engine is unchanged.
- **Coupons (A07)**: percent / fixed / trial-days codes (seeded `LAUNCH30` = 30-day Premium trial), per-plan, max redemptions, expiry, once per user.
- **Modules**: Offers & coupons (countdown, claim counter, auto-hide), Fanwall (Premium; moderated, pin, photos, likes), Announcement banner/popup (scheduled), Enquiry form + inbox (custom fields & CSV export on Premium, monthly limit), WhatsApp ordering with message template, FAQ (with FAQPage JSON-LD), add-to-calendar (.ics + Google).
- **Visitors**: Google sign-in for reviews/fanwall (verified badge, no captcha); anonymous posts need the self-hosted signed, single-use captcha + honeypot + rate limits. Profanity is masked and auto-reported to the moderation queue.
- **Growth**: QR kit (poster, table tent, sticker, business card; logo/colours on Premium), review-request link + WhatsApp template (`?review=1`), Google Business Profile helper.
- **Notification centre (M09)**: in-app bell + email for reviews, fan posts, enquiries, limits, payments, trial/plan expiry, moderation.
- **Admin**: Billing (MRR, subscriptions, invoices, refunds, webhook log, sandbox "make next renewal fail"), Coupons, Feature flags (`off/all/percent/users`; `online_payments` gates self-serve checkout), moderation of fanwall posts.

Run `php bin/cron.php` hourly — it ends trials/cancelled plans, sends reminders, and (sandbox only) performs renewals and dunning retries.

### Using Stripe instead of the sandbox
Set `PAYMENT_GATEWAY=stripe`, `STRIPE_SECRET_KEY`, `STRIPE_WEBHOOK_SECRET`; add a webhook endpoint `{APP_URL}/webhooks/stripe` for `checkout.session.completed`, `invoice.paid`, `invoice.payment_failed`, `customer.subscription.deleted`. The Stripe driver is implemented against Stripe's documented API but has **not been exercised against a live Stripe account** yet. Downgrades between paid plans on Stripe are "cancel, then resubscribe" for now.

## Phase 3 — Growth & Pro Tools (implemented)

- **Category packs v1** (`app/Data/category_packs.php` → `categories.config`, admin-editable): Restaurant, Hotel, Sports, Flower shop, Salon, Gym. Each adds labels, a tag vocabulary, extra fields stored in `attrs` JSON (spice level, allergens, room capacity, service duration, class schedule, fixtures with scores, player positions…), booking mode, live-status presets, default section order and hidden starter samples. Same schema for every category.
- **New modules**: Reservations / appointments / stay requests with owner confirm/decline and customer email (C23), Team / players (C18), Video with click-to-load privacy-enhanced embeds (C19), Social feed — Facebook page + Instagram posts, click-to-load (C20), PDF Downloads (C22), Membership / pricing plans (C24), Testimonials highlight (C17), Delivery info with live same-day cut-off (C27), Countdown (C30), one-tap Live status badge with auto-expiry (C31).
- **Pro tools**: Lead inbox / mini-CRM across enquiries + bookings with CSV export (G08), advanced analytics — weekday×hour heatmap, top links, 12-month history, CSV (G04), SEO checklist & score, Google-result preview, JSON-LD preview (G05), section scheduling (G10), GA4 / GTM / Meta Pixel loaded only after cookie consent (G15), share-card image generator (G02), owner referral programme (+30 Premium days per published referral, capped, never downgrades) (G12).
- **CMS**: catalog CSV import (preview → commit, limit-aware, upsert by title) & export (M05), duplicate site (M06), revision history with automatic + manual restore points and one-click restore (M07), style customiser — fonts, roundness, button shape (M11), owner self-service data export.
- **Design**: 8 templates (+ Elegant, Minimal, Magazine, Mosaic, Stadium) and 18 themes (+10); all themes are checked for WCAG AA contrast by the test suite.
- **Admin**: roles Super Admin / Support / Finance / Moderator with per-area permissions and role-filtered navigation, admin team management + self-service TOTP enrolment (A09), broadcasts by plan/category with dry-run (A10), platform analytics — funnel, churn, revenue trend, feature adoption by free/paid (A11), backups (`bin/backup.php`, on-demand, download) and per-user GDPR export (A15).

Schedule `php bin/backup.php` daily alongside the hourly `php bin/cron.php`.

## Phase 4 — Scale & Ecosystem (implemented)

- **Business tier**: custom domains with DNS verification (TXT `_bizpage.<host>` or CNAME), host-based routing, 301 from the BizPage link, and on-demand SSL through a Caddy edge (`docker compose --profile edge up`, `docker/Caddyfile`, ask endpoint `/internal/tls-ask`) (M12); staff accounts with Editor / Moderator / Viewer roles, email invitations, plan-limited seats, enforced on every API call (M08); agency table view across all sites (M13); safe embed block served on its own origin-less sandbox document (C34); multi-language pages with per-field translations, language switcher, hreflang and RTL (C32).
- **Discovery**: public directory by category, city and full-text search, with admin "featured" boost (G19); visitors can save businesses (`/saved`) and follow pages (double opt-in) (V02/V04); installable PWA with per-site manifest, generated icons and an offline-capable service worker (V05).
- **Marketing suite**: newsletters to followers with monthly quota, anti-spam check and unsubscribe; daily automatic offer/event digests (G09); weekly insights email (G13); UTM campaign builder with campaign analytics (G16); updates/blog with pinning and scheduling (C21); sponsors wall (C25); digital stamp card with a daily rotating staff PIN (C28); polls (C29); UPI / PayPal / Stripe payment links and gift cards (C33).
- **Platform**: help centre CMS + public `/help` with search and feedback, owner support tickets with priority for paid plans and an admin support desk (A13); abuse detection scoring scam phrases, phishing links, protected brands, review bursts and bulk sign-ups, auto-raising moderation reports (A14); responsive WebP `srcset` variants, optional CDN (`ASSET_CDN_URL`, `MEDIA_CDN_URL`), read-replica helper (`DB_READ_HOST`), monthly partitioning of `analytics_events` with automatic future partitions (performance).
- **Category packs v2**: Grocery store, Photographer / Freelancer / Real estate, and a new Temple / NGO / Community category.

> **Dev note (this machine):** processes started with `docker compose exec` are killed (exit 137) when they read files edited after the container started — container drift protection. Run `docker compose restart app` after editing before using exec (seed, tests, lint). The web server is unaffected.

## Phase 5 — Platform & AI (implemented)

- **Public API v1 (M15)** at `/v1/*` with Bearer keys (`bzk_…`, SHA-256 stored, scoped, revocable), read endpoints for site, hours, catalog, events and reviews, and `POST /v1/leads`. Business-tier feature `api_access`. Docs at `/docs/api`.
- **Webhooks (M15)**: HMAC-SHA256 signed deliveries (`BizPage-Signature`), retries with back-off, SSRF-guarded targets. Dispatch every minute with `php bin/dispatch-webhooks.php`.
- **Zapier / Make (M16)**: REST-hook subscribe/unsubscribe and sample payloads on top of the webhooks.
- **AI assistant (G17)**: drafts for About, catalog, offers, FAQ, review replies and translation. Offline `template` provider by default; `anthropic` provider when `AI_PROVIDER=anthropic` and `ANTHROPIC_API_KEY` is set. Credits metered per plan.
- **Social auto-post (G18)**: queues Facebook Page posts for new offers and events. `SOCIAL_DRIVER=log` (simulated, default) or `facebook_graph`. Tokens encrypted with AES-256-GCM keyed from `APP_KEY`.
- **A/B hero test (G14)**: cookie-less daily-salted bucketing, two-proportion z-test, automatic winner.
- **Visitor referrals (G11)**: unique share codes with per-code and per-site caps.
- **Web Push (V06)**: RFC 8291 / RFC 8292 implemented with OpenSSL only. Disabled unless `VAPID_*` keys are set.
- **Sponsored directory listings (G20)**: admin-approved, date-bounded, ranked first in directory search. Records amounts only; no payment.
- **Template marketplace (A12)**: designer submissions, admin review, publishing into the template picker. Revenue share is recorded as data; no payouts.
- **Orders-lite**: order requests with reference codes, owner status board and visitor tracking. No cart, no payments.
- **Payments**: Razorpay and PayPal hosted-checkout drivers (`PAYMENT_GATEWAY=razorpay|paypal`). Signature verification is fixture-tested; live accounts are untested.
- **Tax invoices**: owner tax profile snapshotted on each invoice; PDF shows net and tax.

Still open: Facebook/Apple/Microsoft social logins (need provider app credentials), Instagram posting, marketplace payouts, and the Phase 0–4 gaps listed in the cross-check (for example C26 Awards & Press and admin user deletion).

## Open questions assumed (PRD §14)
1. “Review Rating Like” → two features: Reviews & Ratings + Likes.
2. Visitor identity → anonymous (cookie token) + honeypot + rate limit; one review per visitor per site. Visitor Google sign-in is Phase 2 (V01).
3. Limits/prices → §4.9/§18 proposal values, editable in Admin → Plans.
5. Overrides at both user and site level (site wins).
6. “Powered by BizPage” badge shown on Free.
