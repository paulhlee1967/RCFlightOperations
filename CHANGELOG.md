# Changelog

All notable changes to **RC Flight Operations** are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- **Weekly staff AMA digest settings** — System → Scheduled mail can enable the digest, choose a weekday, set the look-ahead (default 60 days), and list recipient addresses. The daily `scripts/send_reminders.php` cron sends it once per ISO week. It no longer goes out every Monday to every staff, manager, treasurer, and editor login. Migration: [`scripts/migrate_staff_ama_digest.sql`](scripts/migrate_staff_ama_digest.sql).
- **Weekly Current Members PDF** — Cron emails the Current members report as a branded PDF. The roster year follows the renewal season start (next year from that date through December 31; otherwise the current year). Settings: Administration → System → Scheduled mail. Migration: [`scripts/migrate_current_members_digest.sql`](scripts/migrate_current_members_digest.sql). Cron: `scripts/send_current_members_digest.php`.
- **Renewal-season reports** — **Signed up for year** lists everyone whose membership runs through the selected year (defaults to next year during the pre-book window) and can email that group. **Renewal progress** summarizes returning renewals, new signups, not yet renewed, and the renewal rate. The dashboard shows a **Signed up** card for next year during renewal season.
- **Campaign discount codes** — Staff-managed reusable codes on [`discount_codes.php`](discount_codes.php) (percent or dollar off dues, initiation, or both, with optional expiration). Applied on `/apply.php` before Stripe; complimentary invites remain the $0 path. Hardcoded full-waiver coupon codes were removed. Migration: [`scripts/migrate_membership_discount_codes.sql`](scripts/migrate_membership_discount_codes.sql).
- **Stripe (and waived) payments post to the ledger on approve** — Approving a paid online application writes dues, initiation or late fee, and Stripe processing fee into `payments`, sets the renewal year, and marks fulfillment processed. Staff go to print badge / mailer instead of re-entering the amount. Complimentary/coupon waivers write a $0 complementary row. Cash/check walk-ins are unchanged. Migration: [`scripts/migrate_member_trust_ledger.sql`](scripts/migrate_member_trust_ledger.sql).
- **TRUST attestation on member records** — Compliance tab, member view, new-member wizard, membership portal, process-renewal warnings, missing-data report, and members quick-view. Copied from the application on approve. Existing approved applications are backfilled by the same migration. FAA number/expiration/card stay in the database only.
- **Approve-queue checklist** — Application review shows Payment, TRUST, badge photo, and AMA expiration at a glance. Only unfinished Stripe checkout blocks Approve; the rest are reminders plus Request information. Approve asks for confirmation when those reminders (or a payment shortfall) are still off.
- **Staff idle timeout** — Club-user sessions expire after 30 minutes of inactivity.
- **Stripe refunds on the ledger** — Cash/check mistakes can still be deleted. Stripe rows use **Record refund** (status, amount, optional Stripe refund id) so revenue reports stay honest. Migration: [`scripts/migrate_payment_refunds.sql`](scripts/migrate_payment_refunds.sql).
- **AMA lookup health** — System → Status can probe AMA.org. Successful lookups are cached; when the scraper is down, staff and applicants get “AMA lookup down; enter expiration manually.”
- **MySQL integration tests** — CI imports `schema_full.sql` and runs approve/ledger and current-member SQL tests (`composer test:integration`). Optional [`docker-compose.test.yml`](docker-compose.test.yml).

### Changed

