# Testing

Run the **automated checks** on every PR (CI does this) and the **compatibility pass** for every
release and every new WordPress major or minor version (roughly three times a year).

## 1. Automated checks

| Check | Command | Catches |
| --- | --- | --- |
| Coding standards | `composer lint` | WPCS violations, unescaped output, unprepared SQL, missing nonces, **deprecated WP functions** |
| PHP compatibility | `composer lint` (PHPCompatibilityWP) | syntax or functions unavailable in PHP 7.4+ |
| PHP syntax matrix | CI job `php-lint` (7.4 → 8.4) | parse errors on each supported PHP |
| Integration tests | `composer test` | IP spoofing, robots.txt rules, stale Content Insights cache, detection, cleanup, real HTTP requests |
| Plugin Check | `wp plugin check oblique-ai-crawler-monitor` | the same checks WordPress.org runs on submissions |

CI lives in `.github/workflows/ci.yml`.

### Running Plugin Check locally

```bash
wp plugin install plugin-check --activate
bin/build-zip.sh                                   # check the RELEASE build, not the repo
unzip -o build/oblique-ai-crawler-monitor-*.zip -d /path/to/wp/wp-content/plugins/
wp plugin check oblique-ai-crawler-monitor
```

Run it against the built zip. The repo contains dev files (`bin/`, `.github/`, dotfiles) that
Plugin Check correctly flags but that never ship.

## 2. "Tested up to" compatibility pass

Do this when a new WordPress version is released, ideally at RC stage. Only then update
`Tested up to`.

1. Check the latest version:
   `curl -s https://api.wordpress.org/core/version-check/1.7/ | grep -o '"version":"[^"]*"' | head -1`
2. Create a clean throwaway site on that version (example with WP-CLI and SQLite, no MySQL
   needed):
   ```bash
   wp core download --version=7.1.5 --path=/tmp/wptest
   # install sqlite-database-integration, copy its db.copy to wp-content/db.php, then:
   wp config create --dbname=wp --dbuser=x --dbpass=x --skip-check --path=/tmp/wptest
   wp core install --url=http://localhost:8899 --title=T --admin_user=admin \
       --admin_password=admin --admin_email=a@example.com --skip-email --path=/tmp/wptest
   ```
   `npx @wordpress/env start` also works if Docker is available.
3. Enable `WP_DEBUG` and `WP_DEBUG_LOG`, and set a **non-UTC timezone** (for example
   Asia/Dhaka) so date bugs show up.
4. Run the manual QA below.
5. `wp-content/debug.log` must contain **no** notices, warnings, or `deprecated` /
   `doing_it_wrong` messages from this plugin.
6. Run Plugin Check on the built zip. It must report "No errors found".
7. Update `Tested up to:` in readme.txt (major.minor only, for example `7.1`).

> If only `Tested up to` changes, no version bump is required. Update readme.txt in SVN
> `trunk/` **and** in `tags/<stable>/`. See versioning-and-release.md.

## 3. Manual QA checklist

Simulate crawlers with curl:

```bash
curl -A "Mozilla/5.0 (compatible; GPTBot/1.2; +https://openai.com/gptbot)" http://localhost:8899/
curl -A "Mozilla/5.0 (compatible; ClaudeBot/1.0; +claudebot@anthropic.com)" http://localhost:8899/sample-page/
curl -A "Mozilla/5.0 (Windows NT 10.0) Chrome/130" http://localhost:8899/   # must NOT be logged
```

**Lifecycle**
- [ ] Fresh activation creates both tables and schedules `oblique_ai_scout_daily_cleanup`.
- [ ] Deactivation removes the cron event.
- [ ] Upgrade from the previous release (install the old zip, add data, install the new zip):
  data is kept and the DB upgrade runs.
- [ ] Uninstall (on a **copied** build) drops tables, options, transients and cron.

**Detection**
- [ ] GPTBot and ClaudeBot hits are logged with the correct bot, path and anonymised IP
  (`x.x.x.0`).
