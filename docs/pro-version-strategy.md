# Pro Version Strategy (Freemius)

**Decision:** Pro is sold through **[Freemius](https://freemius.com)** (checkout, subscriptions,
licensing, automatic updates, EU VAT, as merchant of record).

This document covers how to add Pro without breaking WordPress.org guidelines and without
maintaining two separate codebases.

## 1. WordPress.org rules that shape the plan

From the [Detailed Plugin Guidelines](https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/):

| Guideline | What it means for us |
| --- | --- |
| #5 No trialware | The free plugin must be fully functional. No locked or time-limited features. **Premium code must not exist in the free zip.** Freemius's build strips it (section 3). |
| #7 No tracking without consent | The Freemius opt-in screen must stay opt-in, with "Skip" available. Never force it. |
| #8 No external executable code | Keep `is_org_compliant` at its default (true). This is required for WordPress.org acceptance. |
| #11 Don't hijack the admin | Upgrade prompts only on our own screens, dismissible, not nagging. |
| #1 GPL | Pro code is GPL as well. You sell updates, support and convenience. |
| Free features stay free | Never move an existing free feature into Pro. |

## 2. Model: one codebase, two builds

Freemius's standard approach (used here) is to keep a **single plugin codebase** containing
both free and premium code:

```
oblique-ai-crawler-monitor/  (private repo, full source)
        │  upload zip to Freemius ("Deploy")
        ▼
Freemius preprocessor
   ├─► oblique-ai-crawler-monitor-premium.zip   delivered to paying users via Freemius updates
   └─► oblique-ai-crawler-monitor.zip (free)    premium code stripped → you commit this to WordPress.org SVN
```

- Same slug, same tables, same settings. Upgrading free to Pro replaces the plugin in place and
  keeps all data.
- Freemius does **not** publish to WordPress.org. You download the generated free zip and
  commit it to SVN yourself (see versioning-and-release.md).

> ⚠️ **Repository visibility.** Once premium code is committed, the full-source repo must be
> **private**. The current GitHub repo (`Oblique-Code/oblique-ai-crawler-monitor`) is public. Before the
> first premium commit, either make it private, or keep it as a public mirror that receives only
> the generated free build.

Alternative: Freemius also supports **add-ons** (a separate plugin that extends free). That
keeps the public repo clean but needs a hook for everything Pro touches. Choose it only if
keeping the full source public matters more than a single codebase.

## 3. Writing premium code

The Freemius preprocessor removes code based on SDK calls and naming. It treats these as
annotations.

```php
// Premium-only block: removed entirely from the free build.
if ( oais_fs()->is__premium_only() ) {
	// Code that only exists in Pro (e.g. require the Pro module loader).
	require_once OBLIQUE_AI_SCOUT_PLUGIN_DIR . 'includes/pro/class-pro-loader__premium_only.php';
}

// Premium code that also requires an active, valid license / plan.
if ( oais_fs()->can_use_premium_code__premium_only() ) {
	Oblique_Pro_Alerts::init();
}

// Plan-specific.
if ( oais_fs()->is_plan__premium_only( 'agency' ) ) {
	Oblique_Pro_White_Label::init();
}
```