- **AMA expiry reminders check AMA.org first** — `scripts/send_reminders.php` looks up each reminder candidate on the public AMA verify page. A later expiration is saved and that email is skipped; a life membership sets `ama_life_member` and is skipped. If the lookup fails, the reminder still goes out from the stored date. `--dry-run` and `--test-email` report the correction without writing it. The staff digest also omits AMA life members.
- **AMA expiry reminder copy** — Comments and column notes that still described scheduled FAA expiry mail now say AMA only. The unused `templates/email/faa_expiry_30.php` and `faa_expiry_60.php` templates stay in the repo.
- **Administration screens** — Configuration is the club page: Club (name, logo, colors, support and membership email) and Membership (renewal season start, first complete records year, dues). The old Installation page is **System** (`system.php`) in the menu: Status, Email, Payments, and Scheduled mail. The unused App name field is gone; the navbar uses Club name.
- **Discount codes can be edited** — Expired and disabled campaign codes (and active ones) can be updated from Discount codes: code text, amount, what it applies to, notes, and expiration. A new expiration date brings an expired code back; a disabled code stays off until it is enabled.
- **Member CSV export** — Short list is name, email, phone, AMA number, and AMA expiry. The email-only list is gone. Full export, the import sample, and CSV import no longer include FAA number or expiry.
- **Current members report** — Columns match the short export (name, email, phone, AMA number, AMA expiry). Gate key is no longer listed. The header includes the member count, and a year filter selects which roster to show.
- **Membership by year and Retention & churn include the open renewal year** — During renewal season those reports show next year (signups so far), not only the calendar year. On the open year, Lapsed means not yet renewed.
- **Current members include next-year signups** — During renewal season a signup or renewal is recorded as next year and still includes the rest of this calendar year. Those members stay current on the members list, dashboard, compliance, and current-member reports instead of showing as inactive.
- **Shared app CSS** — Theme tokens stay in `includes/header.php`; the rest lives in cacheable [`assets/css/app.css`](assets/css/app.css) (simpler CSP `style-src-elem 'self'`). Report sidebar / dashboard cards explicitly cancel Bootstrap 5.3’s default link underline.
- **Application season labels** — Follow the configurable pre-book month/day and dues prorate window instead of hardcoded Oct–Dec.
- **Revenue by year** — Columns are Dues / Initiation / Late fees / **Club net** / **Stripe processing** / **Charged to members** / Refunds. Club net excludes the Stripe pass-through fee.
- **schema_full.sql** — Clean 2.x snapshot (no duplicate `CREATE TABLE` / WPForms migration pile). Existing clubs keep using `scripts/migrate_*.sql` + `scripts/verify_db.php`.
- **Renewals / applications help** — Docs no longer say the app does not process payments. They describe cash/check recording vs Stripe auto-post on approve, and TRUST instead of FAA tracking in the UI.
- **Ambiguous application match** — Approve no longer defaults to “create as new member.” Officers must pick the correct roster record (or explicitly create new).
- **One payment per membership year** — Process Signup / Renewal and Add payment refuse a second row while a non-refunded payment exists. Cash/check corrections still delete then re-record; Stripe uses Record refund.
- **Dashboard renewal-season banner** — Uses the configurable pre-book start (not hardcoded October).
- **About / reports copy** — Matches Stripe-on-approve vs cash/check recording. Late-renewal help no longer claims an amount override on the Process form. Help-center and About list items no longer say dues are collected only outside the app. Docs callouts no longer force every bold phrase onto its own line.
- **Home uses staff idle timeout** — The dashboard now goes through `requireLogin()`, so sitting on Home signs you out after 30 minutes like every other staff page.
- **Help / apply labels** — Docs and the public apply form say **AMA & TRUST** (FAA registration is not tracked in the UI). Deploy smoke test expects badge photo and TRUST on approve, not an FAA card.
- **CSV import** — “Update existing members” is off by default so a careless import adds new rows instead of overwriting the roster.
- **Badge designer** — FAA number is no longer offered as a merge field (legacy saved designs that already have it still print).

## [2.0.0] - 2026-07-17

### Added

