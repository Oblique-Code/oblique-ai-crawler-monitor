# Development Guide

## Setup

Requirements: PHP 7.4+ (8.3 recommended), Composer, WP-CLI, and a local WordPress install
(LocalWP, wp-env, DDEV, or a plain LAMP stack).

```bash
git clone https://github.com/Oblique-Code/oblique-ai-crawler-monitor.git
cd oblique-ai-crawler-monitor
composer install
# Use a copy or a symlink in a test site's wp-content/plugins/.
# Never test against a production site.
```

Enable debugging in the test site's `wp-config.php`:

```php
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', true );      // wp-content/debug.log
define( 'WP_DEBUG_DISPLAY', false );
define( 'SCRIPT_DEBUG', true );
```

> ⚠️ Do not run `wp plugin deactivate --uninstall` or "Delete" on a **symlinked** plugin.
> WordPress removes the plugin directory, which is your working copy. Use a copied build for
> uninstall tests.

## Branching

| Branch | Purpose |
| --- | --- |
| `main` | always releasable; every commit passes CI |
| `feature/<short-name>` | new features, merged by pull request |
| `fix/<short-name>` | bug fixes |
| `release/x.y.z` | optional, only when a release needs stabilisation time |

Use [Conventional Commits](https://www.conventionalcommits.org/) (`feat:`, `fix:`, `chore:`,
`docs:`, `refactor:`). They map directly onto SemVer and the changelog.

## WordPress guidelines checklist (every PR)

### Coding standards
- [ ] `composer lint` passes: WordPress Coding Standards 3.x plus PHPCompatibilityWP (PHP 7.4+).
- [ ] Every function, class, hook, option, transient, constant and global variable is prefixed
  (`oblique_ai_scout_`, `Oblique_`, `OBLIQUE_AI_SCOUT_`, `$oblique_`).
- [ ] Every file starts with an `ABSPATH` guard (`uninstall.php` uses `WP_UNINSTALL_PLUGIN`).
- [ ] DocBlocks on every function and hook, with `@since` on new public hooks.

### Security
- [ ] **Sanitize early:** every `$_GET`, `$_POST` and `$_SERVER` value goes through
  `wp_unslash()` and then `sanitize_text_field()`, `absint()` or similar.
- [ ] **Escape late:** every output uses `esc_html()`, `esc_attr()`, `esc_url()` or
  `wp_kses_post()`, including translated strings (`esc_html__()`).
- [ ] **Nonces:** every state-changing form or link calls `check_admin_referer()` or
  `wp_verify_nonce()`.
- [ ] **Capabilities:** `current_user_can( 'manage_options' )` comes before any privileged
  action, not just before rendering.
- [ ] **SQL:** all variable SQL uses `$wpdb->prepare()`. Table names come only from
  `$wpdb->prefix`. Use `$wpdb->esc_like()` for LIKE.
- [ ] Never use `sslverify => false`, `eval`, `extract`, `create_function`, `base64_decode` on
  input, or remote code execution.

### WordPress.org plugin directory rules
- [ ] GPLv2-or-later code and assets only. Third-party libraries must be GPL-compatible.
- [ ] Any new external service must be listed under `== External services ==` in readme.txt:
  what is sent, when, and links to the terms and privacy policy.
- [ ] No tracking or phone-home without explicit opt-in consent.
- [ ] No obfuscated or minified-only code. If you ship minified JS, also ship the source.
- [ ] Admin notices must be dismissible and limited to the plugin's own screens.
- [ ] Load JS and CSS only on the plugin's own admin pages (see `enqueue_assets()`).
- [ ] Every admin screen puts `<hr class="wp-header-end">` right after its header block.
  Otherwise WordPress moves all notices next to the first `<h1>`, inside our flex header.
- [ ] Do not bundle libraries WordPress already ships (jQuery and others). Declare them as
  dependencies instead.

### Internationalisation
- [ ] All user-facing strings use the `oblique-ai-crawler-monitor` text domain.
- [ ] Strings with placeholders have a `/* translators: */` comment.
- [ ] No `load_plugin_textdomain()` is needed. Since WP 4.6, WordPress.org loads translations
  for the plugin automatically. Add a `Domain Path` header only if you ship a `/languages`
  folder.

## No-deprecated-code policy

