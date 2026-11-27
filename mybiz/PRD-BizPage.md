# PRD: BizPage — Single-Page Business Website Builder (CMS-driven)

| | |
|---|---|
| Version | 0.2 (Draft — adds §15 Expanded Feature Catalogue, §16 Phase Plans, §17 Product Design, §18 Pricing, §19 Governance) |
| Date | 2026-11-10 |
| Stack | Vanilla PHP, vanilla JS, CSS, MySQL (no frameworks) |
| Public URL pattern | `https://bizpage.domain.com/{business-slug}` |

---

## 1. Overview

BizPage lets small businesses (restaurants, hotels, sports teams, general stores, flower shops, etc.) sign up with Google and, in minutes, publish a **single-page, shareable landing page** at `bizpage.domain.com/{slug}`. Owners manage all content through a built-in CMS. A platform **Super Admin** controls which features each business can use, and each feature is tagged **Free** or **Premium**, which drives a monetisation model.

### 1.1 Problem
Small businesses need an online presence (menu/catalog, hours, contact, offers, events) but lack budget or skills for a full website. Social pages are cluttered and not owned by the business.

### 1.2 Goals
1. Signup → live page in under 10 minutes.
2. One shareable link that works as a landing page (WhatsApp, Instagram bio, QR code, print).
3. Fully configurable: every feature can be switched on/off per business by Admin; every feature is Free or Premium.
4. One common base schema for all business types; categories and templates only change presentation and defaults.
5. Monetisation via Free/Premium plans with clear limits.

### 1.3 Non-goals (v1)
Multi-page sites, custom domains, e-commerce checkout/payments, online table/room booking engine, non-Google social login, native mobile apps. (Several are listed as future in §13.)

---

## 2. Users & Roles

| Role | Description | Auth |
|---|---|---|
| **Visitor** | Customer viewing a business page. May react/review/post to fanwall (if enabled). | Anonymous; Google login optional for reviews/fanwall (see §8.7) |
| **Business Owner (Client)** | Creates/manages one or more business sites. | Google login |
| **Super Admin** | Platform operator. Manages users, plans, features, templates, categories. | Custom email + password (+ optional 2FA); **no Google login** |
| *(Future)* Staff/Editor | Invited by owner with limited CMS rights | Google |

---

## 3. Key Concepts

- **Business Site** — one public page + its content. A user can own many.
- **Category (Business Type)** — dropdown at creation (Restaurant, Hotel, Sports Team, General Store, Flower Shop, …). Drives default features, default section order, and suggested content prompts. Admin-managed list.
- **Template** — layout of the single page (hero style, section arrangement, card styles). Multiple templates; owner can switch anytime without losing content.
- **Theme** — colour palette + font pairing, independent of the template. Multiple presets; Premium plans may allow custom colours.
- **Feature** — a pluggable section/module (Catalog, Gallery, Events…). Each has a key, name, tier (free/premium), limits, and on/off status.
- **Plan** — Free / Premium (extensible to more tiers). Maps features and limits.
- **Feature Override** — Admin-level per-business setting that overrides plan defaults (force-enable, force-disable, custom limit).

---

## 4. Functional Requirements

### 4.1 Authentication & Accounts
- **FR-A1** Signup/Login with **Google OAuth 2.0 only** for owners. Auth layer must be abstracted (`auth_identities` table with `provider`) so Facebook/Apple/etc. can be added later.
- **FR-A2** First Google login auto-creates the account (name, email, avatar). No password for owners.
- **FR-A3** Admin login at `/admin` with email + password (bcrypt/Argon2), CSRF protection, rate limiting/lockout, optional TOTP 2FA. Admin accounts created only via seed/CLI or by another admin.
- **FR-A4** Session management with secure, HttpOnly, SameSite cookies; logout; session expiry.
- **FR-A5** Owner can delete account (soft delete, 30-day grace, then purge). Account suspension by Admin.

### 4.2 Business Site Creation (Onboarding Wizard)
1. Enter business name → auto-generated **slug** (editable, live availability check).
2. Select **category** from dropdown.
3. Select **template** (with live preview).
4. Select **colour theme**.
5. Basic info: tagline, logo, cover image, description, contact basics.
6. Category-based **suggested features** pre-checked (only those allowed by plan/admin).
7. Publish → page live at `bizpage.domain.com/{slug}`.

Rules:
- **FR-B1** Slug: lowercase `a-z0-9-`, 3–40 chars, unique globally, reserved-word blocklist (`admin`, `login`, `api`, `plans`, `assets`, `www`, etc.).
- **FR-B2** Changing a slug keeps the old slug as a **301 redirect** for 90 days (limit: premium may change freely; free once per 30 days).
- **FR-B3** One user → many sites (limit by plan, e.g. Free: 1, Premium: 5).
- **FR-B4** Site status: Draft / Published / Unpublished / Suspended (by Admin). Draft preview accessible to owner via signed preview URL.

### 4.3 Owner CMS (Dashboard)
- **FR-C1** "My Sites" list with status, visits, quick actions (edit, view, share, QR, duplicate*, delete).
- **FR-C2** Per-site CMS with tabs: *General*, *Design* (template/theme/logo/cover), *Sections & Order*, one tab per enabled feature, *Analytics*, *Settings* (slug, SEO, social links, publish state).
- **FR-C3** **Drag-and-drop section reordering** and per-section visibility toggle (only for features enabled by Admin/plan).
- **FR-C4** Features not available on the current plan appear **locked with an upgrade prompt** (not hidden), showing what Premium unlocks.
- **FR-C5** Live preview pane (iframe) updating on save; mobile/desktop preview toggle.
- **FR-C6** Image upload with client-side resize/compress, server-side validation (type, size, dimensions), storage quota enforcement.
- **FR-C7** Autosave drafts; explicit "Publish changes"; basic revision history of last 10 saves (Premium).
- **FR-C8** Share tools: copy link, QR code download, WhatsApp/Facebook/X share buttons, "Add to Instagram bio" tip.

### 4.4 Public Single-Page Site (`/{slug}`)
- **FR-P1** Everything on **one scrolling page**: hero → enabled sections in owner-defined order → footer. Sticky top nav with anchor links (`#menu`, `#events`…) auto-built from enabled sections.
- **FR-P2** Mobile-first, responsive, fast (target LCP < 2.5 s on 4G, < 200 KB initial CSS/JS, lazy-loaded images).
- **FR-P3** SEO: server-rendered HTML (PHP), `<title>`, meta description, Open Graph/Twitter cards (for rich WhatsApp/Facebook previews), JSON-LD `LocalBusiness`/`Restaurant`/`Hotel`/etc. by category, `sitemap.xml`, `robots.txt`.
- **FR-P4** Floating action buttons: Call, WhatsApp, Directions (configurable).
- **FR-P5** "Powered by BizPage" footer badge on Free plan; removable on Premium.
- **FR-P6** Unpublished/suspended/non-existent slug → friendly 404/offline page.
- **FR-P7** Page caching (file/HTML cache invalidated on CMS save) to keep vanilla PHP fast.

### 4.5 Feature Modules (v1)

Each module = (a) DB tables / JSON config, (b) CMS editor, (c) public renderer, (d) limits. Tier defaults below are *recommendations*; Admin can change them (§4.7).

