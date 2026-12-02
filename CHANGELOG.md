# Changelog

All notable changes to Oblique AI Crawler Monitor (slug `oblique-ai-crawler-monitor`) are documented here.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the
project uses [Semantic Versioning](https://semver.org/). The user-facing summary of each
release also goes in the `== Changelog ==` section of `readme.txt`.

## [Unreleased]

### Changed
- Renamed to "Oblique AI Crawler Monitor" with the slug and text domain `oblique-ai-crawler-monitor`, following WordPress.org plugin review (distinctive leading identifier). Admin menu: "Crawler Monitor". Internal prefixes, options and database tables are unchanged.
- Admin asset loading no longer hard-codes the Settings screen's hook name, which WordPress derives from the translatable menu title.

## [1.0.1] - 2026-11-30

First public release.

### Added
- Redesigned admin UI (brand-forward): theme of CSS custom properties scoped to the plugin's
  screens (`body.oais-screen`), 4px spacing base; Dashboard with KPI trends vs the previous
  period, visits by bot category, category + status markers in the leaderboard and activity
  feed; Settings rebuilt with a sticky section menu (General, robots.txt, Caching, Data, About).
- Real settings via the Settings API (`oblique_ai_scout_settings`): retention 7–365 days
  (used by the daily cleanup, still filterable) and IP storage `anonymize` / `none`.
- `Oblique_Logger::get_total_between()`, `get_bot_counts_since()`;
  `Oblique_Admin_Page::get_settings()`; `Oblique_Bot_Detector::get_needles()`,
  `get_status_counts()`; `Oblique_Robots_Checker::get_control_tokens()`.
- Bot registry `Oblique_Bot_Detector::get_bot_registry()`: needle => label, **category**
  (training, search, user, agent, preview, general) and **status** (official, legacy, reported).
  119 entries: 31 official, 4 legacy, 84 community-reported. Sources in `docs/bots.md`.
- `Oblique_Bot_Detector::get_bot_info()`, `get_category_labels()`, `get_bot_count()` and the
  `oblique_ai_scout_bot_info` filter. `oblique_ai_scout_bot_list` keeps its needle => label shape.
- Officially documented bots: Claude-Agent, Google-Agent, Google-GeminiNotebook, OAI-AdsBot,
  meta-webindexer, meta-externalads, Amzn-SearchBot, Amzn-User, bedrockbot, MistralAI-Training,
  MistralAI-Index, ExaSearchBot, ExaUser, ShapBot.
- Community-reported bots from ai.robots.txt (Moonshot/Kimi, Alibaba, Baidu, ByteDance, Tencent,
  Yandex, xAI, Exa, Tavily, Brave, Kagi, LAION and others).
- readme FAQ: bot matches are user-agent claims, not verification.
- `Oblique_Bot_Detector::get_bot_initials()`.
- `== External services ==` statement in readme.txt (none used).
- Developer tooling: `composer.json`, `phpcs.xml.dist`, `bin/bump-version.sh`,
  `bin/build-zip.sh`, GitHub Actions CI, `.distignore`, `.gitattributes`.
- WordPress.org directory assets in `.wordpress-org/` (icon, banners, screenshots) with
  their sources and `render.sh` in `bin/wporg-assets/`.
- `docs/` folder: architecture, development, testing, release process, roadmap, Pro strategy.

### Changed
- Dashboard "Delete selected" now runs before the numbers load, so totals update immediately.
- Inline `onclick="confirm()"` replaced by `data-confirm` handled in admin.js; the toast is an
  ARIA live region; the cache-exclusion list is built from officially documented user agents
  (it listed robots-only tokens before).
- Google-Extended and Applebot-Extended moved from the detector to the robots.txt checker
  (robots.txt-only control tokens; never sent as a User-Agent).
- Google-NotebookLM marked legacy ("former agent, supported until August 2026"); the current
  token is Google-GeminiNotebook. Claude-Web, Anthropic-AI and FacebookBot marked legacy.
- robots.txt status list now shows officially documented tokens (23).
- Dashboard footer and Settings "Bots Tracked" show the real count.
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

### Deprecated
- `Oblique_Bot_Detector::get_bot_favicon_domain()`. It now returns `''` and triggers
  `_deprecated_function()`; use `get_bot_initials()`. It will be removed in 2.0.0.

### Removed
- Identifiers not on any official page **and** not in ai.robots.txt: `chatgpt-browser`,
  `gemini-ai`, `bard-ai`, `xai-bot`, `mistral le chat`, `cohere-command`, `huggingface-bot`,
  `character-ai`, `groq-bot`, `together-bot`, `replicate-bot`, `runpod-bot`, `proratainc`,
  `apis-google`, `linkedinbot`.
- `chatgpt agent` and `claude-code`: listed by ai.robots.txt but absent from OpenAI's and
  Anthropic's official pages. Renaming them (e.g. to `chatgpt-agent`) would still not match a
  documented user agent.
- `notebooklm` (redundant with Google's own tokens).
- Google favicon images in the dashboard. Bot icons are now self-contained two-letter
  marks (CSS only, no image files), so the plugin makes **no external requests**.
- Duplicate copy of the bot signature list and the unused `get_bot_labels()` method.
- `oblique_ai_scout_favicon_domain` filter (nothing reads a favicon domain any more).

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

### Not added (on purpose)
- Generic tokens (`code`, `cursor`, `spider`, `operator`, `nbot`…): substring matching would flag
  normal browsers.
- General search crawlers (Googlebot, bingbot, Applebot, GoogleOther): not AI-specific; can be
  added with the `oblique_ai_scout_bot_list` filter.

## [1.0.0]

### Added
- Initial release: detection of 56+ AI crawlers, dashboard, Content Insights,
  CSV export, robots.txt checker, cache-plugin guidance, daily 90-day cleanup.

[Unreleased]: https://github.com/Oblique-Code/oblique-ai-crawler-monitor/compare/v1.0.1...HEAD
[1.0.1]: https://github.com/Oblique-Code/oblique-ai-crawler-monitor/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/Oblique-Code/oblique-ai-crawler-monitor/releases/tag/v1.0.0
