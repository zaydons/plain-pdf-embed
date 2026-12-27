# Zeeblefoon PDF Embed

[![Version](https://img.shields.io/wordpress/plugin/v/zeeblefoon-pdf-embed?label=version)](https://wordpress.org/plugins/zeeblefoon-pdf-embed/)
[![Tested up to](https://img.shields.io/wordpress/plugin/tested/zeeblefoon-pdf-embed?label=WordPress)](https://wordpress.org/plugins/zeeblefoon-pdf-embed/)
[![Active installs](https://img.shields.io/wordpress/plugin/installs/zeeblefoon-pdf-embed?label=active%20installs)](https://wordpress.org/plugins/zeeblefoon-pdf-embed/advanced/)

A bare-bones WordPress plugin that shows PDFs with the browser's built-in viewer, with a download link under them. It is also a drop-in replacement for the abandoned [Google Doc Embedder](https://wordpress.org/plugins/google-document-embedder/) (GDE) 2.6.4 for PDF files. Existing `[gview]` shortcodes keep working, without Google's viewer.

- `[plain_pdf file="…" width="100%" height="500px" save="1"]`, plus `[gview]` as an alias.
- PDF only. Any other file type renders nothing for visitors and a short notice for editors.
- No settings, options, database tables, JavaScript, tracking or remote requests.
- Classic Editor: adding a PDF from the Media Library inserts `[plain_pdf file="…"]`.
- PHP 8.1–8.6, WordPress 6.4 and later.

## Download

- **WordPress.org plugin page:** https://wordpress.org/plugins/zeeblefoon-pdf-embed/ (or in WordPress: **Plugins > Add New**, search for "Zeeblefoon")
- **Latest release zip:** https://downloads.wordpress.org/plugin/zeeblefoon-pdf-embed.zip
- **WordPress.org SVN repository:** https://plugins.svn.wordpress.org/zeeblefoon-pdf-embed/ (`trunk/`, release `tags/`, and the directory `assets/`)
- **GitHub releases:** https://github.com/zaydons/pdf-embedder/releases

Releases are published to SVN from this repository by the deploy workflow (see [Release process](#release-process)); do not commit to SVN by hand.

The user-facing documentation is [`readme.txt`](readme.txt), which is the WordPress.org directory page.

Zeeblefoon PDF Embed is a clean rewrite. Compatibility follows GDE 2.6.4 by Kevin Davis and Dan Lester (GPLv2).

## Repository layout

| Path | What it is |
| --- | --- |
| `zeeblefoon-pdf-embed.php` | The whole plugin |
| `readme.txt` | WordPress.org readme |
| `assets/` | WordPress.org directory banner and icon (rendered PNGs) |
| `assets-src/` | Editable SVG sources for the banner and icon |
| `bin/render-assets.mjs` | Renders `assets-src/*.svg` to the PNGs in `assets/` |
| `bin/take-screenshots.sh` | Takes the directory screenshots from the local wp-env site |
| `.distignore` | Files left out of the release zip and the SVN deploy |
| `bin/build.sh` | Builds `build/zeeblefoon-pdf-embed/` and `dist/zeeblefoon-pdf-embed.zip` |
| `tests/` | End-to-end tests against a local wp-env site |
| `.github/workflows/ci.yml` | `php -l` on PHP 8.1–8.6, PHPCS, and a build artifact |
| `.github/workflows/security.yml` | Security scans: Psalm taint analysis, Plugin Check, newest PHPCS rules |
| `.github/workflows/compat.yml` | Test suite on old, current and nightly WordPress, and the version check |
| `.github/workflows/deploy.yml` | Deploys release tags to WordPress.org SVN |
| `.github/workflows/readme-update.yml` | Pushes readme and artwork changes to WordPress.org without a release |
| `.github/dependabot.yml` | Weekly update pull requests for actions and development tools |
| `bin/check-versions.py` | Reports what is behind the newest WordPress and PHP releases |
| `bin/weekly-check.sh` | The weekly security and compatibility check |
| `bin/update-maintenance-issue.sh` | Opens, updates or closes the `maintenance` issue from a weekly report |
| `psalm.xml`, `tools/psalm/` | Psalm taint analysis config and its own Composer install (needs PHP 8.4) |
| `SECURITY.md` | How to report a vulnerability |

## Development setup

You need PHP 8.1+, Composer, Node.js 20+, and Docker (for the default wp-env runtime).

```bash
composer install
```

```bash
npm install
```

Start the local site at http://localhost:8888 (user `admin`, password `password`):

```bash
npm run env:start
```

`.wp-env.json` maps the **built** plugin (`build/zeeblefoon-pdf-embed`) into the site, so the site runs exactly what ships. After editing the plugin, run `npm run build` (the folder is updated in place). The config also installs Classic Editor and Plugin Check, and installs Google Doc Embedder 2.6.4 without activating it (GDE fatals if activated from WP-CLI, so the tests activate it from the Plugins screen).

Without Docker, wp-env can use the PHP installed on your computer and SQLite: add `--runtime=php` to wp-env commands (`npx wp-env start --runtime=php`). WP-CLI then runs outside wp-env, for example `php wp-cli.phar --path="$(npx wp-env status --runtime=php --json | jq -r .installPath)/php" …`. The test script handles this for you.

## Checks

Coding standards (WordPress Coding Standards and PHPCompatibilityWP):

```bash
vendor/bin/phpcs
```

Syntax check:

```bash
composer lint
```

Plugin Check, on the built plugin in the running wp-env site:

```bash
npm run plugin-check
```

Security scan (Psalm taint analysis, which needs PHP 8.4 or newer; run `composer install` first):

```bash
composer install -d tools/psalm
```

```bash
tools/psalm/vendor/bin/psalm --taint-analysis
```

What is out of date compared with the newest WordPress and PHP releases and the WordPress.org listing:

```bash
bin/check-versions.py
```

## Automation

Checks on every change run in GitHub Actions. The weekly check runs outside GitHub Actions, because GitHub pauses scheduled workflows in repositories without recent commits.

| When | Where | What it does |
| --- | --- | --- |
| Every push and pull request | CI workflow | `php -l` on PHP 8.1–8.6, PHPCS, build the zip |
| Pushes to `main`, pull requests, on demand | Security workflow | Psalm taint analysis (results also in the **Security** tab under Code scanning), Plugin Check on the shipped files against WordPress latest and trunk, PHPCS with the newest WordPress Coding Standards |
| Plugin or test changes on `main`, on demand | Compatibility workflow | The full test suite on the oldest supported WordPress with PHP 8.1, the newest WordPress with PHP 8.1, 8.3 and 8.6, and the WordPress nightly build, then `bin/check-versions.py` |
| Every Monday | Claude scheduled task | `bin/weekly-check.sh` (below), then `bin/update-maintenance-issue.sh` |
| Every week | Dependabot | Pull requests for newer GitHub Actions, Composer and npm development tools |
| Release tags | Deploy workflow | See the release process below |
| By hand | Update readme on WordPress.org workflow | Pushes `readme.txt` and `assets/` changes live without a release |

Results against WordPress trunk and nightly are early warnings: they never count as a failed check.

### Weekly check

`bin/weekly-check.sh` runs everything in one go and writes `build/weekly-report.md`:

1. `bin/check-versions.py`: a WordPress release past `Tested up to`, a PHP release missing from the CI matrices, or a readme or release not yet live on WordPress.org.
2. PHPCS with the newest WordPress Coding Standards release, installed in `build/latest-wpcs/` so the locked version is left alone.
3. Psalm taint analysis (in the `php:8.4-cli` Docker image when the local PHP is too old for Psalm).
4. The full test suite on the WordPress nightly build with the newest PHP release, on the oldest supported WordPress (newest release of the `Requires at least` branch) with PHP 8.1, and on the newest WordPress with the local PHP.
5. Plugin Check, updated to its newest version, on the newest WordPress.

It needs the same tools as the tests plus a running Docker daemon. It exits 0 when everything passed, 1 when something needs attention, and 2 when a check failed:

```bash
bin/weekly-check.sh
```

`bin/update-maintenance-issue.sh <pass|attention|fail> build/weekly-report.md` then keeps one GitHub issue labelled `maintenance` in step: it opens or updates the issue while something needs attention and closes it once everything passes.

To respond to a new WordPress release: check the weekly report shows the test suite passing on it, set `Tested up to` in `readme.txt` to the new version, push to `main`, then run **Update readme on WordPress.org** from the Actions tab. That workflow refuses to run if `Stable tag` is not the version already live, and the 10up action it uses stops if anything other than the readme and artwork changed since the last release.

## Running the tests

```bash
npm test
```

Or, without Docker:

```bash
WP_ENV_RUNTIME=php tests/run-tests.sh
```

`tests/run-tests.sh` builds the plugin, starts wp-env, creates fixtures (five PDFs of different sizes and a `.doc` in the Media Library, a `[plain_pdf]` test page in block markup and a `[gview]` test page in classic markup), then runs three passes:

1. **Classic Editor active**: front-end output for visitors and for an editor, `[gview]` and `[plain_pdf]` give identical output, the Media Library insert (driven in Chromium with Playwright) gives `[plain_pdf file="…"]` for a PDF and WordPress's normal link for a `.doc`.
2. **Block editor** (Classic Editor inactive): the same front-end checks.
3. **GDE 2.6.4 active alongside**: `[plain_pdf]` still works, `[gview]` is left to GDE, the admin notice shows, nothing fatal.

Each pass logs every outbound request through `pre_http_request` (`tests/mu-plugins/`) and requires none while our shortcodes render. The run fails on any PHP notice, warning or deprecation from the plugin (WP_DEBUG is on). Fetched pages and logs are kept in `tests/output/`.

Playwright must be installed where Node can `require('playwright')`, with Chromium.

### Other PHP and WordPress versions

`tests/php-shim/php` stands in for `php` and runs it in the official `php:<version>-cli` Docker image. With the PHP runtime, it runs the site and WP-CLI on that PHP version:

```bash
PHP_VERSION_UNDER_TEST=8.1 PATH="$PWD/tests/php-shim:$PATH" WP_ENV_RUNTIME=php tests/run-tests.sh
```

For another WordPress version, set `WP_ENV_CORE`. Destroy the site first when going to an older version:

```bash
npx wp-env destroy --runtime=php
```

```bash
WP_ENV_CORE=https://wordpress.org/wordpress-6.4.15.zip PHP_VERSION_UNDER_TEST=8.1 PATH="$PWD/tests/php-shim:$PATH" WP_ENV_RUNTIME=php tests/run-tests.sh
```

## Release process

1. If you changed the artwork, edit `assets-src/banner.svg` or `assets-src/icon.svg` and run `node bin/render-assets.mjs` to rebuild `banner-772x250.png`, `banner-1544x500.png`, `icon-128x128.png` and `icon-256x256.png`. It needs Playwright with Chromium and the Inter and JetBrains Mono fonts. The deploy workflow refuses to run if any of the original placeholder images come back. To update the directory screenshots (`assets/screenshot-1.png` to `-3.png`, captioned in the `== Screenshots ==` section of `readme.txt`), run `bin/take-screenshots.sh` (or `WP_ENV_RUNTIME=php bin/take-screenshots.sh`). It builds a sample PDF, creates demo pages in the local wp-env site, and captures them with Chromium's built-in PDF viewer.
2. Bump the version in three places: the `Version:` header and `ZEEBLEFOON_VERSION` in `zeeblefoon-pdf-embed.php`, and `Stable tag:` in `readme.txt`. Add a `== Changelog ==` entry and an `== Upgrade Notice ==` if useful. Update `Tested up to:` when a new WordPress major version is out (the weekly check opens a `maintenance` issue when it is).
3. Run `vendor/bin/phpcs`, `npm test` and `npm run plugin-check`.
4. Merge to `main`, then tag the release with the bare version number: on GitHub, **Releases > Draft a new release** with a new tag such as `1.2.3` on `main`, or from a terminal as below. The deploy workflow only runs for tags like `1.2.3`.

```bash
git tag 1.0.0
```

```bash
git push origin 1.0.0
```

5. `.github/workflows/deploy.yml` checks that the tag, `Version`, `ZEEBLEFOON_VERSION` and `Stable tag` match, then uses [10up/action-wordpress-plugin-deploy](https://github.com/10up/action-wordpress-plugin-deploy) to commit to SVN `trunk`, create `tags/<version>`, sync `assets/`, and attach the zip to a GitHub release.

The workflow needs two repository secrets (Settings > Secrets and variables > Actions): `SVN_USERNAME` (your WordPress.org username) and `SVN_PASSWORD` (the SVN password set on your WordPress.org profile). They are never stored in the repository.

The first version must be submitted by hand at https://wordpress.org/plugins/developers/add/ by uploading `dist/zeeblefoon-pdf-embed.zip` (`npm run build`). The deploy workflow can only be used once the plugin is approved and the SVN repository exists.

## License

GPLv2 or later.
