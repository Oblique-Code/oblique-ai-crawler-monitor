# Changelog

All notable changes to AI Scout (slug `oblique-ai-scout`) are documented here.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the
project uses [Semantic Versioning](https://semver.org/). The user-facing summary of each
release also goes in the `== Changelog ==` section of `readme.txt`.

## [Unreleased]

## [1.0.1] - 2026-11-30

### Fixed
- Daily cleanup deleted at most 1,000 rows per day, so busy sites never got back to
  the 90-day retention. It now deletes in batches until done (capped at 100k rows per run),
  uses a site-local cut-off, and also prunes the `oblique_ai_hits` table.
- 7-day and 30-day dashboard totals were shifted by the site's timezone offset
  (`current_time( 'timestamp' )` passed to `wp_date()` applied the offset twice).
- "x min ago" in Recent Activity compared local time with UTC. It now parses `hit_at` with
  `date_create( …, wp_timezone() )` (`mysql2date( 'U' )` would add the offset again).
- robots.txt status reported bots as "Allowed" when their block came after another bot's
  group (e.g. CCBot after Bytespider). The parser now follows RFC 9309 grouping:
  consecutive `User-agent` lines share rules, a bot's own group overrides `*`, and
  `Allow: /` wins over `Disallow: /`.
- Admin notices (from WordPress or other plugins) were moved next to the page title inside
  the flex header. Added `<hr class="wp-header-end">` after the header on both screens.
- "Copied!" toast never appeared (JS toggled a CSS class that did not exist).
- robots.txt check no longer sets `sslverify => false`.
- Purge form input is now unslashed and sanitized before comparison.

### Changed
- Tested up to WordPress 7.1.
- Display name changed from "Oblique AI Scout" to "AI Scout - AI Bot & LLM Crawler Monitor"
  for discoverability. Slug, text domain, prefixes and stored data are unchanged.
- The page-title icon and the admin menu icon are now the Oblique mark. It looks around once
  on load and stands up on hover (CSS only; off with `prefers-reduced-motion`).
- Replaced deprecated `document.execCommand( 'copy' )` with a select-and-copy fallback.
- Replaced deprecated `jQuery( document ).ready()` with `jQuery( fn )`.
- Removed dead select-all JavaScript that targeted non-existent elements.
- Removed `Domain Path` header pointing to a missing folder.
- Codebase formatted to WordPress Coding Standards 3.x; PHPCompatibilityWP clean for PHP 7.4+.

### Removed
- Google favicon images in the dashboard. Bot icons are now self-contained two-letter
  marks (CSS only, no image files), so the plugin makes **no external requests**.
- Duplicate copy of the bot signature list and the unused `get_bot_labels()` method.
- `oblique_ai_scout_favicon_domain` filter (nothing reads a favicon domain any more).

### Deprecated
- `Oblique_Bot_Detector::get_bot_favicon_domain()`. It now returns `''` and triggers
  `_deprecated_function()`; use `get_bot_initials()`. It will be removed in 2.0.0.

### Added
- `Oblique_Bot_Detector::get_bot_initials()`.
- `== External services ==` statement in readme.txt (none used).
- Developer tooling: `composer.json`, `phpcs.xml.dist`, `bin/bump-version.sh`,
  `bin/build-zip.sh`, GitHub Actions CI, `.distignore`, `.gitattributes`.
- WordPress.org directory assets in `.wordpress-org/` (icon, banners, screenshots) with
  their sources and `render.sh` in `bin/wporg-assets/`.
- `docs/` folder: architecture, development, testing, release process, roadmap, Pro strategy.

## [1.0.0]

### Added
- Initial release: detection of 56+ AI crawlers, dashboard, Content Insights,
  CSV export, robots.txt checker, cache-plugin guidance, daily 90-day cleanup.

[Unreleased]: https://github.com/Oblique-Code/oblique-ai-scout/compare/v1.0.1...HEAD
[1.0.1]: https://github.com/Oblique-Code/oblique-ai-scout/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/Oblique-Code/oblique-ai-scout/releases/tag/v1.0.0