Run `composer lint` before every commit. The `WordPress.WP.DeprecatedFunctions`,
`DeprecatedClasses` and `DeprecatedParameters` sniffs are checked against
`minimum_wp_version` in `phpcs.xml.dist`, and PHPCompatibility flags PHP features that are
removed or deprecated across 7.4 and later.

When a WordPress release comes out, also:
1. Read the "Deprecated" section of the release's **Field Guide** on make.wordpress.org/core.
2. Run the plugin with `WP_DEBUG` on and check `debug.log` for `_deprecated_function`,
   `_deprecated_hook` and `_doing_it_wrong` notices.
3. Update WPCS (`composer update`) so the sniffs know about new deprecations.

Patterns already replaced. Do not reintroduce them:

| Avoid | Use |
| --- | --- |
| `current_time( 'timestamp' )` | `time()` with `wp_date()`; `current_time( 'mysql' )` for storage |
| `strtotime( $local_mysql_datetime )` vs `time()` | `date_create( $local_datetime, wp_timezone() )->getTimestamp()` |
| `mysql2date( 'U' )` / `mysql2date( 'G' )` | same as above. Both **add the timezone offset** (core says "should never be used") |
| `date()` for display | `wp_date()` |
| `jQuery( document ).ready( fn )` | `jQuery( fn )` |
| `document.execCommand( 'copy' )` | `navigator.clipboard.writeText()`, with a select-text fallback |
| `sslverify => false` | default TLS verification |

### Dates and times
- Store `hit_at` with `current_time( 'mysql' )`, which is site-local. Everything that compares
  against it must also use site-local time: `wp_date( 'Y-m-d H:i:s', time() - N )`.
- Do not use SQL `NOW()` for cut-offs. MySQL's server time zone usually differs from the
  site's.

## Keeping the zip small

The release zip is about 30 KB. Keep it that way:
- **No images, fonts or icon libraries in the plugin.** Use Dashicons (bundled with WordPress),
  CSS, or inline SVG. Bot icons are CSS lettermarks (`get_bot_initials()`).
- **No external dependencies.** Use WordPress core APIs and the scripts it bundles (jQuery
  only, and only if needed). No CDN requests, no Composer runtime packages.
- **Do not minify.** WordPress.org requires readable source, and shipping a `.min` file next to
  it doubles the size.
- WordPress.org **banner, icon and screenshots** go in SVN `/assets` (or `.wordpress-org/`
  in git). They are never inside the plugin zip.
- `bin/build-zip.sh` prints the zip size. Investigate anything above 100 KB.
- Planned exception: `vendor/freemius/` (about 1 MB) once the Freemius SDK ships. It is
  required by Freemius and is the only allowed dependency.

## Free vs premium code (Freemius)

Pro is built from this same codebase. Freemius's preprocessor strips premium code to produce
the free WordPress.org build. Full rules are in [pro-version-strategy.md §3](pro-version-strategy.md).
The short version:
- Pro code lives in `includes/pro/` (listed under `@fs_premium_only`) or in
  `*__premium_only.php` files.
- Gate it with `if ( oais_fs()->can_use_premium_code__premium_only() ) { … }`. Use a direct
  `if`, **never** a variable.
- Free code must work fully with the Pro folder deleted. Test this by running the generated
  free zip.
- Never commit the Freemius **secret key**.

## Adding a new bot

1. Add `'needle' => array( 'Label', 'category', 'status' )` to `get_bot_registry()` in
   `class-bot-detector.php`, the single list. Record the source in [bots.md](bots.md); "official"
   requires the provider's own page.
2. Put more specific needles **before** generic ones. The first match wins.
3. If the vendor publishes a robots.txt token, add it to `Oblique_Robots_Checker::$bot_ua_map`.
4. Nothing to do for the icon. The dashboard shows the first two letters of the label.
5. Add it to the cache-exclusion pattern list in `views/settings.php` if it is a major crawler.
6. Record it in the changelog under `Added`.

Use only UA tokens the vendor publishes in its own documentation, or that the community
[ai.robots.txt](https://github.com/ai-robots-txt/ai.robots.txt) list (`robots.json`) records
with an operator. Matching is a **substring** test, so never add a generic word (`code`,
`spider`, `agent`, `dot`…): it would match ordinary browsers. Keep general search crawlers
(Googlebot, bingbot, Applebot) out; they are not AI-specific.

Before committing, run the shadowing and false-positive checks: every needle lowercase, no
earlier needle contained in a later one, and none matching normal Chrome, Safari, Firefox,
Edge, Googlebot or bingbot user agents.
