# Oblique AI Crawler Monitor — Project Documentation

Internal documentation for maintaining, testing, releasing and growing Oblique AI Crawler Monitor (slug `oblique-ai-crawler-monitor`).
These docs live in the Git repository only. They are excluded from the release zip
(see `.gitattributes` / `.distignore`).

| Document | Read it when you… |
| --- | --- |
| [bots.md](bots.md) | add, verify or recategorise a bot; sources for every official token |
| [architecture.md](architecture.md) | need to understand how the plugin works: files, request flow, database, hooks |
| [development.md](development.md) | set up a dev environment or write code (WordPress guidelines, security, no-deprecated policy) |
| [testing.md](testing.md) | test against a new WordPress/PHP version or before a release |
| [versioning-and-release.md](versioning-and-release.md) | bump a version, write a changelog, tag and ship to WordPress.org |
| [roadmap.md](roadmap.md) | plan the next free releases and the 2–3 month evaluation before Pro |
| [pro-version-strategy.md](pro-version-strategy.md) | build Pro with **Freemius** (one codebase, premium code stripped from the free build) within WordPress.org rules |

## Current status

| | |
| --- | --- |
| Current version | 1.0.1 |
| Requires WordPress | 5.8+ |
| Tested up to | 7.1 (verified on 7.1.5) |
| Requires PHP | 7.4+ (syntax checked through PHP 8.4 in CI) |
| Coding standard | WordPress Coding Standards 3.x, PHPCompatibilityWP: clean |
| Plugin Check (WP.org) | No errors on the release build |

## Quick commands

```bash
composer install                 # dev tools (PHPCS, WPCS, PHPCompatibility)
composer lint                    # coding standards + deprecated-function check
composer lint:fix                # auto-fix formatting
bin/bump-version.sh 1.0.2        # bump version in every place it is declared
bin/build-zip.sh                 # build/oblique-ai-crawler-monitor-<version>.zip from HEAD
```