Rules (check spelling against the current [Freemius licensing docs](https://freemius.com/help/documentation/wordpress-sdk/software-licensing/)):
- **Whole files:** add `__premium_only` before the extension
  (`class-alerts__premium_only.php`), or list files and folders with the `@fs_premium_only` tag
  in the main plugin header. Recommended layout: put all Pro code in `includes/pro/` and list
  that folder under `@fs_premium_only`.
- **Never** assign a premium check to a variable (`$is_pro = oais_fs()->is__premium_only();`).
  The preprocessor only strips `if` blocks, so that code stays in the free build.
- **readme.txt:** wrap Pro-only sections in `fs_premium_only_begin` / `fs_premium_only_end`
  markers. JS and CSS support similar annotations.
- **After each deploy:** grep the generated free zip for `pro/`, `__premium_only` and Pro class
  names, and run Plugin Check on it. Treat any leak as a release blocker.
- Keep the internal hooks from section 5 anyway. They keep Pro code isolated in `includes/pro/`
  instead of being scattered through free files.

## 4. SDK integration (when it happens)

1. Create the product in the Freemius Developer Dashboard (type: plugin, slug
   `oblique-ai-crawler-monitor`, "has premium version"). Note the **product ID** and **public key**.
2. Install the SDK in `vendor/freemius/` (the location Freemius requires for WordPress.org
   submission), via Composer (`freemius/wordpress-sdk`) or a committed copy.
3. Add the init function. Prefix `oais_fs` is fine, since it is unique to this plugin.
   ```php
   if ( ! function_exists( 'oais_fs' ) ) {
   	function oais_fs() {
   		global $oais_fs;
   		if ( ! isset( $oais_fs ) ) {
   			require_once __DIR__ . '/vendor/freemius/start.php';
   			$oais_fs = fs_dynamic_init( array(
   				'id'                  => 'XXXXX',           // product ID
   				'slug'                => 'oblique-ai-crawler-monitor',
   				'premium_slug'        => 'oblique-ai-crawler-monitor-premium',
   				'type'                => 'plugin',
   				'public_key'          => 'pk_XXXXXXXX',
   				'is_premium'          => true,              // preprocessor flips this for the free build
   				'has_premium_version' => true,
   				'has_paid_plans'      => true,
   				'is_org_compliant'    => true,
   				'menu'                => array( 'slug' => 'oblique-ai-crawler-monitor' ),
   			) );
   		}
   		return $oais_fs;
   	}
   	oais_fs();
   	do_action( 'oais_fs_loaded' );
   }
   ```
   Copy the exact snippet from the dashboard; it generates the right flags.
4. **Never commit the secret key.** The sandbox snippet includes one; remove it before any
   deploy.
5. Move the uninstall logic onto Freemius's `after_uninstall` hook, so its uninstall feedback
   survey can run, and delete `uninstall.php`. WordPress skips the `uninstall` hook while
   `uninstall.php` exists, so keeping both breaks the survey.
6. Tooling changes needed the same day:
   - `.distignore` and `.gitattributes` currently exclude all of `/vendor`. Change them to
     exclude dev packages only and **ship `vendor/freemius/`**.
   - `phpcs.xml.dist`: exclude `vendor/freemius/*` (third-party code).
   - `uninstall`/`after_uninstall`: remove Freemius-related options only through the SDK.

### When to add the SDK: recommendation

Add it to the **free** plugin in **1.1.0**, during the evaluation period and before Pro exists.
The opt-in usage analytics and the **deactivation feedback survey** give you real numbers for
the go/no-go decision in [roadmap.md](roadmap.md). Paid plans can stay unpublished until Pro is
ready.

Trade-off: users see one opt-in screen after activation. It must be skippable, and if many
people skip it the data is thin.

## 5. Internal extension points (still worth adding to free)

Even with a single codebase, add these in 1.1–1.3 so Pro modules plug in cleanly and
third-party developers get them too:

| Hook | Type | Used by |
| --- | --- | --- |
| `oblique_ai_scout_loaded` | action | Pro loader |
| `oblique_ai_scout_hit_logged` | action `( $bot, $path, $ua, $ip )` | alerts, bot verification |
| `oblique_ai_scout_should_log` | filter `( bool, $bot, $path )` | rules and exclusions |
| `oblique_ai_scout_dashboard_sections` | action | Pro panels |
| `oblique_ai_scout_settings_sections` | action | Pro settings |
| `oblique_ai_scout_export_formats` | filter | JSON, PDF, scheduled exports |
| `oblique_ai_scout_days_to_keep` | filter (exists) | longer retention |

## 6. Feature split (proposal)

| Free (forever) | Pro |
| --- | --- |
| Detection of all bots (list keeps growing) | **Verified bots**: published IP ranges, reverse DNS and Web Bot Auth signatures (Google-Agent, Exa, ShapBot, Claude-Agent) to flag spoofed UAs |
| Dashboard, timeline, leaderboard, 30-day chart | Longer history, comparisons, custom ranges |
| Content Insights + Discovery Score | Per-post AI visibility reports and recommendations |
| CSV export | Scheduled email reports (PDF/CSV), white-label (Agency plan) |
| robots.txt status | robots.txt / llms.txt **editor** with per-bot presets |
| Retention up to 365 days (setting) | Unlimited retention and archiving |
| Cache exclusion guide | **Server log import** (Apache/Nginx/Cloudflare) to capture cache-hidden hits |
| | **AI referral traffic**: humans arriving from chatgpt.com, perplexity.ai, gemini, copilot |
| | Alerts (email, Slack, webhook) for new bots and spikes |
| | Multisite network dashboard |
| | Priority support |

### Plans (Freemius plan names = code names for `is_plan()`)

| Plan | Sites | Contents |
| --- | --- | --- |
| `pro` | 1 | all Pro features |
| `business` | 5 | + multisite network dashboard |
| `agency` | 25+ | + white-label reports |

Offer annual and lifetime. Freemius supports trials. A **trial of Pro** is allowed, because the
free plugin itself is never time-limited.

## 7. Fees

Freemius takes a revenue share that **decreases as monthly sales grow**, with gateway fees on
top and no monthly platform fee. Its own pages currently quote different starting rates for
WordPress products (about 3.8% + $0.50 base, or about 6.1% + $0.50 with the full WordPress
feature set). Confirm on the official pricing page before setting prices.

## 8. Upsell etiquette in free

- Freemius adds an "Upgrade" / "Pricing" submenu under Crawler Monitor. That, plus one small
  dismissible card on the dashboard, is the limit.
- No notices on other admin screens, no fake locked UI, no countdowns.
- Free support and reviews stay first-class.

## 9. Pro launch checklist

```
□ Free 1.1.0 shipped with Freemius SDK (opt-in) + internal hooks
□ Full-source repo private (or public repo receives free build only)
□ Pro code in includes/pro/, listed in @fs_premium_only
□ Freemius sandbox: purchase, activate, deactivate, expire, refund, upgrade free→premium,
  downgrade → data intact, features follow license state
□ Generated free zip: no premium code (grep), Plugin Check "No errors found"
□ Plans, prices, trial, refund policy, and the Freemius-hosted checkout tested in sandbox
□ Secret key absent from every committed file
□ Beta with 10–20 free users (Freemius beta channel)
□ Release: deploy to Freemius → release premium → commit free zip to WP.org SVN
```
