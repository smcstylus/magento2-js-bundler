# Changelog

All notable changes to this module are documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

## [1.0.3] - 2026-12-09

### Changed

- Author identity and contact details (name Mihai-Călin SIMION, smcstylus@gmail.com, www.smcstylus.com); single author.

## [1.0.2] - 2026-11-01

### Added

- Event `smcjsbundler_build_after` with `files` (every bundle and config file written) and `deleted` (older-generation files removed), paths relative to `pub/static`; dispatched once per build after the rows are committed, whenever it wrote or deleted anything; not dispatched when the build fails.

## [1.0.1] - 2026-11-01

### Changed

- Neutral `Vendor/theme` examples in the `--theme` option help, the `ListValidator` doc comment and the `db_schema.xml` column comment (were a client theme name).
- `i18n/en.csv`, `fr.csv` and `ro.csv` added next to the `*_XX.csv` files (identical copies).
- README: screenshots of the Status, Collect and Help pages and of the settings.

## [1.0.1] - 2026-11-01

### Changed

- Neutral `Vendor/theme` examples in the `--theme` option help, the `ListValidator` doc comment and the `db_schema.xml` column comment.
- README: screenshots of the Status, Collect and Help pages and of the settings.

## [1.0.0] - 2026-11-01

### Added

- Builder in PHP (no Node, no `exec`): a common bundle plus one bundle per page type (CMS, category, product, cart, checkout) for every deployed theme and locale, content-hashed file names, atomic writes, the previous generation kept for cached pages. Runs at the end of `setup:static-content:deploy` (a failure warns, never fails the deploy), with `bin/magento smcjsbundler:build [--theme] [--locale]` and from the admin.
- Storefront loader: emits the bundle configuration only when the files exist with the recorded size and match the current deploy; prefetch hints for the current page's bundles (setting `bundle/preload` = 1 for preload instead) and for the next likely page; fallback to individually loaded modules when a bundle is missing, empty, stale, refused by SRI or fails to load.
- SRI: bundle hashes in Magento's SRI store; integrity on the preload links of payment pages.
- Module list collector (popup with a short-lived signed token, validated against existing files), JSON export and import, manual always-include and never-bundle lists.
- Admin: status page (state, sizes, modules, dates, last build report, stale-list warnings), build and clear actions, settings (global and per page type, checkout off by default, preload, prefetch, optional minification off by default), About page, separate ACL resources, admin notices.
- Translations: en_US, fr_FR, ro_RO and `Test/check-i18n.php`.
- Documentation: `docs/DEPLOY-LIVE.md` (migration from MageSuite Magepack and rollback), `docs/measurements-2026-11-01.md`.
- Tracking off during collection: a request with a genuine collect token (page opens and the add to cart of the collector) sets MainCore's `Tracking\Suppression` switch early in `controller_action_predispatch`; SMCstylus Google Tag Manager 1.1.0 and Magento's native Google Analytics (`Ga` blocks of Magento_GoogleAnalytics and Magento_GoogleGtag) print nothing for it. Other trackers are not controlled.
- Admin Help page for shop owners (what it does, collecting on stage or live, tracking, export/import, rollback), menu item and ACL `SMCstylus_JsBundler::help`, en_US/fr_FR/ro_RO.
- Documentation: Cloudflare HTML purge also right after the step-5 flush; LCP sentence of the measurements corrected (real throttling, simple product 4.2 s against 4.1 s).
- Requires SMCstylus_MainCore 1.18.0 (static asset locator and manifest) and Magento 2.4.6-p6 or later with `Magento_Csp` (SRI classes). The SRI writer is `Model\Sri\Writer`.
- Nothing is emitted on a page type that is switched off, nor on the checkout and every Magento payment (SRI) page while Checkout is off (the default).
- One shared theme/locale pattern (`PageType::THEME_RE`, `LOCALE_RE`): themes with a hyphen now work end to end.
- Collect page shows a clear message when the admin session ended before the lists were saved; a requirejs-config that cannot be parsed is rejected with a reason instead of an error; the deploy notice no longer depends on the console output.
