<div align="center">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="media/readme/logo-light.svg">
  <img src="media/readme/logo.svg" alt="SMCstylus" width="72">
</picture>

# JS Bundler

**A Magento 2 performance module that bundles the RequireJS modules each page type really loads into one file per theme, locale and page type, built in PHP, protected by SRI and with a safe fallback to the normal scripts. A Node-free replacement for MageSuite Magepack.**

[![Magento](https://img.shields.io/badge/Magento-2.4.6--p6%20–%202.4.6--p15%20tested-EE672F?logo=magento&logoColor=white)](#requirements)
[![PHP](https://img.shields.io/badge/PHP-8.1%20–%208.4-777BB4?logo=php&logoColor=white)](#requirements)
[![License: MIT](https://img.shields.io/badge/License-MIT-2ea44f)](LICENSE)
![i18n](https://img.shields.io/badge/i18n-en%20·%20fr%20·%20ro-0a7bbb)

[What it does](#what-it-does) · [Requirements](#requirements) · [Install](#install) · [Features](#features) · [Configuration](#configuration)

<br>

<a href="media/readme/status.png"><img src="media/readme/status.png" alt="The Status page: for each theme and locale, every page type with its state, size, estimated gzip size, module count and build and collect dates, plus the Collect, Build and Clear bundles buttons" width="900"></a>

<sub>The Status page: current bundles per theme, locale and page type (demo store).</sub>

</div>

---

## What it does

A Magento page loads hundreds of small scripts. Bundling them cuts the requests, but a bundle that is missing, old or altered must never break the page, and a build step that runs Node and a browser on the server is one more thing to maintain and to attack. JS Bundler builds the bundles in PHP at the end of the static content deploy, serves them only when they match the current deploy, and lets the browser fall back to the normal scripts when anything is wrong.

| | |
|---|---|
| 📦 **One file per page type** | A common bundle plus one for CMS, category, product, cart and (off by default) checkout pages, for every theme and locale. File names carry a content hash. |
| 🛡️ **Safe fallback** | A bundle that is missing, empty, stale, refused by SRI or answered with an error makes RequireJS load the modules one by one. |
| 🔐 **SRI** | Bundle hashes go to Magento's SRI store; preload links on payment pages carry `integrity`. |
| 🔎 **Lists from real pages** | A collector visits one example page of each type and records the modules it really loads; export the list on staging, import it on production. |
| 🧰 **No Node, no `exec`** | Builds in PHP inside Magento, writes only below `pub/static/.../smcjsbundler/` and in the database. |

### The admin screens

<a href="media/readme/collect.png"><img src="media/readme/collect.png" alt="The Collect page: choose a store view, list the pages to visit or let the module propose them, then collect" width="900"></a>

<sub>The Collect page: one example page per type, visited in a popup.</sub>

<a href="media/readme/help.png"><img src="media/readme/help.png" alt="The Help page: a guide for shop owners with a table of contents, the version badge and Configure and About buttons" width="900"></a>

<sub>The Help page: the guide for shop owners, inside the admin.</sub>

## Requirements

- Magento Open Source / Adobe Commerce 2.4.6-p6 or later (the first 2.4.6 patch with the SRI classes of `Magento_Csp`; tested up to 2.4.6-p15)
- PHP 8.1 – 8.4 (tested on 8.1)
- [SMCstylus Main Core](https://github.com/smcstylus/magento2-main-core) 1.18.0 or later

## Install

### Prerequisites

A working Magento 2.4.6-p6+ shop managed with Composer (`composer --version`, `bin/magento --version`). Nothing else is needed on the server: no Node, no browser.

### Install the module

```bash
composer require smcstylus/module-js-bundler
bin/magento module:enable SMCstylus_JsBundler
bin/magento setup:upgrade
bin/magento setup:di:compile                 # production mode
bin/magento setup:static-content:deploy -f <locales> --theme <Vendor/theme>   # builds the bundles at the end
bin/magento cache:flush
```

Composer also installs SMCstylus Main Core. Without Composer, copy the module to `app/code/SMCstylus/JsBundler` and Main Core to `app/code/SMCstylus/MainCore`, then run the same `bin/magento` commands.

### First run

1. **SMCstylus Tools → JS Bundler → Collect Module Lists** on your staging store, or import a list exported from there (a fresh install has no list, so the first deploy builds nothing; that is expected).
2. **Status**: check that the bundles are *Current*.
3. **Stores → Configuration → SMCstylus → JS Bundler → General → Enabled = Yes**, then `bin/magento cache:flush`.

### Update

```bash
composer update smcstylus/module-js-bundler smcstylus/module-main-core
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento setup:static-content:deploy -f <locales> --theme <Vendor/theme>
bin/magento cache:flush
```

## Features

- **Build:** automatically at the end of `setup:static-content:deploy`, with `bin/magento smcjsbundler:build [--theme Vendor/theme] [--locale en_US]`, or with the Build button on the Status page. A failed build never fails the deploy; it leaves the pages on plain RequireJS and tells the admin. The previous generation of files is kept for cached pages.
- **Module lists from real pages:** the Collect page opens one example page of each type in a popup and records the modules it loads (signed short-lived token, validated against the files that exist). **Export** the list as JSON and **import** it elsewhere. The list can also be edited by hand (always include / never bundle).
- **Prefetch hints** for the bundles of the current page (optional high-priority preload) and for the likely next page (category to product, product to cart).
- **Tracking stays clean while collecting:** pages opened by the collector tell Main Core's `Tracking\Suppression` switch, so SMCstylus Google Tag Manager 1.1.0 and Magento's native Google Analytics send nothing for them. Other trackers are not controlled.
- **Build event:** `smcjsbundler_build_after` is dispatched once per build with `files` (bundle and config files written) and `deleted` (older-generation files removed), paths relative to `pub/static`; not dispatched when the build fails.
- **Status page** (SMCstylus Tools → JS Bundler): theme × locale × page type with state (current, stale, missing, empty), size (raw and estimated gzip), modules, dates, the last build report, and warnings when the list is old.
- **Help page** in the admin with the same guide for shop owners.

### Deploy notes: switching from Magepack

Keep MageSuite Magepack installed and enabled during the switch; only turn its setting off, so a rollback is a setting flip.

1. Check the JS Bundler list is in place (collected or imported) and `dev/js/merge_files` and `dev/js/enable_js_bundling` are 0.
2. `bin/magento config:set dev/js/enable_magepack_js_bundling 0` and `bin/magento cache:flush` (purge any full-page or CDN HTML cache, so no cached page points at files the deploy removes).
3. Install JS Bundler as above, deploy the static content without the `magepack bundle` step, check **Status**, then `bin/magento config:set smc_jsbundler/general/enabled 1` and flush.
4. Rollback: `smc_jsbundler/general/enabled` 0, `dev/js/enable_magepack_js_bundling` 1, run `magepack bundle` again, flush.

Leave **Checkout** off unless you test it: with it off, JS Bundler emits nothing on the checkout and on every payment (SRI) page.

## Configuration

<a href="media/readme/settings.png"><img src="media/readme/settings.png" alt="The module settings under Stores, Configuration, SMCstylus, JS Bundler: enabled, page types, bundle options and collecting lists" width="900"></a>

<sub>The settings: Stores > Configuration > SMCstylus > JS Bundler.</sub>

**Stores → Configuration → SMCstylus → JS Bundler**

| Setting | Default |
| --- | --- |
| Enabled | No |
| Page types: CMS / Category / Product / Cart | Yes |
| Page types: Checkout | No |
| Common Bundle Threshold (0 = all enabled page types except checkout) | 0 |
| Minify Bundles | No |
| Preload Bundles (No = prefetch hints) / Prefetch Bundles of Other Page Types | No / Yes |
| Collect URLs, Always Include Modules, Never Bundle Modules | empty |

## What it does not do

It does not watch other JavaScript files for changes, does not touch CSS or images, does not defer third-party scripts and does not replace RequireJS.

## Uninstall

```bash
bin/magento module:disable SMCstylus_JsBundler
composer remove smcstylus/module-js-bundler
bin/magento setup:upgrade
```

Left behind: the tables `smcstylus_jsbundler_*`, the settings under `smc_jsbundler/*` and the folders `pub/static/frontend/*/*/*/smcjsbundler/` (removed by the next static content deploy). Drop the tables and delete the settings by hand to remove every trace.

## Where things are

- **SMCstylus Tools → JS Bundler**: Status, Collect Module Lists, Settings, About, Help
- **Stores → Configuration → SMCstylus → JS Bundler**
- Files: `pub/static/frontend/<Vendor>/<theme>/<locale>/smcjsbundler/`
- Command: `bin/magento smcjsbundler:build`

## Links

- Repository: <https://github.com/smcstylus/magento2-js-bundler>
- Changelog: [CHANGELOG.md](CHANGELOG.md)
- Issues: <https://github.com/smcstylus/magento2-js-bundler/issues>
- Packagist: <https://packagist.org/packages/smcstylus/module-js-bundler>

## License

MIT. See [LICENSE](LICENSE).

© Mihai-Călin SIMION · smcstylus@gmail.com · [www.smcstylus.com](https://www.smcstylus.com) · [github.com/smcstylus](https://github.com/smcstylus)