| # | Feature | Description | Suggested tier | Suggested limits (Free → Premium) |
|---|---|---|---|---|
| F1 | **About / Hero** | Logo, cover, tagline, description, social links | Free (core, can't be disabled) | — |
| F2 | **Contact Us** | Map embed (Google/OSM), phone, email, address, WhatsApp, "Get directions" | Free | 1 location → 5 locations |
| F3 | **Operating Hours** | Weekly hours, holiday/special-day overrides, "Open now / Closed" live badge (timezone-aware) | Free | Basic → special days/holidays |
| F4 | **Product / Service Catalog** | Categories, items, price, image, description, availability toggle, tags (veg, new, bestseller) | Free (limited) | 10 items → 500 items; categories 3 → unlimited |
| F5 | **Image Gallery** | Grid/lightbox, captions, albums | Free (limited) | 6 images → 100 images; albums Premium |
| F6 | **Events** | Live / Upcoming / Past events, banner, date-time, venue, link; **auto-expiry** and status derived from dates | Free (limited) | 3 active → unlimited; past events archive Premium |
| F7 | **Offers & Promotions** | Title, description, coupon code, validity window, auto-hide on expiry, countdown | Premium (1 free) | 1 → unlimited |
| F8 | **Reviews & Ratings** | Star rating, comment, owner reply, moderation, aggregate rating in SEO markup | Free (moderated) | Basic → advanced (photos, reply, export) |
| F9 | **Fanwall** | Visitors post short messages/photos; moderation queue; likes | Premium | — → 200 posts/mo |
| F10 | **Likes / Reactions** | Like button on page, products, gallery items, events | Free | — |
| F11 | **Custom Links / Buttons** | Link-in-bio style buttons (Menu PDF, Order on Zomato, Booking link) | Free | 3 → 20 |

> "Review Rating Like" in the raw requirement is interpreted as two modules: **Reviews & Ratings** (F8) and **Likes** (F10). Confirm (see §14).

### 4.6 Suggested Additional Features (to drive PR & revenue)

Prioritised using impact vs. effort. **P1** = include in v1.x quick wins, **P2** = v2, **P3** = later.

**Cross-category**
| Feature | Why it helps | Tier | Pri |
|---|---|---|---|
| **WhatsApp click-to-chat / order button** with pre-filled message | #1 conversion channel for small businesses in many markets | Free | P1 |
| **QR code generator & printable poster/table-tent** | Offline-to-online bridge; instant PR | Free (basic) / Premium (branded) | P1 |
| **Social links + Instagram/Facebook feed embed** | Reuses existing content | Premium | P2 |
| **Announcement banner / popup** (closed today, festival offer) | Time-sensitive promos | Free | P1 |
| **Lead capture / enquiry form** → email + CMS inbox | Turns visitors into leads | Premium (limited free: 20/mo) | P1 |
| **Newsletter / WhatsApp broadcast signup** | Builds owned audience for repeat revenue | Premium | P2 |
| **Analytics dashboard** (views, unique visitors, clicks on call/WhatsApp/directions, QR scans, source) | Shows ROI → justifies upgrade | Basic free / full Premium | P1 |
| **Multi-language** (EN + local language toggle) | Wider reach | Premium | P2 |
| **FAQ section** | Reduces repeated queries; SEO | Free | P2 |
| **Team / Staff profiles** | Trust | Free | P3 |
| **Testimonials highlight** (pin best reviews) | Social proof | Premium | P2 |
| **Referral / "Share & Save" coupon** | Viral growth | Premium | P3 |
| **Custom domain mapping** | Branding; strong upgrade driver | Premium | P3 |
| **Remove BizPage branding** | Classic upgrade driver | Premium | P1 |
| **Google Business Profile / Maps "Review us" deep link** | Boosts local SEO & reviews | Free | P1 |
| **SEO tools** (custom title/desc/OG image) | Discoverability | Premium | P1 |
| **Scheduled publish** of offers/events | Saves owner time | Premium | P2 |
| **Online payment link / UPI/PayPal button** | Revenue without full e-commerce | Premium | P2 |

**By business category**
| Category | High-value features |
|---|---|
| **Restaurant / Café / Bakery** | Menu with veg/non-veg/spice tags, **Today's special**, QR table menu, allergen info, Order links (Zomato/Swiggy/UberEats/WhatsApp), table reservation request form, happy-hour timer, delivery area & min order |
| **Hotel / Homestay** | Room types with photos & rates, amenities icons, **availability/enquiry form**, check-in/out times, nearby attractions, booking.com/Airbnb links, seasonal offers |
| **Sports Team / Club** | **Fixtures & results** (reuses Events with score), squad/player profiles, league table, sponsors wall (revenue for club), membership/join form, ticket link, match live badge, fanwall (core here) |
| **General / Grocery Store** | Catalog with **in-stock toggle**, weekly offers/flyer, "Order via WhatsApp" cart-less list, delivery slots, loyalty info |
| **Flower Shop** | Occasion-based catalog (Birthday, Wedding, Anniversary), **same-day delivery cut-off banner**, custom bouquet request form, festival (Valentine's, Mother's Day) offer scheduler |
| **Salon / Spa / Clinic** *(suggested new categories)* | Service list with duration/price, appointment request, team profiles, before/after gallery |
| **Gym / Coaching / School** | Class timetable, membership plans, trial-booking form, trainer profiles |
| **Real estate / Freelancer / Photographer** | Portfolio gallery, project showcase, enquiry form, testimonials |

Category config: each category stores `default_features`, `default_section_order`, `catalog_labels` (e.g., "Menu" vs "Products" vs "Rooms" vs "Fixtures"), `schema_org_type`, and starter placeholder text. **The underlying DB schema is identical** — categories only relabel and preconfigure.

### 4.7 Super Admin Panel
- **FR-S1** Dashboard: total users, sites, MAU, signups trend, premium count, storage used.
- **FR-S2** **Users**: search, view, suspend/unsuspend, change plan, impersonate (audit-logged, read-only optional), delete.
- **FR-S3** **Sites**: list/search, view, unpublish/suspend (with reason), force-edit, change owner.
- **FR-S4** **Feature Registry**: create/edit features (key, name, icon, description, default tier Free/Premium, default limits JSON, active globally Y/N, applicable categories).
- **FR-S5** **Per-user / per-site feature control**: toggle any feature ON/OFF for any user (all sites) or any specific site, override limits, set expiry date for the override (e.g., 30-day premium trial). Overrides take precedence over plan.
- **FR-S6** **Plans manager**: create/edit plans, price (monthly/yearly), included features, limits, trial days, visibility on Plans page. (Payment gateway in v1.1 — manual plan assignment in v1.)
- **FR-S7** **Categories, Templates, Themes** manager: CRUD, enable/disable, reorder, upload template assets, define theme tokens (CSS variables).
- **FR-S8** **Moderation queue**: reported reviews, fanwall posts, flagged sites.
- **FR-S9** Audit log of all admin actions. Admin roles (Super Admin / Support read-only) — P2.
- **FR-S10** Global settings: reserved slugs, upload limits, Google OAuth keys, SMTP, maintenance mode.

### 4.8 Feature Entitlement Resolution (core logic)

A feature is **available** for a site when evaluated in this order (first match wins):

1. Feature globally disabled by Admin → **OFF**
2. Site-level override exists (and not expired) → use override (ON/OFF + limits)
3. User-level override exists (and not expired) → use override
4. Plan includes feature → **ON** with plan limits
5. Otherwise → **LOCKED** (visible in CMS with upgrade CTA; hidden on public page)

Additionally the **owner** may toggle visibility of any *available* feature; hidden ≠ deleted (content is retained). Downgrade behaviour: content retained, public rendering trimmed to the new limits (e.g., first 10 catalog items shown), owner notified; nothing is destroyed.

### 4.9 Plans Page (`/plans`, public)
- **FR-PL1** Comparison table pulled **dynamically** from the Plans/Features DB (no hard-coded copy): rows = features, columns = plans, cells = ✓ / ✗ / limit value (e.g., "up to 10 items").
- **FR-PL2** Sections: headline, monthly/yearly toggle, plan cards with price & CTA, full feature matrix grouped by feature, **usage limits table** (sites, catalog items, gallery images, storage, events, offers, fanwall posts, reviews), FAQ, "Compare" highlight on Premium.
- **FR-PL3** In-CMS "Your plan & usage" widget with progress bars (e.g., 7/10 catalog items), upgrade CTA.
- **FR-PL4** Plain-language **limits to define in v1** (proposal — to be ratified by business):

| Item | Free | Premium |
|---|---|---|
| Business sites per account | 1 | 5 |
| Templates | 3 basic | All |
| Colour themes | 5 presets | All + custom colours |
| Catalog items | 10 | 500 |
| Gallery images | 6 | 100 |
| Active events | 3 | Unlimited |
| Offers | 1 | Unlimited |
| Storage | 50 MB | 2 GB |
| Reviews | Moderated, no owner reply export | Full |
| Fanwall | — | ✓ |
| Analytics | 7-day basic views | 12 months, click tracking |
| Remove BizPage branding | ✗ | ✓ |
| Custom SEO / OG image | ✗ | ✓ |
| Support | Community / email | Priority |

---

## 5. Data Model (high level, MySQL / InnoDB, utf8mb4)

**Principle:** one base schema; feature-specific content stored in dedicated generic tables keyed by `site_id`, with flexible attributes in JSON columns.

```
users(id, email UNIQUE, name, avatar_url, status, created_at, last_login_at, deleted_at)
auth_identities(id, user_id, provider ENUM('google',...), provider_uid, UNIQUE(provider,provider_uid))
admins(id, email UNIQUE, password_hash, role, totp_secret, status, last_login_at)

categories(id, key, name, schema_org_type, default_features JSON, default_order JSON, labels JSON, is_active, sort)
templates(id, key, name, preview_img, config JSON, tier, is_active)
themes(id, key, name, tokens JSON /*css vars*/, tier, is_active)

sites(id, user_id, category_id, template_id, theme_id, name, slug UNIQUE, tagline, description,
      logo_media_id, cover_media_id, status, seo JSON, social JSON, settings JSON,
      published_at, created_at, updated_at, deleted_at)
slug_history(id, site_id, old_slug UNIQUE, expires_at)

features(id, key UNIQUE, name, icon, description, default_tier ENUM('free','premium'),
         default_limits JSON, is_active, sort)
plans(id, key, name, price_monthly, price_yearly, trial_days, is_public, limits JSON, sort)
plan_features(plan_id, feature_id, is_included, limits JSON)
user_plans(id, user_id, plan_id, starts_at, ends_at, status, source ENUM('manual','payment','trial'))
feature_overrides(id, scope ENUM('user','site'), scope_id, feature_id, is_enabled, limits JSON,
                  expires_at, set_by_admin_id, note)
site_features(site_id, feature_id, is_visible, sort_order, config JSON)   -- owner's on/page-order

-- content tables (all carry site_id, sort_order, is_active, timestamps)
catalog_categories(id, site_id, name, sort)
catalog_items(id, site_id, category_id, title, description, price, currency, media_id, tags JSON, is_available)
gallery_items(id, site_id, album, media_id, caption)
events(id, site_id, title, description, banner_media_id, starts_at, ends_at, venue, link, expires_at, status_override)
offers(id, site_id, title, description, code, starts_at, ends_at, media_id)
opening_hours(id, site_id, weekday, opens, closes, is_closed) + special_days(...)
locations(id, site_id, label, address, lat, lng, phone, email, whatsapp)
reviews(id, site_id, visitor_id, rating, comment, status, owner_reply, created_at)
fanwall_posts(id, site_id, visitor_id, body, media_id, status, created_at)
reactions(id, site_id, target_type, target_id, visitor_id, type)
links(id, site_id, label, url, icon)

media(id, user_id, site_id, path, mime, size, w, h, created_at)
visitors(id, provider, provider_uid/anon_token, display_name)        -- for reviews/fanwall
analytics_events(id, site_id, type, meta JSON, ip_hash, ua_hash, created_at)  -- partition by month
audit_log(id, actor_type, actor_id, action, entity, entity_id, diff JSON, ip, created_at)
```

Indexes: `sites.slug`, `(site_id, sort_order)` on content tables, `events(site_id, ends_at)`, `analytics_events(site_id, created_at)`.

**Event expiry logic:** status computed at read time — `Live` (now between start & end), `Upcoming` (start > now), `Past` (end < now). Past events auto-hide after `expires_at` (default end + N days; Free: hide immediately, Premium: archive).

---

## 6. Architecture & Technical Approach

- **Routing:** single `index.php` front controller via `.htaccess`/nginx rewrite. `/{slug}` → public renderer; `/dashboard/*` owner CMS; `/admin/*` admin; `/api/*` JSON endpoints for CMS AJAX; `/plans`, `/login`, `/auth/google/callback`.
- **Folder layout:** `/public` (web root), `/app/{Controllers,Models,Services,Views}`, `/app/Features/{catalog,gallery,events,…}` (each feature a self-contained folder with `admin.php`, `render.php`, `schema.sql`, `feature.json`) — enables adding features without touching core.
- **Rendering:** server-side PHP templates; templates are PHP partial sets + one CSS file driven by **CSS custom properties** from the theme (colour/font tokens).
- **JS:** ES modules, no framework; `fetch` for CMS APIs; Sortable-style drag-drop implemented in vanilla JS.
- **DB access:** PDO with prepared statements only; simple migration runner (`/migrations/NNN_name.sql`).
- **Google OAuth:** Authorization Code flow with PKCE/state; verify ID token server-side.
- **Uploads:** stored outside web root or in `/uploads` with randomised names; image re-encoding with GD/Imagick (strip EXIF); served via CDN-friendly paths; optional WebP.
- **Caching:** rendered page cached to disk per slug; invalidated on any CMS save; HTTP `ETag/Cache-Control`.
- **Cron jobs:** expire offers/events, purge deleted accounts, expire feature overrides/plans, aggregate analytics, send expiry reminder emails.
- **Hosting:** PHP 8.2+, MySQL 8, HTTPS enforced, wildcard not needed (path-based slug).
- **Email:** SMTP (transactional: welcome, plan expiry, moderation alerts).

---

## 7. Non-Functional Requirements

| Area | Requirement |
|---|---|
| Performance | Public page TTFB < 300 ms (cached), LCP < 2.5 s mobile; CMS actions < 1 s |
| Scalability | 10k sites / 100k daily page views on a single modest server; analytics writes batched |
| Security | OWASP Top 10: prepared statements, output escaping, CSRF tokens, secure headers (CSP, HSTS, X-Frame-Options), upload validation, rate limiting (login, reviews, fanwall, enquiry), bot protection (honeypot/reCAPTCHA-lite), password hashing for admins, secrets in env |
| Privacy | Hash IPs for analytics; privacy policy & cookie notice; GDPR-style export/delete of owner and visitor data |
| Accessibility | WCAG 2.1 AA: contrast checks enforced on themes, keyboard navigation, alt text fields |
| Browser support | Last 2 versions of Chrome, Safari, Firefox, Edge; iOS Safari & Android Chrome |
| Availability | 99.5%; daily DB backups + weekly offsite; restore tested |
| Observability | Error log, admin audit log, uptime check |
| i18n-ready | All UI strings in language files (even if v1 is English only) |
| Content safety | Report-abuse link on public pages; profanity filter on reviews/fanwall; Admin takedown |

---

## 8. Detailed Behaviours & Edge Cases

1. **Slug collision / squatting:** inactive Free sites (no login 12 months) may be reclaimed after notice.
2. **Feature disabled by Admin while in use:** section disappears from public page immediately; content retained.
3. **Premium expiry:** 7-day grace with banner, then downgrade rules (§4.8). Never delete data.
4. **Template switch:** all templates must render all features (graceful fallback); no content loss.
5. **Empty sections:** a feature enabled but with no content is **not rendered** publicly.
6. **Time zones:** each site has a time zone; open/closed badge and event status computed in site TZ.
7. **Currency:** per-site currency + symbol position; no calculations/checkout in v1.
8. **Visitor identity for reviews/fanwall:** v1 → Google sign-in for visitors *or* name + email-less anonymous with captcha (decision needed, see §14). One review per visitor per site; owner can reply but not delete (only report).
9. **Concurrency:** last-write-wins with "updated by another session" warning on stale save.
10. **Scheduled content:** offers/events honour `starts_at`/`ends_at` via query filters, not only cron.

---

## 9. Key User Flows

**Owner:** Land on home → "Sign in with Google" → wizard (name, category, template, theme) → add content → Preview → Publish → Share link/QR → view analytics → hit limit → see locked feature → /plans → upgrade (manual/admin or payment in v1.1).

**Admin:** Login → Users → open user → Features tab → toggle "Fanwall" ON for 30 days (override, with note) → audit log entry → owner sees feature unlocked with "Trial until …" label.

**Visitor:** Opens shared link → scans sections via sticky nav → taps Call/WhatsApp/Directions → leaves a review.

---

## 10. Analytics & Success Metrics

| Metric | Target (first 6 months) |
|---|---|
| Signup → published site conversion | ≥ 60% |
| Time to first publish | < 10 min median |
| Sites with ≥ 3 features used | ≥ 50% |
| Free → Premium conversion | ≥ 4–6% |
| 30-day owner retention (edited at least once) | ≥ 40% |
| Public page LCP (mobile p75) | < 2.5 s |
| Avg. click-to-action rate (call/WhatsApp/directions) | ≥ 8% of visits |

---

## 11. Release Plan (summary only — superseded by the detailed phase plans in §16)

| Phase | Scope |
|---|---|
| **MVP (v1.0)** | Google login, admin login, wizard, categories, 3 templates, 6 themes, features F1–F6, F10–F11, reviews (basic), owner CMS, admin panel with user/site/feature/plan/override management, plans page, public SEO page, QR + share, basic analytics, manual plan assignment |
| **v1.1** | Offers (F7), Fanwall (F9), lead/enquiry form, WhatsApp button, announcement banner, payment gateway integration, email notifications |
| **v1.2** | Full analytics, SEO tools, remove-branding, category-specific modules (menu tags, room types, fixtures & results) |
| **v2.0** | Custom domains, multi-language, staff roles, scheduled publish, newsletter, feed embeds, more social logins |

---

## 12. Acceptance Criteria (samples)

- Given a new Google user, when they complete the wizard, then `bizpage.domain.com/{slug}` returns 200 with the chosen template/theme and OG tags.
- Given Admin disables "Events" for User X, when X opens any site CMS, then the Events tab shows locked/disabled and the public page of every X site hides Events within 1 minute.
- Given a Free site with 10 catalog items, when the owner adds an 11th, then the CMS blocks with a limit message and upgrade CTA; no item is created.
- Given an event with `ends_at` in the past, then it is shown under "Past" (Premium) or hidden (Free) with no cron dependency.
- Given an Admin sets a Premium override with `expires_at` = tomorrow, then after expiry the feature reverts to plan default automatically.
- Given a reserved slug, then creation is rejected with a clear message.
- Given the `/plans` page, then every value shown matches the current DB plan/limit configuration.
- Admin login rejects Google login; owner login rejects password login.

---

## 13. Risks & Assumptions

| Risk / Assumption | Mitigation |
|---|---|
| Vanilla PHP/JS increases build time and risk of inconsistencies | Strict folder conventions, small internal helper library (router, validator, DB wrapper), code reviews, migrations |
| Single shared slug namespace → squatting / impersonation | Reserved list, report-abuse, admin takedown, brand-name checks |
| Spam in reviews/fanwall | Captcha, rate limits, moderation queue, profanity filter |
| Image storage cost growth | Quotas, compression, WebP, CDN, purge on delete |
| Google OAuth dependency | Abstracted identity table; admin email/password fallback only for admins |
| Subdomain `bizpage.domain.com` + path slug is single-host | Keep stateless; easy CDN fronting |
| Assumption: payments not required in v1 | Plan assignment is manual by Admin; gateway in v1.1 |

---

## 14. Open Questions (need business input)

1. "Review Rating Like" — confirm: Reviews + Ratings **and** Likes as two features?
2. Visitor identity for reviews/fanwall: Google login required, or anonymous with captcha?
3. Final Free vs. Premium limits (§4.9 table is a proposal) and pricing/currency/markets.
4. Payment gateway & region (Razorpay/Stripe/PayPal)? Needed for v1.1 planning.
5. Should admin overrides be allowed at **site** level as well as **user** level (this PRD assumes both)?
6. Is the "Powered by BizPage" badge acceptable on Free sites?
7. Initial list of categories, templates (count/design source) and themes to ship.
8. Does the owner get a public "business directory" page listing all BizPages (for discovery/SEO)? Not in scope currently.
9. Data retention and legal pages (T&C, Privacy) owners—who drafts?
10. Is a Hindi/regional language UI required at launch?

---

# PART II — Expanded Product Plan (v0.2)

## 15. Expanded Feature Catalogue

Master list of every feature across the product. **ID** is stable and used as the `features.key` basis. **Tier:** F = Free, P = Premium, B = Business (top tier, see §18), Core = always on. **Ph** = release phase (§16). Every feature is toggleable by Admin per user/site (§4.7–4.8).

### 15.1 Page Content Modules (public single page)

| ID | Feature | What it does | Tier | Ph |
|---|---|---|---|---|
| C01 | Hero & About | Logo, cover (image/video Premium), tagline, story, "Established" year, certifications | Core | 1 |
| C02 | Contact & Locations | Map, phone, email, WhatsApp, multi-branch | F (1 loc) / P | 1 |
| C03 | Operating Hours | Weekly + holiday hours, live Open/Closed badge, "closes in 30 min" | F | 1 |
| C04 | Catalog (Menu/Products/Rooms/Services) | Categories, items, price, variants, tags, stock toggle, labels per category | F (limit) / P | 1 |
| C05 | Image Gallery | Grid, lightbox, albums, captions | F (limit) / P | 1 |
| C06 | Events | Live / Upcoming / Past, auto-expiry, RSVP count, add-to-calendar (.ics) | F (limit) / P | 1 |
| C07 | Reviews & Ratings | Star rating, moderation, owner reply, aggregate in SEO markup | F / P | 1 |
| C08 | Likes & Reactions | Like page, items, events, gallery | F | 1 |
| C09 | Custom Links | Link-in-bio style buttons | F (3) / P | 1 |
| C10 | Social Links & Share | Social icons, share buttons, QR | F | 1 |
| C11 | Offers & Coupons | Validity window, code, countdown, auto-hide, "claim" counter | F (1) / P | 2 |
| C12 | Fanwall | Visitor posts/photos, moderation, pin, likes | P | 2 |
| C13 | Announcement Banner / Popup | Closed today, festival message, scheduled | F | 2 |
| C14 | Enquiry / Lead Form | Custom fields, email + CMS inbox, spam protection | F (20/mo) / P | 2 |
| C15 | WhatsApp Click-to-Chat / Order | Pre-filled message, per-item "Order on WhatsApp" | F | 2 |
| C16 | FAQ | Accordion; FAQ schema for SEO | F | 2 |
| C17 | Testimonials Highlight | Pin best reviews, carousel | P | 3 |
| C18 | Team / Staff / Player Profiles | Photo, role, bio, socials | F (5) / P | 3 |
| C19 | Video Section | YouTube/Vimeo embed, uploaded promo video | P | 3 |
| C20 | Social Feed Embed | Instagram/Facebook/YouTube latest posts | P | 3 |
| C21 | Blog / News / Updates | Short posts, pinned update | P | 4 |
| C22 | Downloads | Menu PDF, brochure, price list | F (1) / P | 3 |
| C23 | Reservation / Appointment Request | Date, time, party size/service; owner confirm/decline; email/WhatsApp notify | P | 3 |
| C24 | Pricing / Membership Plans | Plan cards (gyms, clubs, coaching) | P | 3 |
| C25 | Sponsors / Partners Wall | Logos with links (sports clubs monetise this) | P | 4 |
| C26 | Awards & Press | Media mentions, badges | F | 4 |
| C27 | Delivery Info | Areas, fees, min order, cut-off time banner | F | 3 |
| C28 | Loyalty / Stamp Card Info | Visible reward rules; digital stamp card (Ph4) | P | 4 |
| C29 | Poll / Quick Vote | Fan/customer poll (sports, restaurants "pick next dish") | P | 4 |
| C30 | Countdown / Launch Timer | Grand opening, sale, match day | F | 3 |
| C31 | Live Status Badge | "Match LIVE", "Fresh batch ready", "Rooms available tonight" — owner flips with 1 tap | P | 3 |
| C32 | Multi-language Toggle | Per-field translations, language switch on page | P | 4 |
| C33 | Gift Cards / Payment Links | UPI/PayPal/Stripe link button; later gift cards | P | 4 |
| C34 | Custom HTML/Embed Block | Safe sandboxed embed (booking widget, Calendly) | B | 4 |

### 15.2 Category-Specific Modules (same base schema, specialised labels/fields via `config JSON`)

| Category | Modules |
|---|---|
| Restaurant / Café / Bakery | Veg/Non-veg/Jain/spice tags, allergens, "Today's Special", chef's pick, happy-hour timer, combo builder, QR table menu (per-table codes), kitchen-closed notice, delivery-app buttons (Zomato/Swiggy/UberEats), table reservation |
| Hotel / Homestay / Resort | Room types with photos/rates/amenities, seasonal rate display, availability enquiry (date range), check-in/out info, nearby attractions, house rules, OTA links (Booking/Airbnb), airport pickup request |
| Sports Team / Club | Fixtures & results (score, venue, status), live match badge, squad & player profiles with stats, league table, season archive, membership/join form, ticket link, sponsors wall, fanwall, polls, match-day countdown, merchandise catalog |
| General / Grocery Store | In-stock toggle, weekly flyer/offers, product search & filter (client-side), "WhatsApp my list" order, delivery slots, loyalty info |
| Flower Shop | Occasion catalog (Birthday, Wedding, Anniversary…), same-day cut-off banner, custom-bouquet request, festival offer scheduler (Valentine's, Mother's Day), add-ons (card, chocolates) |
| Salon / Spa / Clinic | Service list (duration, price), appointment request, staff profiles, before/after gallery, packages, health-safety badges |
| Gym / Yoga / Coaching / School | Class timetable, membership plans, trial-booking form, trainer profiles, batch start dates, results/achievements |
| Photographer / Freelancer / Real Estate | Portfolio with categories, project case studies, packages/pricing, enquiry form, testimonials, property listings (price, area, status) |
| Temple / NGO / Community | Donation link, event calendar, volunteer sign-up, impact counters, announcements |

### 15.3 Growth, Marketing & Revenue Tools (for owners)

| ID | Feature | Value for owner / PR | Tier | Ph |
|---|---|---|---|---|
| G01 | Printable QR Kit | Poster, table tent, sticker, business-card templates (PDF) with logo | F (basic) / P (branded) | 2 |
| G02 | Share Cards Generator | Auto-made Instagram/WhatsApp-status images for offers/events/menu items | P | 3 |
| G03 | Basic Analytics | Views, unique visitors, device, referrer | F (7 days) | 1 |
| G04 | Advanced Analytics | Click tracking (call/WhatsApp/directions/links), QR scan source, top items, hourly heatmap, 12-month history, CSV export | P | 3 |
| G05 | SEO Toolkit | Custom title/description/OG image, structured data preview, SEO score checklist, auto sitemap | P | 3 |
| G06 | Google Business Profile Helper | "Review us on Google" deep link, checklist to sync hours/photos | F | 2 |
| G07 | Review Request Tool | Shareable link/QR + WhatsApp template asking happy customers for reviews | F | 2 |
| G08 | Lead Inbox / Mini-CRM | All enquiries, reservations, signups in one list; status, notes, export; reply by email/WhatsApp | P | 3 |
| G09 | Newsletter / Broadcast | Collect emails/phones; send simple email campaigns (quota-based) | P | 4 |
| G10 | Scheduled Publishing | Schedule offers, events, banner, section visibility | P | 3 |
| G11 | Referral Programme (visitor→visitor) | "Share & get ₹/$ off" unique codes, tracked | B | 5 |
| G12 | Owner Referral Programme | Owners earn Premium days for inviting other businesses (platform growth) | F | 3 |
| G13 | Smart Insights | Weekly email: "Your page got 320 views, 41 calls; add 3 more photos to rank higher" | P | 4 |
| G14 | A/B Test Hero | Two headlines/images, auto-pick winner | B | 5 |
| G15 | Pixel / Tag Integration | Meta Pixel, GA4, Google Tag Manager IDs | P | 3 |
| G16 | UTM Link Builder | Trackable links for campaigns | P | 4 |
| G17 | AI Content Assistant | Generate description, menu blurbs, offer text, FAQ, replies to reviews (opt-in) | P (credits) | 5 |
| G18 | Social Auto-Post | Post new offer/event to Facebook/Instagram page | B | 5 |
| G19 | Business Directory & Discovery | Public searchable directory of BizPages by category/city (platform SEO + free traffic for owners; "Featured" slot as paid upsell) | F / paid boost | 4 |
| G20 | Local Promotion Marketplace | Sponsored placement in directory, seasonal campaigns | B | 5 |

### 15.4 Visitor Engagement

| ID | Feature | Tier | Ph |
|---|---|---|---|
| V01 | Visitor Google sign-in (for reviews/fanwall/RSVP) | F | 2 |
| V02 | Save/Favourite business (visitor account, "My Saved BizPages") | F | 4 |
| V03 | Add-to-Calendar for events | F | 2 |
| V04 | Follow business — get event/offer alerts via email/WhatsApp opt-in | P | 4 |
| V05 | PWA — "Add to Home Screen", offline view of menu/hours | P | 4 |
| V06 | Web Push notifications for offers/matches | B | 5 |
| V07 | Dark mode / reduced-motion respect | Core | 2 |
| V08 | Report abuse / report listing | Core | 1 |

### 15.5 Owner CMS Productivity

| ID | Feature | Tier | Ph |
|---|---|---|---|
| M01 | Onboarding wizard with category-based starter content | Core | 1 |
| M02 | Live preview (mobile/desktop) | Core | 1 |
| M03 | Drag-drop section ordering, show/hide | Core | 1 |
| M04 | Media library with compress & crop | Core | 1 |
| M05 | Bulk import/export catalog via CSV | P | 3 |
| M06 | Duplicate site / clone template content | P | 3 |
| M07 | Revision history & restore | P | 3 |
| M08 | Staff accounts with roles (Editor / Moderator / Viewer) | B | 4 |
| M09 | Notification centre (new review, lead, reservation; email + in-app) | F | 2 |
| M10 | Setup checklist with completion score ("Your page is 70% complete") | Core | 1 |
| M11 | Custom CSS tweaks (colour pickers, font choice, button shape) | P | 3 |
| M12 | Custom domain + SSL auto-provision | B | 4 |
| M13 | Multi-site switcher & agency view (manage many clients) | B | 4 |
| M14 | White-label / remove branding | P | 3 |
| M15 | Public API & webhooks (new lead, new review) | B | 5 |
| M16 | Zapier/Make integration | B | 5 |

### 15.6 Admin & Platform Operations

| ID | Feature | Ph |
|---|---|---|
| A01 | Feature registry + per-user/per-site overrides with expiry | 1 |
| A02 | Plan, limits, and Plans-page manager | 1 |
| A03 | Category / template / theme managers | 1 |
| A04 | User & site management, suspend, impersonate (audited) | 1 |
| A05 | Audit log | 1 |
| A06 | Moderation queue (reviews, fanwall, reports, flagged sites) | 2 |
| A07 | Coupon codes / promo trials for plans (e.g. LAUNCH30) | 2 |
| A08 | Billing admin: invoices, refunds, failed payments, dunning | 2 |
| A09 | Admin roles (Super Admin, Support, Finance, Moderator) | 3 |
| A10 | Announcements to all owners (in-app/email) | 3 |
| A11 | Platform analytics: funnel, churn, MRR, feature adoption heatmap | 3 |
| A12 | Template marketplace / designer upload + approval | 5 |
| A13 | Support ticketing + help-centre CMS | 4 |
| A14 | Abuse detection (duplicate/scam sites, banned words, rate anomalies) | 4 |
| A15 | Data export/import tooling, backup status dashboard | 3 |
| A16 | Feature flags / staged rollout (beta features to selected users) | 2 |

---

## 16. Complete Phase Plans

**Assumptions for estimates:** team of 1 PM/BA, 1 UI/UX designer, 2 full-stack PHP/JS developers, 1 QA (part-time devops). Durations are calendar weeks, and include QA. Re-baseline after Phase 0.

### Roadmap at a glance

| Phase | Name | Duration | Cumulative | Theme |
|---|---|---|---|---|
| 0 | Discovery & Foundations | 3 wks | wk 3 | Decide, design, set up |
| 1 | MVP — Launch | 10 wks | wk 13 | Signup → publish → manage |
| 2 | Monetise & Engage | 8 wks | wk 21 | Payments, engagement, leads |
| 3 | Growth & Pro Tools | 10 wks | wk 31 | Analytics, SEO, category modules |
| 4 | Scale & Ecosystem | 12 wks | wk 43 | Domains, teams, discovery, PWA |
| 5 | Platform & AI | 12+ wks | wk 55+ | API, AI, marketplace, automation |

---

### Phase 0 — Discovery & Foundations (3 weeks)
**Goal:** remove ambiguity, lock design system and tech skeleton.

**Scope**
- Resolve §14 open questions; confirm categories, plan limits, pricing, markets.
- Competitive scan (Linktree, Bio.site, Wix, Google Business sites, Zomato pages) → positioning.
- Information architecture, wireframes: wizard, CMS, public page (3 templates), Plans page, Admin.
- Design system: tokens (colour/typography/spacing), components, 6 theme palettes, WCAG contrast checks.
- Tech skeleton: repo, folder conventions (§6), router, PDO wrapper, migration runner, config/env, error handling, logging, CSRF/session helpers, CI lint/test (PHPUnit-lite + JS smoke tests), staging server, Google OAuth project.
- Final DB schema v1 and ERD; seed data for categories/features/plans.
- Legal: T&C, Privacy Policy, Content policy drafts.

**Deliverables:** signed-off PRD v1.0, clickable prototype, ERD + migrations 001–020, staging environment, backlog with estimates.
**Exit criteria:** stakeholders approve scope & limits; staging deploy pipeline works; "hello world" Google login on staging.

---

### Phase 1 — MVP Launch (10 weeks)
**Goal:** an owner can sign up, build and publish a shareable single-page site; admin can control features and plans.

**Sprint plan (2-week sprints)**
| Sprint | Focus | Output |
|---|---|---|
| S1 | Auth & core data | Google login (owner), admin login (+2FA), sessions, users, roles, categories/templates/themes tables, admin CRUD for categories/themes |
| S2 | Site creation & CMS shell | Wizard, slug engine (validation, reserved, redirects), My Sites list, CMS layout, General & Design tabs, media upload/library |
| S3 | Feature framework + first modules | Feature registry, entitlement engine (§4.8), plan/limit enforcement helper, C01–C03, C09, C10, section reorder/visibility, live preview |
| S4 | Content modules | C04 Catalog, C05 Gallery, C06 Events (expiry logic), C07 Reviews (basic moderation), C08 Likes |
| S5 | Public rendering, admin & polish | 3 templates × 6 themes, SEO/OG/JSON-LD, caching, `/plans` page, admin: users/sites/features/overrides/plans, basic analytics (G03), setup checklist (M10), QR/share, hardening, UAT |

**In scope features:** C01–C10, G03, M01–M04, M10, V08, A01–A05, Plans page, manual plan assignment, email (welcome).
**Out of scope:** payments, offers, fanwall, leads, custom domains.

**Deliverables:** production launch at `bizpage.domain.com`, admin guide, owner help page, backup & monitoring, pen-test checklist passed.
**Exit criteria / KPIs:** all P0 acceptance criteria pass; 20 pilot businesses onboarded across ≥4 categories; median time-to-publish < 10 min; LCP < 2.5 s on mid-range Android; zero critical/high security findings.
**Key risks:** scope creep in templates (mitigation: freeze at 3), entitlement bugs (mitigation: unit-test matrix of plan × override × expiry).

---

### Phase 2 — Monetise & Engage (8 weeks)
**Goal:** start revenue and increase visitor interaction.

**Scope**
- **Payments:** gateway integration (Stripe/Razorpay/PayPal per region), monthly/yearly plans, trial, upgrade/downgrade proration, invoices (PDF), failed-payment dunning, webhooks, grace period (A07, A08).
- **Engagement modules:** C11 Offers, C12 Fanwall, C13 Announcement banner, C14 Lead form, C15 WhatsApp order, C16 FAQ, V01 visitor Google login, V03 add-to-calendar.
- **Growth basics:** G01 QR kit, G06 Google review link, G07 review-request tool.
- **Owner productivity:** M09 notification centre + email notifications; transactional email templates.
- **Admin:** A06 moderation queue, A07 coupon/trial codes, A16 feature flags.
- Moderation tooling: profanity filter, rate limits, captcha on public forms.

**Deliverables:** live checkout, billing portal, receipts, moderation queue, updated Plans page with real prices.
**Exit criteria / KPIs:** ≥ 3% of active owners convert to Premium within 60 days of Ph2 launch; payment success rate ≥ 95%; <1% duplicate/fraudulent signups; support tickets/owner < 0.3.
**Risks:** payment compliance (use hosted checkout, never store card data); spam abuse (captcha + moderation).

---

### Phase 3 — Growth & Pro Tools (10 weeks)
**Goal:** prove ROI to owners (analytics, leads) and deepen category fit.

**Scope**
- **Insight & marketing:** G04 advanced analytics, G05 SEO toolkit, G10 scheduled publishing, G15 pixel/GA4/GTM, G02 share-card generator, G12 owner referral programme.
- **Leads & bookings:** C23 reservation/appointment request, G08 lead inbox/mini-CRM, C27 delivery info, C24 membership plans.
- **Content modules:** C17–C20, C22, C30, C31 live status, C18 team profiles.
- **Category packs v1:** Restaurant, Hotel, Sports, Flower, Salon, Gym (specialised labels, fields, starter content, default section order, schema.org types).
- **CMS:** M05 CSV import, M06 duplicate site, M07 revisions, M11 style customiser, M14 remove branding.
- **Admin:** A09 admin roles, A10 broadcasts, A11 platform analytics, A15 backup/export tooling.
- **Templates:** +5 templates (total 8), +10 themes.

**Exit criteria / KPIs:** Premium conversion ≥ 5%; ≥ 50% of paid sites use ≥ 3 premium features; owner 30-day retention ≥ 40%; avg. call/WhatsApp/directions click rate ≥ 8%.

---

### Phase 4 — Scale & Ecosystem (12 weeks)
**Goal:** professional/agency use, discovery traffic, retention.

**Scope**
- **Business tier:** M12 custom domains with auto-SSL, M08 staff roles, M13 agency multi-site switcher, C34 safe embed block, C32 multi-language.
- **Discovery:** G19 public directory (category, city, search, featured listing), V02 save/follow, V04 follow alerts, V05 PWA.
- **Marketing suite:** G09 newsletter/broadcast, G13 weekly smart insights email, G16 UTM builder, C21 blog/updates, C25 sponsors wall, C28 stamp-card, C29 polls, C33 payment links/gift cards.
- **Platform:** A13 support/help-centre, A14 abuse detection, performance work (CDN, image pipeline to WebP/AVIF, DB partitioning for analytics, read replica if needed).
- Category packs v2: Grocery, Photographer/Real-estate, NGO/Temple.

**Exit criteria / KPIs:** 10% of Premium on Business tier or add-ons; directory contributes ≥ 15% of new visitor traffic; platform uptime ≥ 99.9%; p95 TTFB < 300 ms at 100k daily page views.

---

### Phase 5 — Platform & AI (12+ weeks, iterative)
**Goal:** differentiate with automation, openness and marketplaces.

**Scope**
- M15 public REST API + webhooks, M16 Zapier/Make connectors, developer docs.
- G17 AI content assistant (descriptions, menus, FAQs, review replies, translations) with credit metering.
- G18 social auto-post, G14 A/B testing, G11 visitor referral, V06 web push, G20 sponsored placement/local campaigns.
- A12 template marketplace (designer onboarding, revenue share, review workflow).
- Native-feel enhancements: app-like owner dashboard PWA with push for leads/reservations.
- Inventory/orders-lite (cart-less order requests with status tracking) — evaluate vs. full e-commerce.
- Regional expansion: more languages, currencies, tax/invoice formats, local payment methods, additional social logins (Facebook, Apple, Microsoft).

**Exit criteria:** ≥ 15% of owners use ≥ 1 automation/AI feature; marketplace has ≥ 20 approved templates; API usage by ≥ 50 integrations.

---

### Cross-phase tracks (continuous)
| Track | Activities |
|---|---|
| QA & Release | Test plan per sprint, regression suite, UAT before each phase, canary release with feature flags |
| Security | Threat model per phase, dependency/OS patching, annual pen-test, bug bounty (Ph4+) |
| DevOps | CI/CD, IaC, backups & restore drills, uptime & error alerts, cost monitoring |
| Support & Community | Help centre, onboarding emails, in-app tours, feedback widget, NPS (Ph2+) |
| Data & Experimentation | Event taxonomy, funnel dashboards, monthly KPI review |
| Documentation | Admin guide, owner guide, API docs, runbooks |

---

## 17. Product Design (Feature-Rich Application)

### 17.1 Design Principles
1. **One link, one page, zero friction** — the public page is the product; load fast, convert fast.
2. **Everything is a feature module** — core stays tiny; modules plug into registry, entitlement and CMS automatically.
3. **Same schema, different language** — categories change labels, defaults and starter content, never the database.
4. **Show, don't hide, premium** — locked features are visible with clear value and one-click upgrade path.
5. **Never destroy data** — downgrades and disables hide content; they never delete.
6. **Mobile first** — 90%+ of visitors and many owners use phones; CMS must be fully usable on mobile.

### 17.2 System Modules Map
```
┌──────────────────────── Public Site (/{slug}) ────────────────────────┐
│ Renderer │ Templates │ Themes │ SEO │ Cache │ Analytics tracker │ PWA │
└───────────────────────────────┬────────────────────────────────────────┘
                                │ reads
┌───────────────── Core Services (PHP) ──────────────────────────────────┐
│ Auth │ Entitlements │ Feature Registry │ Plans/Billing │ Media │       │
│ Notifications │ Moderation │ Scheduler/Cron │ Audit │ Search │ API    │
└───────┬───────────────────────┬───────────────────────┬────────────────┘
        │                       │                       │
┌───────┴──────┐        ┌───────┴────────┐      ┌───────┴─────────┐
│ Owner CMS    │        │ Super Admin    │      │ Visitor features │
│ (Dashboard)  │        │ Panel          │      │ (review, RSVP…)  │
└──────────────┘        └────────────────┘      └──────────────────┘
                                │
                        MySQL  +  File/Object storage  +  SMTP  +  Payment gateway
```

### 17.3 Screen Inventory

**Public marketing site:** Home (value prop, category showcases, live demos), Plans, Directory (Ph4), Help/FAQ, T&C/Privacy, Login.
**Owner app:** Dashboard (sites, health score, notifications) · Site editor (General, Design, Sections, each feature, Analytics, Leads, Reviews, Settings) · Plan & Billing · Profile · Help.
**Admin app:** Dashboard · Users · Sites · Feature Registry · Overrides · Plans & Coupons · Categories · Templates · Themes · Moderation · Billing · Support · Settings · Audit log · Reports.
**Public business page:** sticky nav + section stack + floating actions (Call/WhatsApp/Directions) + share sheet.

### 17.4 Template & Theme System
- Template = layout set (hero variants, card/list/grid renderers, nav style, section spacing). Theme = tokens (primary, accent, background, text, radius, font pair).
- Launch: 3 templates (Classic, Modern, Bold) → 8 by Ph3. Initial themes: Ocean, Sunset, Forest, Royal, Mono, Rose + dark variants.
- Category-aware **template recommendations** (e.g., Bold for sports teams, Elegant for flower shops/hotels).
- Auto-contrast check prevents unreadable custom colours.

### 17.5 Configurability Matrix (what Admin can toggle)
| Level | Control |
|---|---|
| Global | Enable/disable feature, template, theme, category, plan; default tier; default limits |
| Category | Which features/sections are default, allowed, or hidden |
| Plan | Included features, per-feature limits, storage, sites count |
| User | Feature on/off, limit overrides, plan override, expiry |
| Site | Feature on/off, limit overrides, status |
| Owner (self) | Show/hide + order of *available* features, content, theme, template |

### 17.6 Notification Matrix
| Event | In-app | Email | WhatsApp/Push (later) |
|---|---|---|---|
| New review / fanwall post pending | ✓ | ✓ | — |
| New lead / reservation | ✓ | ✓ | ✓ |
| Event/offer about to expire | ✓ | ✓ | — |
| Plan expiring / payment failed | ✓ | ✓ | — |
| Weekly insights | — | ✓ | — |
| Moderation action by admin | ✓ | ✓ | — |

### 17.7 Example Premium Journeys (value stories)
- **Restaurant:** Menu with tags → QR table tents → "Today's Special" banner → reservations → weekly insight email → review-request link → Google rating up → upgrade for custom domain.
- **Sports team:** Fixtures & results → live match badge → fanwall + polls → sponsor wall (club earns revenue) → web push on match day.
- **Flower shop:** Occasion catalog → Valentine's scheduled offer → same-day cut-off banner → share card to WhatsApp status → leads inbox.
- **Hotel:** Room types → availability enquiry → OTA links → seasonal offers → multi-language for tourists.

---

## 18. Plans, Pricing & Entitlement Design (Proposal)

Prices are placeholders to validate in Phase 0.

| | **Free** | **Premium** | **Business** |
|---|---|---|---|
| Price (monthly / yearly) | 0 | e.g. $9 / $90 | e.g. $29 / $290 |
| Sites per account | 1 | 5 | 25 |
| Templates / Themes | 3 / 6 | All / All + custom colours | All + custom CSS |
| Catalog items | 10 | 500 | 5,000 |
| Gallery images | 6 | 100 | 500 |
| Events (active) | 3 | Unlimited | Unlimited |
| Offers | 1 | Unlimited | Unlimited |
| Storage | 50 MB | 2 GB | 20 GB |
| Reviews | ✓ moderated | ✓ + owner replies, pin, export | ✓ |
| Fanwall / Polls | ✗ | ✓ | ✓ |
| Lead form / Reservations | 20 leads/mo | 500/mo + CRM inbox | Unlimited + webhooks |
| Analytics | 7-day views | 12-month + click tracking | + exports, API |
| SEO toolkit, scheduler, CSV import | ✗ | ✓ | ✓ |
| Remove branding | ✗ | ✓ | ✓ |
| Custom domain | ✗ | ✗ | ✓ |
| Staff accounts | ✗ | 1 extra | 10 |
| AI credits (Ph5) | ✗ | 50/mo | 500/mo |
| Support | Help centre | Email, 48h | Priority, 24h |

**Add-ons (à la carte, Ph4+):** extra sites, extra storage, AI credit packs, directory "Featured" boost, SMS/WhatsApp credits.
**Trials:** 14-day Premium trial for new sites (via admin override with expiry, no card required); promo codes via A07.
**Entitlement rules:** limits are `plan_features.limits` JSON values; `-1` = unlimited; override may only be set by Admin; all checks go through a single `Entitlements::can($site, $featureKey)` / `::limit(...)` service — no ad-hoc tier checks in feature code.

---

## 19. Governance, Quality & Delivery

### 19.1 Definition of Ready / Done
- **Ready:** user story with acceptance criteria, UI mock, entitlement tier & limits defined, data changes identified.
- **Done:** code reviewed, migration included and reversible, entitlement-aware, unit + manual test pass, accessible (keyboard, contrast), mobile verified, audit-log events added, docs updated, feature flag configured.

### 19.2 Testing Strategy
- Unit tests for entitlement engine, slug rules, event status, limits, billing proration.
- Integration tests for OAuth, payments webhook, uploads, moderation.
- E2E smoke on 5 key flows (signup→publish, upgrade, admin override, review post, event expiry).
- Cross-device matrix (iOS Safari, Android Chrome, desktop Chrome/Firefox/Edge).
- Performance budget in CI (Lighthouse mobile ≥ 90 on demo sites); load test before each phase.
- Security: static analysis, dependency audit, authenticated pen-test before Ph1 and Ph4.

### 19.3 Release & Rollback
Semantic versioning, staging → production with DB migration pre-checks; feature flags for staged rollouts; backward-compatible migrations (expand-then-contract); one-click rollback of code, restore-tested DB backups.

### 19.4 Compliance
Google OAuth verification (brand & privacy), GDPR/CCPA-style data rights, cookie consent, payment compliance via hosted gateway (PCI SAQ-A), content moderation policy, takedown SLA (e.g., 48h).

### 19.5 Overall Risk Register (additional to §13)
| Risk | Impact | Mitigation |
|---|---|---|
| Feature sprawl dilutes MVP | High | Strict phase gates; every feature needs KPI hypothesis |
| Vanilla stack slows complex features (CRM, analytics) | Med | Small internal framework, feature folders, background jobs, selective use of vetted libs (QR, PDF, mail) |
| Low free→paid conversion | High | Visible locked features, usage meters, analytics ROI, trials, weekly insights |
| Platform abuse (scam/spam pages) | High | Moderation queue, abuse detection, report flow, phone/email verification for Premium |
| Shared hosting performance limits | Med | Page cache, CDN, image optimisation, move to VPS at Ph3 |
| Dependency on single payment region | Med | Gateway abstraction layer |

### 19.6 Decision Log (to maintain)
Record each product/tech decision with date, owner, rationale — starting with §14 answers.
