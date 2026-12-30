# Plugin Check: waivers for Easy Form Builder 4.4.0

The release rule (QA plan, exit criteria; `docs/release/RELEASE.en.md` §3): Plugin Check on the built zip shows
0 errors, or each remaining sniff has a written waiver here. Batch B6 (PC-01, SEC-03, SEC-05) fixed the errors at
their root; what is left is listed below with the reason it stays.

| Run | Errors | Warnings |
|---|---|---|
| B1's zip (commit 9a76a089) | 284 | 1,753 |
| Before B6 (commit 90571c7c, Plugin Check 2.2.0) | 282 | 1,791 |
| After B6 (the zip of the B6 report) | 5 | 1,772 |
| Final regression, before its fix (zip of `e624c7bd`): 2 `NotPrepared` errors in `includes/payments/class-Emsfb-payment-admin.php` | 7 | 1,776 |
| Final regression, the zip of the 4.3.2 test build (`bin/build-zip.sh --ref c2f6c32a`, sha256 `1ae016e9…`) | 5 | 1,775 |
| Phase-2 final regression, before its fix (zip of `f93f17f4`): 10 `NotPrepared` (stock pools, pool ledger, sealed drafts, coupon `ALTER TABLE`), 6 `OutputNotEscaped` (recurring leftover notice, coupon form, Payments style), 1 `strip_tags` (`L10n_Overrides::norm()`), all fixed in `cdff23f8` | 23 | 1,943 |
| Phase-2 final regression, after the fix (`bin/build-zip.sh --ref cdff23f8`, sha256 `5db1e0a9…`) | 5 | 1,941 |
| Phase-2 final regression, the final zip (`bin/build-zip.sh --ref 147a38bf`, sha256 `cb5cc1fe…`) | 5 | 1,941 |
| Release check of 4.4.0, before its fix (zip of `189d5224`, sha256 `78fc3d5b…`): 7 `NotPrepared` (notification queue, entry count of a form), 1 each of `NonSingularStringLiteralText`, `ExceptionNotEscaped`, `file_system_operations_mkdir`, `OutputNotEscaped` (the payments list's CSV button), `NonEnqueuedStylesheet` | 17 | 2,085 |
| 4.4.0 after the fix (zip of `76fdaebe`, sha256 `f41b0a27…`, one check at a time) | 5 | 2,099 |
| 4.4.0 after the repairs (zip of `ddd377ec`, sha256 `84b623e3…`, one check at a time) | 5 | 2,100 |
| 4.4.0 frozen, before its fix (zip of `71df60c1`, sha256 `f469eb67…`): 4 `NotPrepared` and 2 `UnescapedDBParameter`: a query prepared into a variable and run from there (`Entries::bump()`, `Emsfb::entries_table_back_efb()`) | 11 | 2,106 |
| 4.4.0 after that fix (zip of `3d6b3a12`, sha256 `211db2e9…`, one check at a time) | 5 | 2,108 |

Run it with `EFB_PLUGIN_CHECK_WP=/path/to/wordpress EFB_WPCLI="php /path/to/wp-cli.phar" bin/build-zip.sh`
(add `--allow-root` to `EFB_WPCLI` when the build runs as root, or WP-CLI refuses and the CSV comes out empty). On a busy machine the `prefixing` check alone takes about 8 minutes: with
the zip unpacked in that WordPress, `wp plugin check easy-form-builder --checks=<slug> --format=csv` runs one check at
a time (`wp plugin list-checks` names them), with the same findings. Run it again on the final build and add its row here.
The CSV is `dist/plugin-check-<version>.csv`.

## Errors that stay (5)

### 1. `plugin_updater_detected` — `includes/class-Emsfb-language-packs.php` (1)

**Waived. Owner decision 10 (SEC-03): keep the language-pack client and disclose it.**

- What Plugin Check sees: the class filters `site_transient_update_plugins`.
- What it does: for a language the plugin installs itself (one of the packs it ships, or one it downloaded from
  WhiteStudio), it removes WordPress.org's *translation* offer for this plugin's slug, so the two packs do not
  replace each other. It never touches a plugin update (`response` / `no_update` are left as they are), never
  installs code (the `.l10n.php` file is generated on the site from the downloaded `.mo`, rule 3 at the top of the
  class), and only replaces translation files that came from WhiteStudio or WordPress.org.
- Disclosure: readme.txt › External services › "Language packs".
- If WordPress.org review asks for it to go: on WordPress 6.6 and later `lang_dir_for_domain` already makes the
  bundled packs win, so the filter can be limited to older WordPress or dropped (backlog SEC-03).

### 2. `PluginCheck.CodeAnalysis.Offloading.OffloadedContent` — `languages/easy-form-builder-fa_IR.l10n.php`, `languages/easy-form-builder-de_DE.l10n.php` (2 each)

**Waived. Translations are out of scope for this release (owner decision 1).**

- What Plugin Check sees: the words "unpkg.com" twice in each file (the English text and its translation).
- What it is: the translated sentence "To enable the Location Picker field, Easy Form Builder loads Leaflet.js from
  the unpkg.com CDN …". It is text, not a loaded resource, and the phrase is obsolete: the map left core with SPLIT
  (the Address & Postal add-on loads its own copy) and core no longer uses it (`tests/test-split-core-size.php`
  checks that core requests nothing from unpkg.com).
- How it goes away: the next build of the bundled packs from the catalog (`php tests/core-i18n/build.php
  --publish --only=fa_IR,de_DE`, owner's translation pipeline) leaves obsolete phrases out of the `.l10n.php` files.

## Annotated lines (fixed or justified in the code, not errors any more)

Each carries a `phpcs:ignore` / `phpcs:disable` with its reason next to the code:

| Where | Sniff | Why |
|---|---|---|
| `emsfb.php` `EMSFB_JSDELIVR_CDN_URL` | Offloading | Only for a copy built without the bundled lists (a development checkout); the release zip bundles them. readme › External services › "Development copies only". |
| `includes/captcha/class-Emsfb-captcha-google.php` `csp_hosts()` | Offloading | The hosts Google's own reCAPTCHA script loads from, listed for a Content-Security-Policy; nothing is offloaded. |
| `class-Emsfb-xlsx-writer.php` (file), `admin/class-Emsfb-entries.php` CSV export, `class-Emsfb-upload-guard.php` content scan | AlternativeFunctions | Streaming reads and writes of temp files and `php://output` in chunks; WP_Filesystem cannot stream. |
| `class-Emsfb-uploads.php` (`chmod 0640`, `readfile`), `class-Emsfb-language-packs.php` (`rename`, `chmod`), `class-Emsfb-email-trace.php` (`rename`), the add-on download fallback (`rename`) | AlternativeFunctions | A private answer file's mode and its stream to an allowed reader; an atomic swap of a staged pack file; the plugin's own log rotation; the move of a download when WP_Filesystem cannot start (it asks for FTP details). |
| `Form_Gate::entry_count()` (`$own`, `$sp`) | PreparedSQL.InterpolatedNotPrepared | Two literal pieces of SQL, one of them from `Spam::no_place_sql()`; its three tables are `%i` and its values `%s`, passed as arguments. |
| `Payment_Admin`'s list: `Export::button()` | EscapeOutput | The button and the plan dialog behind it are put together from `esc_url()`, `esc_attr()` and `esc_html()` parts; the script in the dialog is fixed text and reads its values from escaped `data-` attributes. |
| `class-Emsfb-addon-installer.php` `fetch()` | EscapeOutput.ExceptionNotEscaped | The text of an exception WordPress' HTTP API catches; `download_url()` gives it back as a `WP_Error`, nothing is printed there. |
| `ALTER TABLE` in `class-Emsfb-install.php` and `admin/class-Emsfb-entries.php`, the dynamic `UPDATE` / `INSERT` of `payments/class-Emsfb-payment-store.php`, the prepared `LIKE` list of `payment-legacy-migration.php` | PreparedSQL | DDL and column lists come from literal allow-lists in the code; every value is a placeholder. |

## Warnings (2,108): what they are and why they stay

Not release blockers (Plugin Check reports them as warnings). B6 cut the ones that were safe to cut (−19: escaping,
SQL placeholders, versions on the bundled scripts, unslashed input); the rest, by sniff:

| Sniff | Count | Why it stays |
|---|---|---|
| `WordPress.DB.DirectDatabaseQuery.DirectQuery` / `NoCaching` | 492 / 451 | The plugin's own tables (forms, entries, payments, statistics …): WordPress has no API for them. Reads that repeat in a request are cached (static or object cache, e.g. `Form_Status::draft_ids()`, `emsfb_tables_ok`). |
| `WordPress.NamingConventions.PrefixAllGlobals.*` | 480 | Hook and function names `efb_*` / `*_efb` are the public API add-ons and other plugins call; renaming them breaks them. |
| `PluginCheck.Security.DirectDB.UnescapedDBParameter`, `WordPress.DB.PreparedSQL.InterpolatedNotPrepared`, `PreparedSQLPlaceholders.*` | 317 | Table names from `$wpdb->prefix` and placeholder lists built in code (`implode(',', array_fill(…, '%d'))`); the sniffs cannot follow them. Each such query is prepared. |
| `WordPress.Security.NonceVerification.*` | 173 | Reads of `$_GET` that only route an admin screen (`page`, `state`, `tab`) and of request data in handlers whose nonce is checked by a guard method the sniff does not follow. |
| `WordPress.Security.ValidatedSanitizedInput.*` | 105 | Values validated right after (pattern, allow-list, `json_decode` + sanitizer) or passed to WordPress functions that sanitize. |
| `WordPress.WP.EnqueuedResourceParameters.NotInFooter` / `MissingVersion` | 45 / 3 | Admin scripts whose inline code on the page needs them in the head; external scripts (Google, provider scripts) take no version. |
| `WordPress.PHP.DevelopmentFunctions.*`, `Squiz.PHP.DiscouragedFunctions` | 23 | Operational `error_log()` lines (add-on install, pattern limits, stock), `set_time_limit()` for exports and the mail error handler. |
| `WordPress.DB.DirectDatabaseQuery.SchemaChange`, `SlowDBQuery` | 17 | The schema upgrade (DB 1.15) and the uninstall's media lookup by meta key. |
| `mismatched_plugin_name`, `missing_composer_json_file` | 2 | Owner items (B1/B10 hand-off): the readme title vs the plugin header, and the shipped `composer/` autoloader. |

Looked through again for 4.4.0, for the kinds a WordPress.org review stops at:

- `NonceVerification.Missing` (95): the admin requests read their data after a guard that checks the nonce and the
  capability; the rest is the upload request of a form, which checks the form session, or the ticket of a reply.
- Names in interpolated queries, looked at by variable: `$wpdb->prefix` with a constant or a literal, or a name from a
  literal list. The values are placeholders.
- What a reviewer may still ask about: `missing_composer_json_file` (`vendor/composer/` stays because an older Stripe
  add-on falls back to it), the short `efb_` prefix (public names since the first versions), and the add-ons, which
  the owner installs from the add-on server into the plugin's `vendor/` folder (readme.txt › External services).
