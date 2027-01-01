# Roadmap

The plan: ship the **free** version on WordPress.org, run it for **2–3 months**, measure adoption, and decide whether to build **Pro** using the go/no-go criteria at the bottom. Everything listed under "Free" stays free permanently. WordPress.org forbids taking free features away later.

Priority: **P0** = blocks growth or trust, **P1** = should ship, **P2** = nice to have.

---

## Phase 0: Launch (now → week 2)

### 1.0.1: Compatibility & standards ✅ (2026-11-30)

- Tested up to WordPress 7.1.5. WPCS and PHPCompatibility clean; Plugin Check reports no errors.
- Fixed timezone, cleanup-retention, toast and TLS-verification bugs. Removed deprecated JavaScript APIs.
- Added the docs, version tooling and CI.
- Replaced Google favicons with built-in lettermark icons: zero external requests. Zip ≈ 30 KB.

### Launch tasks

- [x] P0: WordPress.org assets: icon (128/256), banner (772×250, 1544×500), 3 screenshots matching readme `== Screenshots ==`.

- [x] P0: Submit to WordPress.org. Review currently takes several weeks; answer reviewer email quickly.

- [x] P0: Make sure `obliquecode.com` (linked in the dashboard footer) resolves. It and the docs page linked from Settings → About both load (checked 2026-12-29).

- [ ] P1: Simple landing page and a GitHub README with a GIF of the dashboard.

## Phase 1: Hardening (weeks 2–6)

### 1.0.2: Privacy & correctness

- [x] P0: **Trust** `REMOTE_ADDR` **by default.** `X-Forwarded-For` is client-controlled and spoofable. Proxy headers are read only when `REMOTE_ADDR` is listed in the `oblique_ai_scout_trusted_proxies` filter (IPs or CIDR ranges); `oblique_ai_scout_trusted_proxy_header` picks `X-Forwarded-For` or `Forwarded`. Regression tests: `tests/integration/test-ip.php` and `test-http.sh`.

- [x] P1: `get_visited_paths()` uses SQL `NOW()`. Switch to a site-local cut-off, as cleanup now does.

- [x] P1: robots.txt parser: honour path rules (not only `Disallow: /`), longest-match precedence, `*` and `$` wildcards (RFC 9309), and grouped `User-agent` lines. `Oblique_Robots_Checker::is_path_allowed()`; tests in `tests/integration/test-robots.php`.

- [x] P1: Invalidate the `oblique_ai_scout_blindspots_*` transients on `transition_post_status`, post deletion, log deletion, daily cleanup and after a purge. Tests in `tests/integration/test-cache.php`.

- [x] P1: Move inline `onclick="return confirm()"` handlers into `admin.js`. (Done in 1.0.1: `data-confirm`.)

- [x] P1: **Full-width admin screens.** The dashboard and settings were capped at 1320px, leaving empty space on large monitors (420px at 1920, 1,060px at 2560). Removed the cap in `assets/admin.css`, like core WordPress screens; the 30-day chart stops growing at 320px tall so its labels stay readable. Checked at 390, 1366, 1920 and 2560px: no sideways scroll. Implemented; ships with 1.0.2.

- [x] P1: Re-check `FacebookExternalHit` and `LinkedInBot`. They are link-preview fetchers, not AI crawlers, so either label them "Preview" or move them behind a filter. (FacebookExternalHit is in the `preview` category since 1.0.1; LinkedInBot is not in the registry.)

- [x] P1: **Integration test suite** (`tests/integration/run.sh`, runs in CI): IP spoofing (P0), robots.txt parser, Content Insights cache invalidation, detector, settings, query filters, visited paths, cleanup, and end-to-end HTTP requests.

### 1.1.0: Usability (2026-12-29)

In this release:

- [x] P1: **Date range on the dashboard** (7, 30 or 90 days). Totals, bot types, chart and leaderboard read `oblique_ai_hits` (daily totals) instead of counting raw requests, which is faster on large sites. Deleting log entries now lowers the daily totals too, and the upgrade rebuilds them once from the log.

- [x] P1: **Bot category and status in the UI**: "official / reported" markers (1.0.1), a bot type filter on Recent Activity, and a Category column in the CSV export (added last, so existing columns keep their place).

- [x] P1: **Settings**: retention days and IP storage (1.0.1); choose which content types Content Insights checks (page builder templates are not offered).

- [x] P1: **Content Insights performance**: posts load in batches of 100, and only the 2,000 most recent are scanned (change it with `posts_per_page` in `oblique_ai_scout_blindspot_post_args`).

- [x] P1: Privacy policy helper text via `wp_add_privacy_policy_content()`; it follows the current settings.

- [x] P1: Wording: UI text says "identified", never "verified" (see docs/bots.md).

- [x] P1: Integration tests for `calculate_score()`, the CSV rows, uninstall, daily totals, the category filter and the dashboard view.

Not in this release, still open:

- [ ] P2: Dashboard widget with a 7-day summary.

- [ ] P2: Multisite: per-site tables on `wp_initialize_site`; uninstall iterates all sites.

- [ ] P2: Generate a POT file (`wp i18n make-pot . languages/oblique-ai-crawler-monitor.pot`) so translators can start early.

### 1.2.0: Insight depth (weeks 8–10)

- [ ] P1: Per-bot detail view (pages visited, first/last seen, trend).

- [ ] P1: Per-post "AI visits" column in the Posts list table (sortable). Needs two new `Oblique_Logger` queries: `get_path_totals( $since, $limit )` and `get_bot_counts_for_path( $path, $since )`.

- [ ] P2: Filters in the UI for the existing `bot`, `path`, `ip` and date query parameters, which are already supported by `Oblique_Logger::build_query_filters()`.

- [ ] P2: `llms.txt` presence check next to robots.txt status.

### 1.3.0: Pro foundations (after 1.2.0)

Nothing for Pro goes into 1.1.0 or 1.2.0. These are the free plugin's preparations; Pro itself still waits for the Phase 3 decision.

- [ ] P1: **Ready for the Pro MCP connection** (see pro-version-strategy.md §10). The free plugin gets the foundations, not the connection:

  - Keep every query in `Oblique_Logger` (already true: the views run no SQL) and mark its public `get_*` methods as a stable internal API (`@since`, documented return shapes), so Pro tools and the dashboard share one source.
  - Reuse the per-page queries added for 1.2.0.
  - Write down the exposure rule in docs/architecture.md: outside tools may receive totals, page paths, bot names and categories, never IP addresses or full user agents.
  - Free registers **no** abilities and no MCP server. Registering read-only abilities in free would let the official MCP Adapter expose them, which is the Pro feature.

- [ ] P1: **Extension points for Pro** (see pro-version-strategy.md): `oblique_ai_scout_loaded`action, dashboard/settings section actions, `oblique_ai_scout_hit_logged` action after each hit.

- [ ] P1: **Freemius SDK in free (opt-in, no paid plans published yet)**: create the product, install the SDK to `vendor/freemius/`, move uninstall to `after_uninstall`, and ship `vendor/freemius/` in the release zip (update `.distignore` / `.gitattributes`). This gives opt-in analytics plus deactivation reasons for the Phase 2 metrics. See pro-version-strategy.md §4.

## Phase 2: Measure (weeks 4–12)

Track these from the WordPress.org stats page and the support forum. Review every two weeks:

| Metric | Source | Target by week 12 |
| --- | --- | --- |
| Active installs | WP.org plugin stats | ≥ 1,000 (strong), ≥ 300 (OK) |
| Weekly downloads trend | WP.org stats | growing or flat, not falling |
| Rating | WP.org reviews | ≥ 4.5★ with ≥ 10 reviews |
| Support threads resolved | WP.org forum | ≥ 90%, first reply &lt; 48h |
| Feature requests | forum, GitHub issues | collect and tag; which "Pro" items people ask for unprompted |
| Opt-in rate | Freemius dashboard | ≥ 20% (lower = data is a sample only) |
| Deactivation reasons | Freemius deactivation survey | top 3 reasons, fix the fixable ones |
| Retention (still active after 30 days) | Freemius dashboard (opted-in users) | ≥ 50% |

The three Freemius rows (opt-in rate, deactivation reasons, retention) start only when 1.3.0 ships the SDK; until then, use the WordPress.org and support numbers. Telemetry comes only from the Freemius **opt-in**. It is never forced, and it is disclosed in the readme `== External services ==` section once the SDK ships.

## Phase 3: Pro decision (end of month 3)

**Go** if at least two hold:

1. ≥ 1,000 active installs, or ≥ 300 with clearly accelerating growth.
2. ≥ 5 independent requests for the same Pro-tier capability (alerts, log import, verification).
3. Rating ≥ 4.5★ and support load is manageable (&lt; 5 open threads per week).

**Not yet** → keep iterating the free version for another two months, improve the WordPress.org listing (SEO title, tags, screenshots), and write content about AI crawler traffic.

**Go** → lead with the **MCP connection** (pro-version-strategy.md §10) and follow [pro-version-strategy.md](pro-version-strategy.md): make the full-source repo private, build Pro modules in `includes/pro/`, and set up Freemius plans in sandbox. Target the first Pro release about 6–8 weeks after the decision. Free and premium are built from the same code and share the version number.

---

## Backlog (unscheduled)

- Gutenberg block or shortcode: public "AI-crawled" badge (opt-in).
- WP-CLI commands: `wp ai-scout stats`, `wp ai-scout export`, `wp ai-scout purge`.
- REST API (`/wp-json/oblique-ai-crawler-monitor/v1/…`) for headless dashboards and the Pro app.
- Accessibility audit of admin screens (WCAG 2.2 AA, keyboard-only use, chart text alternative table).