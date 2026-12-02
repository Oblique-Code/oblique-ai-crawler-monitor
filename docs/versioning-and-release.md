# Versioning & Release Process

## Semantic Versioning: `MAJOR.MINOR.PATCH`

| Bump | When | Examples |
| --- | --- | --- |
| **PATCH** `1.0.x` | bug fixes, security fixes, new bot signatures, text or translation fixes | fix a timezone bug, add a new crawler UA |
| **MINOR** `1.x.0` | new backwards-compatible features, new hooks, new settings, raising minimum WP/PHP | configurable retention, REST API, Pro extension points |
| **MAJOR** `x.0.0` | breaking changes: hook removed or renamed, data format change without migration, feature removed | renaming `oblique_ai_scout_bot_list` |

Rules:
- Never re-release a version number. Once `1.0.1` is tagged, any change is `1.0.2`.
- Deprecate before removing. Keep the old hook and call `_deprecated_hook()` for at least one
  MINOR release, then remove it in the next MAJOR.
- Announce a raise of the minimum WordPress or PHP version one release ahead, in the readme
  Upgrade Notice.
- Pre-releases for testers: `1.1.0-beta.1`. Give these out as a GitHub release zip only.
  Never set one as the WordPress.org Stable tag.

## Where the version lives

| Location | Value | Changed by |
| --- | --- | --- |
| `oblique-ai-crawler-monitor.php` header `Version:` | plugin version | `bin/bump-version.sh` |
| `OBLIQUE_AI_SCOUT_VERSION` constant | plugin version (used for asset cache-busting) | `bin/bump-version.sh` |
| `readme.txt` `Stable tag:` | plugin version | `bin/bump-version.sh` |
| `OBLIQUE_AI_SCOUT_DB_VERSION` constant | **schema** version | by hand, only when the tables change |
| `readme.txt` `Tested up to:` | WP major.minor (for example `7.1`) | by hand, after the compatibility pass |
| `readme.txt` `Requires at least:` / `Requires PHP:` | minimums | by hand. Keep the header and `phpcs.xml.dist` in sync |
| `CHANGELOG.md` and the readme `== Changelog ==` | release notes | by hand |

`bin/build-zip.sh` refuses to build if `Version` and `Stable tag` differ.

### Database schema versions

`OBLIQUE_AI_SCOUT_DB_VERSION` is independent of the plugin version. When you change a
`CREATE TABLE` statement:
1. Set `OBLIQUE_AI_SCOUT_DB_VERSION` to the plugin version that introduces the change.
2. `dbDelta()` handles added columns and indexes. For renames or data moves, add a versioned
   migration in `oblique_ai_scout_maybe_upgrade_db()` with
   `if ( version_compare( $installed, '1.2.0', '<' ) ) { … }`.
3. Migrations must be idempotent and batched for large tables.
4. Test upgrades from the **oldest** supported version, not only the previous one.

## Changelog