- **Member self-service portal** — Passwordless **Membership** profile at [`membership.php`](membership.php) (`/membership`): email a one-time magic link, open a short member session, and immediately update phone/address, emergency contact, AMA/FAA (with Verify AMA), badge photo, FAA card, and email preferences. Primary email and membership status stay read-only. Saves write `audit_log` (`member_self_update`) and notify the Installation **Membership email** (fallback: Support email, then first active admin). AMA/FAA expiry reminders link to the durable `/membership` page (email prefilled); the one-hour magic link is issued only when the member requests access. Staff can **Send profile link** from member edit. Migration: [`scripts/migrate_member_portal.sql`](scripts/migrate_member_portal.sql). Docs: [docs/members.html#self-service](docs/members.html#self-service).
- **Application status emails** — Branded received / approved / request-information emails with atomic dedup and retry. Staff can request more info while keeping the application pending. Migration: [`scripts/migrate_application_emails.sql`](scripts/migrate_application_emails.sql).
- **Monthly board packet** — One-click and cron-ready board packet (roster snapshot, compact renewal metrics with link to Not yet renewed, revenue, open incidents) as HTML email and PDF. Installation settings for enable/send day/recipients. Migration: [`scripts/migrate_board_packet.sql`](scripts/migrate_board_packet.sql).
- **Incident photos** — Multi-photo attachments on incidents (secure serve, cleanup on delete). Migration: [`scripts/migrate_incident_photos.sql`](scripts/migrate_incident_photos.sql).
- **Members list Inactive filter** — Membership chips are **All / Active / Inactive**, partitioning on the `inactive` flag so counts add up (`Active + Inactive = All`).
- **Filter-aware CSV export** — The Members **Export CSV** menu exports the currently filtered list (Full / Short / Email), with matching row counts. Special one-off filters remain under **More export options**.

### Changed

- **Installation settings** — Tabbed layout (General, Applications, Email, Board packet, Tools & status) with per-tab saves so hidden fields cannot clear unrelated `system_config` keys.
- **Board packet renewal section** — Compact metrics plus link to the full Not yet renewed report (no long member name list in the packet).
- **“Current member” definition** — A member is current for year Y when `membership_renewal_year = Y` and they are not Inactive or Suspended. Payment, fulfillment, life, and complementary flags no longer override Inactive — life members can be inactive like anyone else.
- **Removed Archived flag chip** — Duplicate of Inactive (`inactive = 1`); use the Inactive membership chip instead.
- **FAA card / badge photo uploads** — Saving a new file deletes sibling `{memberId}.*` files with other extensions. Member delete removes all photo and FAA card files for that id (including orphans).
- **Documentation / deploy** — [DEPLOY.md](DEPLOY.md), [README.md](README.md), help docs, and `scripts/verify_db.php` updated for the new migrations and self-service portal.
- **Repo hygiene** — [CONTRIBUTING.md](CONTRIBUTING.md) migration policy aligned with `scripts/migrate_*.sql`; [PLAN.md](PLAN.md) refreshed for 2.0; [SECURITY.md](SECURITY.md) documents rate limiting (removed standalone DoS review dumps); Stripe added to [THIRD_PARTY_LICENSES.md](THIRD_PARTY_LICENSES.md); unused `assets/IMG_1493.PNG` removed.

## [1.6.0] - 2026-07-11

### Added

- **Native public membership application** — Public form at [`apply.php`](apply.php) with AMA verification gate, membership type quote, Stripe payment, badge photo / FAA uploads, signature, and confirmation page. Staff review remains in **Applications** ([`applications.php`](applications.php)). Replaces the WPForms / Uncanny Automator webhook integration as the primary intake path. See [docs/applications.html](docs/applications.html).
- **AMA gate + club-record prefill** — After AMA # + last name verify, the app checks club records (renewal eligibility, suspended block, complimentary flags) and, when a member is found by AMA #, prefills editable contact/FAA fields from the roster. First/last name and AMA #/expiration stay read-only from AMA. Helpers in [`includes/membership_application.php`](includes/membership_application.php); UI in [`js/membership_apply.js`](js/membership_apply.js).
- **Email opt-in on applications** — Optional checkboxes for **club events & announcements** (Sender campaign channel) and **AMA/FAA expiration reminders** (Sender transactional channel). Stored on `member_applications`, copied to `members` on approve. Submit syncs club-event opt-in; approve applies both via [`includes/sender_net.php`](includes/sender_net.php). `scripts/send_reminders.php` skips `email_opt_in_expiry_reminders = 0`. Migration: [`scripts/migrate_email_opt_in.sql`](scripts/migrate_email_opt_in.sql).
- **Sender.net status on member records** — Contact tab shows a read-only **Email preferences (Sender.net)** panel (`includes/member_sender_status.php`) with campaign/transactional status and a link to open the contact in Sender.
- **Complimentary membership invites** — Staff create email/AMA-matched invites (`comp_invites.php`, `includes/membership_comp_invites.php`) that waive payment on `apply.php` when redeemed.
- **Stripe on public apply** — Publishable/secret keys and webhook (`api_stripe_webhook.php`) under **Administration → Installation**; dues/initiation/processing fee quote on the form.
- **FAA registration card on applications** — Applicants upload FAA registration; approve copies it to the member Compliance tab alongside badge photo import.

### Changed

- **Payments model clarified** — Staff UI remains a ledger for cash/check renewals; online applicants can pay dues via Stripe on `/apply.php`. Docs updated accordingly.
- **Documentation** — Help center, [TECHNICAL.md](TECHNICAL.md), [DEPLOY.md](DEPLOY.md), [README.md](README.md), and [LOCAL_DEV.md](LOCAL_DEV.md) updated for native applications, email opt-in, Sender sync, member Sender status, and complimentary invites.

### Removed

- **WPForms as primary application intake** — Website submissions no longer require WPForms / Uncanny Automator. Legacy webhook helpers are not part of the supported 1.6 path; use `/apply.php`.

## [1.5.2] - 2026-07-03

### Added

- **Reminder-only unsubscribe page** — `unsubscribe.php` lets members opt out of AMA/FAA expiry reminders via a signed link in each reminder email. Confirms with CSRF, then sets Sender.net `transactional_email_status` to `UNSUBSCRIBED` (newsletters/campaigns are unaffected).
- **Email public URLs** — `includes/email_urls.php` builds absolute HTTPS links for cron/Sender emails (`public_base_url` or `canonical_host` in `config.php`). Club logos in Sender sends use a public thumb URL (Sender strips `data:` URIs).
- **Sender.net reminder opt-out** — `scripts/send_reminders.php` checks each recipient’s **transactional** (`temail`) status via the Sender.net API (`includes/sender_net.php`) before sending AMA/FAA expiry reminders. Missing subscribers are added with a normalized (lowercase) email and placed in the configured members group. Reminders send via Sender’s transactional API with per-recipient signed unsubscribe links on this app. **Administration → Installation** stores the API token and members group ID.
- **New member wizard** — Guided five-step signup: `member_wizard.php` (contact, compliance, membership), then `member_process.php?wizard=1` (record signup, print & mail). Stepper in `includes/member_wizard_nav.php`; step JS in `js/member_wizard.js`. Shared save logic in `includes/member_save.php`. New members no longer open a blank `member_edit.php` form.
- **WPForms applications** — Website membership applications via webhook (`api_webhook_application.php`, `applications.php`, `includes/wpforms_application.php`). Review queue with renewal-year filters and pagination. *(Removed in 1.6.0; replaced by native `/apply.php`. Legacy `WPFORMS_INTEGRATION.md` deleted.)*
- **Shared club theme** — `includes/club_theme.php` centralizes default palette, WCAG on-primary text, and status color tokens. Used by `includes/header.php`, `docs/docs-theme.php`, and branded email/PDF layouts.
- **Badge designer overhaul** — Tabbed sidebar (card options, add fields, selected field, live preview), undo/redo, fixed-width text boxes for alignment, emergency-contact merge fields, back-side merge-tag buttons with live HTML preview, design rename, and browser session backup for unsaved edits.

### Changed

- **Simplified member contact model** — Single `phone` and single mailing address on `members`; dropped `member_phones`, `member_addresses`, `allow_email`, and `allow_postal`. Idempotent migrations in `schema_full.sql` and `scripts/migrate_single_*.sql` / `migrate_drop_comm_prefs.sql`. Email cohorts and reminders use a non-empty email only; postal/email opt-out is expected in external tools (e.g. Sender.net).
- **Email normalization** — `normalize_email()` in `includes/helpers.php` lowercases addresses on save, WPForms ingest, and member matching to avoid duplicate Sender subscribers and roster rows.
- **WPForms payment parsing** — Currency fields from Uncanny Automator that encode `$` as HTML entities (`&#36;`, `&amp;#36;`) are decoded before fee/total parsing.
- **Reminder cron tooling** — `send_reminders.php` adds `--test-limit=N` (with `--test-email`) and `--dump-sender-payload[=path]` for debugging Sender API bodies (token redacted; default `logs/sender_payload_dump.json`).
- **PHP 8.2 minimum** — `composer.json` and CI (PHPUnit 11 requires PHP ≥ 8.2). GitHub Actions matrix updated from 8.1/8.4 to 8.2/8.4.
- **Unified UI/UX** — Consistent sidebar tool panels, card layout, and club-themed CSS variables across dashboard, members, reports, badge designer, configuration, incidents, and help docs (`docs/docs.css`, `docs/docs-theme.php`).
- **Documentation** — Help center, [TECHNICAL.md](TECHNICAL.md), [DEPLOY.md](DEPLOY.md), and [LOCAL_DEV.md](LOCAL_DEV.md) updated for reminder unsubscribe, Sender transactional vs campaign opt-out, WPForms, and simplified contact fields. *(WPForms integration doc removed in 1.6.0.)*

## [1.5.1] - 2026-07-01

### Added

- **PHPUnit test suite** — `composer test` runs unit tests for dues calculation, membership SQL helpers, badge design/print/member-data helpers, members list query parsing, and AMA response parsing (`tests/`, `phpunit.xml`). GitHub Actions workflow [`.github/workflows/test.yml`](.github/workflows/test.yml) runs the suite on PHP 8.1 and 8.4.
- **AMA verify module** — Shared scraper in [includes/ama_verify.php](includes/ama_verify.php): cookie-jar session, `form_build_id` cache, Drupal AJAX JSON parsing, retries, and distinct error statuses. Health probe: `php scripts/verify_ama_health.php`.

### Changed

- **Dues stored in `dues_rules` only** — Removed legacy `club.dues_adult_*` / `dues_reduced` columns. Each membership type slot (1–4) has its own row in `dues_rules`; fresh installs are seeded with default rates. Existing databases: idempotent migration in [schema_full.sql](schema_full.sql) backfills missing `dues_rules` rows from legacy columns, then drops them.
- **Front-end assets vendored locally** — Bootstrap 5.3.8, Bootstrap Icons 1.11.3, and Fabric.js 7.4.0 ship in `assets/vendor/` (no jsDelivr/Google Fonts at runtime). Refresh with `bash scripts/fetch_vendor_assets.sh`. CSP tightened to `'self'` for scripts, styles, and fonts.
- **Dropped unused board-member columns** — Removed `members.is_board_member` and `badge_templates.is_board_default` (UI removed in 1.5). Idempotent `DROP COLUMN` migration at end of [schema_full.sql](schema_full.sql).
- **Documentation** — Configuration tab label aligned with UI: **Membership & Dues** (was “Dues Rules” in docs).
- **Badge designer split** — API handlers in [includes/badge_design_api.php](includes/badge_design_api.php), PHP helpers in [includes/badge_design_helpers.php](includes/badge_design_helpers.php), UI logic in [js/badge_design.js](js/badge_design.js); [badge_design.php](badge_design.php) is layout + config only.
- **Member list split** — Query/filter logic in [includes/members_list_query.php](includes/members_list_query.php), display helpers in [includes/members_list_helpers.php](includes/members_list_helpers.php), bulk-select and quick-view JS in [js/members_list.js](js/members_list.js); [members.php](members.php) is layout + config only.
- **Badge print split** — Print helpers in [includes/badge_print_helpers.php](includes/badge_print_helpers.php), shared member→badge field map in [includes/badge_member_data.php](includes/badge_member_data.php), Fabric print logic in [js/badge_print.js](js/badge_print.js); [badge_print.php](badge_print.php) is layout + config only. Badge designer preview API reuses `badge_member_data_from_row()`.

## [1.5] - 2026-07-01

### Added

- **Per-year membership history** — [schema_full.sql](schema_full.sql) `member_membership_years` frozen roster (who was a current member each calendar year), recorded on renewal/import/edit and used for accurate year-over-year counts. Helpers in [includes/membership_status.php](includes/membership_status.php); backfill via [scripts/backfill_membership_years.php](scripts/backfill_membership_years.php).
- **Reports module (rebuilt)** — New report engine [includes/run_report.php](includes/run_report.php) powering six reports on [reports.php](reports.php): membership by year, retention & churn, membership type mix, not yet renewed, revenue by year, and AMA/FAA compliance. Counts go through the per-year frozen roster so reports match the dashboard. Help page: [docs/reports.html](docs/reports.html).
- **Branded PDF export** — [includes/report_pdf.php](includes/report_pdf.php) renders reports as a club-branded PDF (logo, theme colors, page-numbered footer) via Dompdf, with a graceful fallback when Dompdf is unavailable.
- **Report email flows** — [report_email.php](report_email.php) emails a branded report snapshot to one or more addresses, and (for "not yet renewed") sends a personalised message to the cohort — only to members with `allow_email` on — via the shared [templates/email/email_layout.php](templates/email/email_layout.php) wrapper.
- **Cached logo thumbnails** — [includes/logo_thumb.php](includes/logo_thumb.php) produces a small, memory-safe raster of the club logo (Imagick → GD fallback) so high-resolution uploads no longer exhaust memory in PDFs/emails.
- **Data-accuracy notice** — Reports flag years before a configurable "complete data" year (`reports_accurate_from_year`, default 2027) on screen, in the PDF/email, and as a CSV footnote.
- **Configurable renewal pre-book day** — `renewal_prebook_start_day` (default 15) added alongside the start month, so the renewal year rolls forward on a specific date (e.g. October 15). Both settable under Administration → Installation.
- **Multiple badge designs** — Save, name, and switch between several CR80 templates; per-design background images; font family picker; Fabric 7 text alignment fixes. Shared Fabric helpers in [js/badge_fabric.js](js/badge_fabric.js).
- **`FLIGHT_OPS_VERSION`** — Defined in [includes/db.php](includes/db.php) (default `1.5`); shown in the app footer.

### Changed

- **Payments are now hard-deleted** — Replaced the soft "void" mechanism with [payment_delete.php](payment_delete.php): erroneous payments are removed outright, the action is recorded in `audit_log`, and the member's frozen membership-year roster is re-synced. Dropped the `voided_at` / `voided_by` columns from `payments` (guarded migration in [schema_full.sql](schema_full.sql)).
- **"Not yet renewed" follows the renewal season** — [includes/run_report.php](includes/run_report.php) and the dashboard ([index.php](index.php)) target the working renewal year (rolls to next year on the configured pre-book date) using the same snapshot-aware filter, so the report and the dashboard card always agree.
- **Branded emails use the cached logo** — [templates/email/email_layout.php](templates/email/email_layout.php) now embeds the cached logo thumbnail and accepts `eyebrow` / `footer_note` overrides so non-member emails (report snapshots) read correctly.
- **Badge code streamlined** — Fabric.js compatibility helpers extracted from [badge_design.php](badge_design.php) and [badge_print.php](badge_print.php) into [js/badge_fabric.js](js/badge_fabric.js).
- **Documentation** — [docs/badges.html](docs/badges.html), [docs/reports.html](docs/reports.html), and related pages updated for v1.5 (multi-design badges, rebuilt reports).

### Removed

- **Legacy reports engine** — `includes/report_helpers.php` and `templates/email/report_list.php` removed; superseded by the rebuilt report engine, PDF, and email flows above.
- **Board member tracking in the app** — Removed the member checkbox and badge auto-selection UI. Orphaned database columns dropped in a later schema migration.
- **Legacy `pics/` photo directory** — Member photos use `uploads/` only; bulk import via [scripts/import_member_photos.php](scripts/import_member_photos.php).

## [1.0.2] - 2026-03-25

### Removed

- **`system_operator/`** — Deprecated redirect stubs, operator-only docs, and CSS. Host-level settings (SMTP, maintenance, health) use **Administration → Installation** in the main app (`system.php`).
- **`includes/operator_auth.php`** and **`scripts/set_operator_password.php`** — unused after single-club adoption.
- **`tenantHasFeature()`** in [includes/features.php](includes/features.php) — use `featureEnabled()` only.
- **`MIGRATE_TO_CPANEL.md`** — removed; cPanel data-move steps live in [DEPLOY.md](DEPLOY.md) under **Moving local data to cPanel**.
- **`scripts/migrate_login_attempts.php`** — removed; fresh installs get `login_attempts` from [schema_full.sql](schema_full.sql).

### Changed

- **Documentation** — [README.md](README.md), [TECHNICAL.md](TECHNICAL.md), [PLAN.md](PLAN.md), [START_HERE.md](START_HERE.md), [DEPLOY.md](DEPLOY.md), [LOCAL_DEV.md](LOCAL_DEV.md), and [docs/](docs/) HTML/CSS updated for **single-club** deployment; removed legacy `system_operator` references.
- **[config.php.example](config.php.example)** — Dropped legacy comments about an `operator` block.
- **[scripts/send_reminders.php](scripts/send_reminders.php)** — Removed unused `--tenant=` CLI flag.

## [1.0.1] - 2026-03-20

### Security

- **Member photo delete:** [member_delete.php](member_delete.php) only `unlink`s paths that resolve under `uploads/` (blocks `../` traversal).
- **Password reset schema:** [schema_full.sql](schema_full.sql) `password_reset_tokens` stores `token_hash`, `email`, `expires_at`, with index **`email_expires`**, aligned with [forgot_password.php](forgot_password.php) / [reset_password.php](reset_password.php).

### Fixed

- [export.php](export.php): **`filter=current`** always uses the calendar year before applying optional `year` POST (no ambiguous merge with a crafted year).
- [reports.php](reports.php): **`$emailReportError`** initialized so non-POST views do not hit undefined variable notices.
- [member_mailer.php](member_mailer.php): Letter templates get display labels from **`membership_type_slot`** + club membership type labels (removed invalid `membership_type` column reference).
- **CSV import:** Tiered **update-existing** matching (four fields → name+email → unique name only); [docs/import-export.html](docs/import-export.html) and preview checkbox text updated.

### Changed

- Removed the unused legacy **`system_operator_emails`** / **`super_admin_emails`** config hook and **`isSuperAdmin()`** / **`requireSuperAdmin()`** / **`isSystemOperator()`** helpers from [includes/auth.php](includes/auth.php). Host-level settings use **Administration → Installation** (admin login), not a separate operator account.
- [api_verify_ama.php](api_verify_ama.php): Documented session-based rate limit tradeoff.
- [member_process.php](member_process.php): Log + UI info when AMA **life** members carry a stale expiration date.
- [js/flightops_ui.js](js/flightops_ui.js): Color picker sync runs only when `.js-color-sync` exists.
- [THIRD_PARTY_LICENSES.md](THIRD_PARTY_LICENSES.md): **PHPMailer** row; [robots.txt](robots.txt) comment; [TECHNICAL.md](TECHNICAL.md) `header.php` / `auth.php` note.

## [1.0.0] - 2026-03-20

### Added

- End-user documentation page for **Incidents** ([docs/incidents.html](docs/incidents.html)), linked from the docs hub.
- **`password_reset_ip_events`** table in [schema_full.sql](schema_full.sql) (password-reset IP rate limiting; previously created only at runtime).
- [CHANGELOG.md](CHANGELOG.md) for release tracking.

### Fixed

- **Maintenance mode banner:** `system_config.maintenance_mode` is now evaluated **after** `session_start()` in [includes/auth.php](includes/auth.php), so logged-in club users correctly see the banner when the operator enables maintenance.

### Changed

- Documentation aligned with **Administration → Installation**, **audit log viewer**, **report email** behavior, Composer dependencies, and schema/table listings ([README.md](README.md), [START_HERE.md](START_HERE.md), [TECHNICAL.md](TECHNICAL.md), [PLAN.md](PLAN.md)).
- [scripts/verify_db.php](scripts/verify_db.php) expects **`password_reset_ip_events`** and related tables from [schema_full.sql](schema_full.sql).

### Notes

- **Upgrading:** If `php scripts/verify_db.php` reports a missing `password_reset_ip_events` table on an existing database, create it with the `CREATE TABLE` block for that table in [schema_full.sql](schema_full.sql), or let the app create it the first time someone uses **Forgot password** (that flow still uses `CREATE TABLE IF NOT EXISTS`).
