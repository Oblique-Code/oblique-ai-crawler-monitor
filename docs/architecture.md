# Architecture

## File map

```
oblique-ai-crawler-monitor.php            Bootstrap: constants, activation/deactivation, DB schema,
                                DB upgrade check, daily cleanup cron, plugin action link
uninstall.php                   Drops tables, options, transients and cron on delete
includes/
  class-bot-detector.php        Oblique_Bot_Detector   – UA matching, IP anonymisation, logs hits
  class-logger.php              Oblique_Logger         – all SQL for reading/writing log tables
  class-admin-page.php          Oblique_Admin_Page     – menus, asset enqueue, view rendering
  class-csv-exporter.php        Oblique_CSV_Exporter   – nonce-protected CSV download
  class-robots-checker.php      Oblique_Robots_Checker – fetches + parses /robots.txt (cached 1h)
  class-blindspot-analyzer.php  Oblique_Blindspot_Analyzer – unvisited content + Discovery Score
  views/dashboard.php           Dashboard page (banner, chart, leaderboard, timeline, insights)
  views/settings.php            Settings page (data mgmt, cache guide, robots status, about)
assets/admin.css, admin.js      Admin-only assets, loaded only on the plugin's two screens
```

Naming: global functions and hooks use the `oblique_ai_scout_` prefix, classes use `Oblique_`,
constants `OBLIQUE_AI_SCOUT_`, view variables `$oblique_`, CSS classes `oais-`.

## Request flow (frontend)

```
template_redirect (priority 1)
  └─ Oblique_Bot_Detector::maybe_log_hit()
       ├─ skip: admin, AJAX, cron, REST/JSON, feeds, 404s
       ├─ detect_bot_name( User-Agent )  → case-insensitive substring match against bot list
       ├─ path = REQUEST_URI without query string
       ├─ ip   = X-Forwarded-For[0] or REMOTE_ADDR → anonymised (IPv4 /24, IPv6 /64)
       └─ Oblique_Logger::log_hit()
            ├─ UPSERT wp_oblique_ai_hits      (daily total per bot + URL)
            └─ INSERT wp_oblique_ai_requests  (one row per request)
```

Cost for a normal human visitor: one `strtolower` and about 60 `strpos` calls, with no database
access. Bot requests add two writes.

**Known limitation:** full-page caches (WP Rocket, LiteSpeed, Cloudflare APO, and others) serve
cached HTML without running PHP, so those hits are never seen. The Settings page shows the UA
patterns to exclude from caching.

## Database

Both tables are created with `dbDelta()` on activation, and again on `admin_init` whenever
`OBLIQUE_AI_SCOUT_DB_VERSION` differs from the stored `oblique_ai_scout_db_version` option.

### `{prefix}oblique_ai_requests` (raw log)

| Column | Type | Notes |
| --- | --- | --- |
| id | bigint unsigned PK | |
| hit_at | datetime | **site-local time** (`current_time( 'mysql' )`) |
| bot_name | varchar(64) | label, e.g. `GPTBot` |
| url_path | text | path only, no query string |
| url_hash | char(32) | `md5( url_path )` for indexing |
| user_agent | text | sanitised full UA |
| ip_address | varchar(45) | anonymised |

Indexes: `bot_at (bot_name, hit_at)`, `url_hash`, `idx_ip`.

### `{prefix}oblique_ai_hits` (daily aggregate)

`hit_date, bot_name, url_path, url_hash, hits`, unique on `(hit_date, bot_name, url_hash)`.
The dashboard's totals, bot types, chart and leaderboard read this table. Deleting log entries
lowers it by the same visits. Upgrading from before 1.1.0 rebuilds it once from the raw log
(`Oblique_Logger::rebuild_daily_totals()`), because older versions left it unchanged on delete.

### Retention

The `oblique_ai_scout_daily_cleanup` cron deletes rows older than 90 days
(`OBLIQUE_AI_SCOUT_CLEANUP_DAYS`, filterable) in batches of 1,000, up to 100,000 rows per run,
and prunes the aggregate table with the same cut-off.

### Stored options and transients

| Key | Type | Purpose |
| --- | --- | --- |
| `oblique_ai_scout_version` | option | installed plugin version |
| `oblique_ai_scout_db_version` | option | installed schema version |
| `oblique_ai_scout_settings` | option | retention days, IP storage, content types for Content Insights |
| `oblique_ai_scout_robots_txt` | transient, 1h | cached robots.txt body |
| `oblique_ai_scout_blindspots_{days}` | transient, 6h | cached Content Insights list |

> Rule: every new option, transient, table or cron hook **must** be added to `uninstall.php`
> in the same pull request.

## Admin screens

| Screen | Slug | Hook suffix | Capability |
| --- | --- | --- | --- |
| Dashboard | `oblique-ai-crawler-monitor` | `toplevel_page_oblique-ai-crawler-monitor` | `manage_options` |
| Settings | `oblique-ai-crawler-monitor-settings` | `ai-scout_page_oblique-ai-crawler-monitor-settings` | `manage_options` |

State-changing actions (delete selected, purge all, CSV export) are each protected by a
capability check and a nonce.

## Public hooks (developer API)

These are a public contract. Renaming or removing one is a **breaking change** (see
[versioning-and-release.md](versioning-and-release.md)).

| Filter | Args | Default | Use |
| --- | --- | --- | --- |
| `oblique_ai_scout_bot_list` | `array $bots` (needle ⇒ label) | built-in list | add/remove detected bots |
| `oblique_ai_scout_bot_info` | `array $info, string $bot_name` | registry | change a bot's category/status |
| `oblique_ai_scout_days_to_keep` | `int $days` | `90` | change retention |
| `oblique_ai_scout_blindspot_post_args` | `array $args` | content types from Settings, 2,000 most recent | change which content is analysed, and how much (`posts_per_page`, -1 for all) |
| `oblique_ai_scout_discovery_score` | `int $score, WP_Post $post` | computed | adjust Discovery Score |

Example: add a custom bot.

```php
add_filter( 'oblique_ai_scout_bot_list', function ( $bots ) {
	$bots['mycrawler'] = 'MyCrawler'; // needle must be lowercase.
	return $bots;
} );
```

## External requests

| Request | When | Disclosed in readme |
| --- | --- | --- |
| `GET {home_url}/robots.txt` | Settings page load, cached 1h | yes (own site) |

No third-party requests at all, from the frontend or the admin. Bot icons are two-letter CSS
badges built from the label by `Oblique_Bot_Detector::get_bot_initials()`. There are no image
files or icon fonts.
