# Testing

Run the **automated checks** on every PR (CI does this) and the **compatibility pass** for every
release and every new WordPress major or minor version (roughly three times a year).

## 1. Automated checks

| Check | Command | Catches |
| --- | --- | --- |
| Coding standards | `composer lint` | WPCS violations, unescaped output, unprepared SQL, missing nonces, **deprecated WP functions** |
| PHP compatibility | `composer lint` (PHPCompatibilityWP) | syntax or functions unavailable in PHP 7.4+ |
| PHP syntax matrix | CI job `php-lint` (7.4 → 8.4) | parse errors on each supported PHP |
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
- [ ] Banner totals are correct; a hit made just now counts in the 7-day and 30-day totals.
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

## 5. Planned: automated unit tests

Add PHPUnit with the WordPress test suite (`wp scaffold plugin-tests`) for code that is pure
logic:
`detect_bot_name()`, `anonymize_ip()`, `parse_robots_txt()`, `calculate_score()`,
`build_query_filters()`, and cleanup. Tracked in the roadmap for 1.1.
