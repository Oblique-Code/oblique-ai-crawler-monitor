=== Oblique AI Crawler Monitor ===
Contributors: obliquecode, nurulanam
Tags: ai crawler, ai bots, bot tracking, robots.txt, llm
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See which AI bots and LLM crawlers (GPTBot, ClaudeBot, Perplexity) visit your site and what they read. Private: no external requests.

== Description ==

= Know exactly which AI bots crawl your content. =

Oblique AI Crawler Monitor is a lightweight, privacy-first WordPress plugin that monitors AI/LLM crawler activity on your site. No SaaS. No external data sharing. Pure WordPress.

= Why You Need This =

AI-powered search engines and content tools are crawling the web at scale. Know which bots visit your site, what pages they discover, and where your content blind spots are — all from one clean dashboard.

= Key Features =

* **110+ AI bots in 6 categories** — AI training crawlers, AI search crawlers, user-triggered fetchers, browser agents, social preview bots and general-purpose crawlers, each marked official (from the provider's own documentation) or community-reported
* **Live Dashboard** — Activity timeline, bot leaderboard, and trend chart for the last 7, 30 or 90 days in one view
* **Content Insights** — Discover which pages AI bots haven't found yet, with AI Discovery Scores
* **CSV Export** — Download your crawler logs any time
* **robots.txt Checker** — See which bots are allowed or blocked at a glance
* **Cache Setup Guide** — Auto-detects your caching plugin with exclusion instructions
* **Privacy First** — IP addresses anonymized or not stored at all (your choice), zero external API calls
* **Automatic Cleanup** — Daily cron prunes logs older than 90 days

= Supported AI Crawlers =

Officially documented by their providers: OpenAI (GPTBot, OAI-SearchBot, ChatGPT-User, OAI-AdsBot), Anthropic (ClaudeBot, Claude-SearchBot, Claude-User, Claude-Agent), Google (Google-CloudVertexBot, Google-GeminiNotebook, Google-Agent), Meta (meta-externalagent, meta-webindexer, meta-externalfetcher, meta-externalads, facebookexternalhit), Perplexity, Mistral, Amazon (Amazonbot, Amzn-SearchBot, Amzn-User, Bedrock), Common Crawl, DuckDuckGo, Ai2, Exa and Parallel.

Plus 80+ community-reported bots, including DeepSeek, xAI, Alibaba, Baidu, ByteDance, Moonshot and Cohere.

The robots.txt checker also covers Google-Extended and Applebot-Extended, which are robots.txt control tokens rather than crawlers.

= How It Works =

1. Install and activate
2. Bot visits are automatically detected on every frontend page load
3. Check the Crawler Monitor dashboard to see your activity timeline and bot leaderboard
4. Visit Settings to review robots.txt status and configure your cache

= Trademarks =

Crawler and company names (such as GPTBot/OpenAI, ClaudeBot/Anthropic, PerplexityBot/Perplexity and Google-Extended/Google) are trademarks of their respective owners. They are used only to identify the crawlers that visit your site. This plugin is not affiliated with or endorsed by any of them.

== Installation ==

1. Upload the `oblique-ai-crawler-monitor` folder to `/wp-content/plugins/`
2. Activate through the 'Plugins' menu
3. Click 'Crawler Monitor' in the admin sidebar

== Frequently Asked Questions ==

= Does this affect site performance? =

No. Detection runs a simple string match on the user agent header — only on frontend requests. No database queries on the frontend beyond the single insert.

= Are the detected bots verified? =

No. The plugin identifies bots by their user agent, which any client can fake. A visit labelled "GPTBot" means the request said it was GPTBot. Verifying the IP address or signature of a bot is planned for a future version.

= Where does my data go? =

Nowhere. All data stays in your WordPress database. No external APIs, no tracking pixels, no SaaS.

= My site is behind a proxy or CDN. Why do all visits show the same IP? =

The plugin stores the address that connected to your server, because forwarding headers such as X-Forwarded-For can be faked by anyone. Behind a load balancer, reverse proxy or CDN that address is the proxy's. Tell the plugin which addresses are your proxies, and it will read the visitor's address from the header they add:

`add_filter( 'oblique_ai_scout_trusted_proxies', function () { return array( '10.0.0.0/8' ); } );`

Use your proxy's real IP addresses or ranges. If it sends the standard `Forwarded` header instead, also add `add_filter( 'oblique_ai_scout_trusted_proxy_header', function () { return 'Forwarded'; } );`.

= How long is data retained? =

90 days by default. Choose anywhere from 7 to 365 days under Crawler Monitor → Settings; a daily cleanup removes older visits. Developers can also filter `oblique_ai_scout_days_to_keep`.

= Can I export the data? =

Yes. CSV export is available from the dashboard header.

= What are Content Insights? =

They identify published pages that AI bots have NOT visited. Each page gets an AI Discovery Score (0–100) based on content quality factors.

== External services ==

This plugin does not connect to any external service. Bot icons are generated locally, and the only HTTP request it makes is to your own site's `/robots.txt`.

== Screenshots ==

1. Dashboard — Activity timeline, metric banner, and bot leaderboard
2. Content Insights — Undiscovered pages with circular score gauges
3. Settings — robots.txt status, data management, and cache exclusion setup

== Changelog ==

= 1.1.0 =
* Security: CSV exports are safe to open in a spreadsheet. A forged user agent can no longer run as a formula.
* New: choose 7, 30 or 90 days on the dashboard. Totals, bot types, the chart and the leaderboard follow it.
* New: "Visits today" card, replacing "Visits, last 7 days".
* New: filter Recent Activity by bot type, and a Category column in the CSV export.
* New: choose which content types Content Insights checks.
* New: suggested text for your privacy policy.
* Changed: faster dashboard and Content Insights on large sites. Content Insights checks your 2,000 most recent posts.
* Fix: deleting log entries now lowers the dashboard totals too.

= 1.0.2 =
* Security: visitor IP addresses can no longer be faked with an X-Forwarded-For header. Sites behind a proxy or CDN can name it with the `oblique_ai_scout_trusted_proxies` filter.
* Fix: robots.txt status now understands `*` and `$` patterns and longest-match rules, as crawlers do.
* Fix: Content Insights no longer lists posts that were unpublished, made private or deleted in the last few hours.
* Fix: Content Insights used the database clock instead of the site's timezone.
* Dashboard and settings screens now use the full width of the screen.
* Fix: button icons are centred.
* The Documentation link in Settings now opens the plugin docs.
* Tested up to WordPress 7.2.

= 1.0.1 =
* Renamed to Oblique AI Crawler Monitor.
* New: redesigned dashboard: visit trends against the previous period, visits by bot type, and each bot's category and Official/Reported status.
* New: redesigned Settings page with a section menu and real settings: how long to keep logs (7–365 days) and whether to store visitor IP addresses.
* New: 110+ AI bots, each sorted into one of 6 categories (AI training, AI search, user-triggered fetcher, browser agent, social preview, general-purpose).
* New: every bot is marked official (from the provider's own documentation), legacy, or community-reported.
* New: officially documented bots added, including Claude-Agent, Google-Agent, Google-GeminiNotebook, Meta's meta-webindexer and meta-externalads, Amazon's Amzn-SearchBot and Amzn-User, MistralAI-Training and MistralAI-Index, ExaSearchBot and ShapBot.
* Changed: Google-Extended and Applebot-Extended are now only checked in robots.txt, because they never appear as a user agent. Google-NotebookLM is marked as legacy (replaced by Google-GeminiNotebook).
* Removed: 18 unverifiable or incorrect identifiers, such as "ChatGPT-Browser", "Claude-Code" and "Mistral Le Chat".
* The robots.txt status list now shows officially documented tokens.
* The bot count on the dashboard and settings pages is calculated from the actual list.
* Tested up to WordPress 7.1.
* Fix: daily cleanup removed only 1,000 rows per day, so busy sites kept data far beyond 90 days. It now clears all expired rows (in batches) and also prunes the daily totals table.
* Fix: 7-day and 30-day dashboard totals were shifted by the site's timezone offset.
* Fix: "x min ago" times in Recent Activity were wrong on sites not set to UTC.
* Fix: robots.txt status could show a blocked bot as "Allowed" when several bots had their own rules.
* New: the plugin icon (menu and page title) now uses the Oblique mark, with a small hover animation.
* Fix: notices from WordPress and other plugins appeared inside the plugin header, beside the page title. They now show below the header.
* Fix: "Copied!" toast never appeared after copying cache patterns.
* Fix: robots.txt check no longer disables TLS certificate verification.
* Removed use of deprecated `document.execCommand( 'copy' )` and `jQuery( document ).ready()`.
* Removed non-existent Domain Path header (translations load from WordPress.org).
* Code now passes WordPress Coding Standards 3 and PHPCompatibility (PHP 7.4+) checks.
* Bot icons are now built-in lettermarks: no more images loaded from Google, so the plugin makes zero external requests.
* Smaller plugin: removed a duplicated copy of the bot list.

= 1.0.0 =
* Initial release
* 56+ AI bot detection (OpenAI, Anthropic, Google, Meta, Perplexity, Mistral, DeepSeek, xAI, Amazon, and more)
* Single-page dashboard with activity timeline, bot leaderboard, and 30-day trend chart
* Content Insights with AI Discovery Scores
* CSV export with memory-safe batching
* robots.txt live status checker
* IP tracking with GDPR-friendly anonymization
* Cache plugin auto-detection (WP Rocket, LiteSpeed, W3 Total Cache, WP Super Cache)
* Daily auto-cleanup cron with 90-day retention
* Privacy-first: zero external API calls

== Upgrade Notice ==

= 1.1.0 =
Security fix for CSV exports. Also adds 7, 30 and 90-day dashboard ranges, a bot type filter and a choice of content types. Dashboard totals are rebuilt once from your log.

= 1.0.2 =
Security fix: visitor IP addresses could be faked with a request header. Behind a proxy or CDN, see the FAQ to keep logging real visitor IPs.

= 1.0.1 =
First public release: redesigned dashboard and settings, 110+ AI bots in 6 categories, tested with WordPress 7.1.

= 1.0.0 =
Initial release.

== License ==

Copyright (C) 2026 Oblique Code

This program is free software; you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation; either version 2 of the License, or (at your option) any later version.