- `CHANGELOG.md` is the full developer changelog ([Keep a Changelog](https://keepachangelog.com/)
  format: Added / Changed / Deprecated / Removed / Fixed / Security). Add entries under
  `## [Unreleased]` in the same PR as the change.
- The readme.txt `== Changelog ==` is a short, user-facing version of the same list. Keep the
  last 5–10 releases there. Older entries can move to a `changelog.txt`.
- The readme `== Upgrade Notice ==` is one line per release, under 300 characters, shown on
  the Updates screen. Write it for anything security-related or behaviour-changing.

## Release checklist

```
□ 1. main is green in CI
□ 2. Move CHANGELOG.md "Unreleased" items under "## [x.y.z] - YYYY-MM-DD"; update compare links
□ 3. Add "= x.y.z =" to the readme Changelog (+ Upgrade Notice if useful)
□ 4. bin/bump-version.sh x.y.z          (exits non-zero if a changelog entry is missing)
□ 5. If the schema changed: OBLIQUE_AI_SCOUT_DB_VERSION + migration
□ 6. composer lint
□ 7. bin/build-zip.sh  →  compatibility pass + manual QA on the zip (docs/testing.md)
□ 8. Plugin Check on the zip: "No errors found"
□ 9. Open a PR, CI green, merge to main
□ 10. GitHub → Releases → new release, tag vx.y.z on main, paste changelog → Publish
□ 11. deploy.yml pushes to WordPress.org SVN and attaches the zip (watch the Actions tab)
□ 12. Within 24h: check the WP.org support forum and the debug logs of a real site
```

## Release flow once Freemius is integrated

When Pro (Freemius) exists, **Freemius generates the free zip** from the full source, and
step 10 of the checklist changes:

```
bin/build-zip.sh                         → full-source zip (free + premium code)
Freemius Dashboard → Deployment → upload → Freemius builds the premium + free packages
Download the generated FREE zip
  □ grep it for "pro/", "__premium_only", Pro class names → must find nothing
  □ Plugin Check on it → "No errors found"
Freemius: "Release" the version (premium users get the update)
Commit the generated FREE zip contents to WordPress.org SVN trunk/ + tags/x.y.z/
```

- Free and premium share **one version number**. Every release goes to both channels, even if
  only one side changed.
- Release premium and free on the same day so the versions don't drift.
- The 10up GitHub deploy action (Option A below) must take the **Freemius-generated free
  zip**, not the repo contents. Until that is automated, use Option B.
- Freemius can also deploy from a GitHub integration or its API. Either is fine, as long as
  the free zip still passes the leak check and Plugin Check before it reaches SVN.

## Deploying to WordPress.org (SVN)

WordPress.org hosts plugins in Subversion. Git stays the source of truth; SVN is only for
distribution.

```
https://plugins.svn.wordpress.org/oblique-ai-crawler-monitor/
  trunk/          latest code (contents of the release zip)
  tags/1.0.1/     immutable copy of each release; "Stable tag" points here
  assets/         banner-772x250.png, banner-1544x500.png, icon-128x128.png,
                  icon-256x256.png, screenshot-1.png … (NOT inside the plugin zip)
```

### Option A: automated (set up, recommended)

`.github/workflows/deploy.yml` deploys automatically when a **GitHub Release is published**:

1. Checks that the release tag (`v1.0.2` → `1.0.2`), the plugin `Version:` and the readme
   `Stable tag:` all match. It stops if they don't.
2. Uses [`10up/action-wordpress-plugin-deploy`](https://github.com/10up/action-wordpress-plugin-deploy)
   to copy the files (minus `.distignore`) to SVN `trunk/`, create `tags/1.0.2/`, and sync
   `.wordpress-org/` to SVN `assets/`.
3. Attaches the generated zip to the GitHub Release.

**One-time setup** (after the plugin is approved and the SVN repo exists):
- GitHub → repo **Settings → Secrets and variables → Actions → New repository secret**:
  - `SVN_USERNAME`: your WordPress.org username (one with commit access to the plugin)
  - `SVN_PASSWORD`: your **SVN password**. This is not your login password. Create it at
    profiles.wordpress.org → Edit Profile → **Account & Security** → SVN password.
- Optional: Actions → "Deploy to WordPress.org" → **Run workflow** with *dry run* ticked, to
  test the credentials and see what would change without committing.

**Releasing:** finish the checklist steps 1–9 (merged to `main`), then on GitHub go to
**Releases → Draft a new release**, create the tag `vX.Y.Z` on `main`, paste the changelog
section, and click **Publish**. The workflow does the rest. Watch it in the Actions tab;
WordPress.org shows the update within about 15 minutes.

**Plugin directory images** go in `.wordpress-org/` (never in the zip): `icon-128x128.png`,
`icon-256x256.png` (or `icon.svg`), `banner-772x250.png`, `banner-1544x500.png`,
`screenshot-1.png` … `screenshot-3.png` (numbered to match the readme's `== Screenshots ==`).

### Option B: manual

```bash
svn co https://plugins.svn.wordpress.org/oblique-ai-crawler-monitor svn-oais
rsync -a --delete --exclude-from=.distignore ./ svn-oais/trunk/
cd svn-oais
svn add --force trunk && svn status | grep '^!' | awk '{print $2}' | xargs -r svn rm
svn cp trunk tags/1.0.1
svn ci -m "Release 1.0.1"
```

### Readme-only updates (for example a new "Tested up to")

Change `readme.txt` in **both** `trunk/` and `tags/<current stable>/` and commit. WordPress.org
reads the readme from the Stable tag. You do not need a new version.

## Support policy

- Support the latest three WordPress major/minor versions, and test against the current one
  before each release.
- Support every PHP version that WordPress core still supports. Raise `Requires PHP` only in a
  MINOR release with an Upgrade Notice.
- Security fixes: release a PATCH as soon as possible, describe it as a "security fix" in the
  changelog without exploit details, and report it to plugins@wordpress.org if needed.