- [ ] A normal browser UA is not logged. 404s, feeds, REST requests and wp-admin are not logged.
- [ ] A repeat hit on the same day increments `hits` in `oblique_ai_hits`.

**Dashboard**
- [ ] Banner totals are correct; a hit made just now counts in Visits today and in the
  7, 30 and 90-day totals.
- [ ] Recent Activity shows "Just now" for a fresh hit on a non-UTC site.
- [ ] Pagination, then "Delete Selected", removes the chosen rows.
- [ ] CSV export downloads, the header row is translated, and a bad nonce gives "Security
  check failed".
- [ ] Content Insights lists unvisited posts with scores.

**Settings**
- [ ] robots.txt list renders. Add `User-agent: GPTBot` / `Disallow: /`, wait for the 1h cache
  (or delete the transient), and confirm GPTBot shows Blocked.
- [ ] "Copy Patterns" copies the patterns and shows the toast on HTTPS or localhost. On plain
  HTTP it selects the text.
- [ ] "Purge All Data" empties both tables.

**Environment**
- [ ] Multisite: activating on one site works (network-wide support is on the roadmap).
- [ ] No JavaScript errors in the browser console on either screen.
- [ ] Screens are usable at 782px (the WP admin mobile breakpoint) and in RTL (`?rtl=1`
  with the RTL Tester plugin).

**Cleanup**
- [ ] Insert more than 1,000 rows older than 90 days, then
  `wp eval 'oblique_ai_scout_cleanup_old_data();'`. All old rows are gone and recent rows
  remain.

## 4. Compatibility matrix (record each release)

| Plugin | WP tested | PHP tested | Plugin Check | Date |
| --- | --- | --- | --- | --- |
| 1.0.1 | 7.1.5 | 8.3 runtime; 7.4+ static | No errors | 2026-11-30 |
| 1.0.2 | 7.2 | 8.3 runtime; 7.4+ static | Pending re-run | 2026-12-15 |
| 1.1.0 | 7.2 | 8.3 runtime; 7.4+ static | No errors | 2026-12-29 |

## 5. Integration tests

`composer test` (or `bash tests/integration/run.sh [wordpress-version]`) downloads WordPress into a
temporary folder, uses SQLite (no database server), activates the plugin, serves it with
`php -S`, and runs:

| File | Covers |
| --- | --- |
| `test-ip.php` (P0) | Spoofed `X-Forwarded-For` / `Forwarded` on direct requests, trusted proxies and CIDR ranges, multiple forwarded addresses, malformed headers. Untrusted headers never override `REMOTE_ADDR`. |
| `test-robots.php` | Multiple `User-agent` groups, `*` and `$`, longest match, Allow vs Disallow ties, empty and malformed rules, the status list. |
| `test-cache.php` | Content Insights cache cleared on published → draft, draft → published, published → private, trash, permanent delete, edits, log deletion, cleanup and "Purge All Data". |
| `test-core.php` | Bot detection, settings sanitising, query filters, logging, site-local visited paths, batched cleanup. |
| `test-stats.php` | Daily totals and the 1.1.0 rebuild, deletions, category filter, CSV rows, Content Insights batches, limit and content types, `calculate_score()`, the dashboard's range and filter. |
| `test-uninstall.php` | Tables, options, cached results and the cron event are removed. Runs last. |
| `test-http.sh` | Real requests: what is and is not logged, spoofed headers, a trusted proxy (mu-plugin), IP storage off. |

To save time, run groups side by side, each on its own port:
`OAIS_SUITES="cache core" OAIS_TEST_PORT=8901 bash tests/integration/run.sh`.

Needs `php`, `wp-cli`, `curl` and `unzip`, plus network access for the downloads. Runs on
WordPress 6.4 and later (CI: 6.4 and latest); older versions need MySQL, which the SQLite drop-in
replaces. It fails on any
failed check or on a PHP warning while serving requests. Never point it at a real site: the
tests create and delete posts and empty the log tables.

New visits do not clear the Content Insights cache (that would run on every bot hit); a page a
bot has just visited drops off the list within the 6-hour cache lifetime, or straight away with
a refresh.
