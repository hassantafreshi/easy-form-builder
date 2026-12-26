# Core translations: update, never rebuild

Rule (user, 2026-10-13): **a locale's translation file is never created from scratch when English
phrases change. Only the phrases that are missing or reworded are translated.** A release that adds
33 phrases costs 33 phrases per locale, not 2,278.

This page says where the existing translations live, how to find exactly what is missing, and the
traps that made an update look like a rebuild in October 2026. Agent and tool details stay in
`.claude/agents/efb-core-i18n*.md`, `.claude/skills/efb-core-i18n-translate/` and `tests/core-i18n/`.

## Where the existing translations are (reuse in this order)

| # | Source | What it holds | How it reaches a locale |
| - | ------ | ------------- | ----------------------- |
| 1 | Published packs in the WS storage: `C:/xampp/htdocs/ws/source/files/lang/easy-form-builder/<locale>/` (`.po`, `.mo`, `pack.json` with the pack's version) | The last released translation of every locale | `prepare-locale.php` seeds the locale's working file from it ("2245 ready") |
| 2 | `languages/` in the plugin (`fa_IR`, `de_DE`) | The two packs that ship inside the plugin | same |
| 3 | `temp/core-i18n/translations/<locale>.json` | The working translation, including phrases merged since the last publish | `merge.php` writes it, `prepare-locale.php` reads it |
| 4 | translate.wordpress.org approved strings | Human-approved EFB strings (kept verbatim) | `prepare-locale.php` downloads them (rate-limited, cached) |
| 5 | The parent locale's translation (`parent` column of `tests/core-i18n/locales.json`) | A variant (`de_CH`, `es_MX`, `pt_AO`, `fr_CA`…) starts from it as `parent_msgstr` | `todo.php` attaches it to each entry |

Only phrases that none of these cover are translated by a model.

## How to know what is missing

- **Per locale, authoritative:** `php tests/core-i18n/check-locale.php --locale=<L> --quiet` prints
  `PASS` only when the working file has every active phrase. This is the only test of "done".
- `prepare-locale.php --locale=<L>` prints `N phrases, M ready, K to translate`; K is the work.
- `php tests/core-i18n/delta.php` compares the **published** packs with the catalog. After
  translations are merged but before `build.php --publish`, it still lists every locale. It is a
  release-time summary, not a work queue. Do not decide what is left from it.
- `php tests/core-i18n/extract.php` refreshes the catalog and the `.pot` (Opus step); it reports
  new / reworded / returned / obsolete phrases. A reworded phrase carries `replaces`: look up the old
  translation with `lookup.php` instead of translating blind.

## Procedure for an update

1. Extract (`extract.php`). Sanity: not more than 10% obsolete.
2. For each locale, `check-locale.php --quiet`. Locales that pass need nothing.
3. For the rest, spawn `efb-core-i18n-translator` with the prompt
   ```
   locale=<L>
   max=300
   delta
   parent=<P> (complete)      only when locales.json lists a parent for <L>
   ```
   Parents first (`de_DE` → `de_DE_formal` → `de_CH`; `pt_PT` → `pt_PT_ao90`, `pt_AO`; …).
   Never write `parent=` from memory: read the `parent` field of `locales.json`.
   (`pt_BR` and `zh_CN` have none; `pt_AO` is a child of `pt_PT`, not of `pt_PT_ao90`.)
4. `build.php --only=<passed locales>`, `tests/addon-i18n/check-translations.php …`,
   `build.php --publish --only=…`, `verify-in-wordpress.php`.
5. A pack's `pack.json` version moves from the previous release to the plugin version on publish.

Locales that never had a complete pack (listed by `status.php`, e.g. `fa_AF`, `ary`, `en_ZA`, `el`,
`uk`, `nb_NO`, `bg_BG`, `hr`, `lt_LT`, `ca`, `lv`, `az`) are not an update: they need the full
`efb-core-i18n` run, and only when the user asks for them.

## Traps seen on 2026-10-12/13 (33 new phrases × 58 locales)

- **Coordinator inside a subagent.** `efb-core-i18n-sync` launches background translators, then its own
  turn ends; the harness closes it and the translators lose their coordinator. Coordinate from the
  **main thread** with the skill `efb-core-i18n-translate` (it keeps `parallel` translators busy and
  resumes from disk), and use the sync agent only for the cheap parts (extract, delta summary, build,
  publish).
- **Wrong parent.** `pt_BR` was given `parent=pt_PT` and `pt_AO` `parent=pt_PT_ao90`; both were wrong
  in `locales.json`. A wrong parent seeds the wrong spelling or dialect.
- **`report.md` is blocked for subagents** by the harness ("Subagents should return findings as text").
  Translators put their notes in their return message; the coordinator may keep them. Two translators
  worked around it with a Bash heredoc; that bypasses the guard and must not be repeated. The file
  lives in gitignored `temp/`, so nothing of value is lost.
- **`profile.md` missing** for `hi_IN` (delta mode must not rebuild it). Rebuild it in the next full run.
- **English variants** (`en_AU`, `en_CA`, `en_GB`, `en_NZ`): msgstr equal to msgid is correct unless a
  spelling rule from the locale's profile triggers. That is not a "copy English" shortcut for other
  locales.

## Making the next update cheaper (recommendations, not built yet)

The 58-translator run of 2026-10-12 cost roughly 100–200k tokens per locale for 33 short phrases. The
expensive parts were repeated, not the translation itself:

1. **Share the source context once.** Each translator re-read the same PHP/JS files to learn what
   "form context", "login session", "token refresh" mean. Write a one-time `temp/core-i18n/context.md`
   (phrase → where it is shown → what it means) before spawning, and tell translators to use it instead
   of reading `class-Emsfb-*.php`.
2. **Derive variants mechanically.** 30 of 33 phrases were byte-identical to the parent in `de_AT`,
   `de_CH`, `es_*`, `fr_BE`, `pt_PT_ao90`, `zh_HK`, `nl_BE`. A script that copies the parent's
   msgstr and applies the profile's conversion table (ß→ss, du↔Sie, AO90 spelling) can finish those
   locales; a model only reviews the few phrases where a rule fired.
3. **English variants need no model** when no spelling rule applies: seed msgstr = msgid.
4. **Skip the per-term consistency sweeps in delta mode** unless the phrase introduces a new term; most
   sweeps in this run returned zero findings.
5. **One locale family per spawn** (all `es_*`, all `de_*`) once the parent is done, instead of one
   spawn per variant.

Item 2 and 3 would remove roughly half of the 58 spawns.

## Settings › Localization: only the changed phrases (L10N-1, phase 2)

Before 4.4.0 the Localization screen (`act_local_efb`) saved the whole phrase object in the settings row (`text`), in the
language the screen was shown in. A phrase that an update reworded or newly translated then kept its old text on that
site for good. Now:

- **Stored:** `text` holds only the phrases that differ from the defaults (`\Emsfb\L10n_Overrides`,
  `includes/class-Emsfb-l10n-overrides.php`). The save (`set_settings_Emsfb`) compares what the screen sends with the
  defaults of the screen's language (`for_save()`), after undoing what the old save did to a phrase (`norm()`: the quote
  stand-ins `̎ᐥ` / `ᐠ`, entities, tags, `%XX`, white space). Stored phrases of an add-on that is not active (not on the
  screen) are kept. Nothing changed is `{}`; the switch off still stores `''`.
- **Runtime:** `text_efb()` already took each phrase from `text` when set and the default otherwise, so a missing phrase
  is the current default in the current language. `text_efb()` has a defaults-only mode
  (`efbFunction::$l10n_defaults_efb`, its own cache key) that `L10n_Overrides::defaults($locale)` uses, with
  `switch_to_locale()` for another language.
- **Move (once, on `init` and before `setting_version_efb_update()` overwrites `efb_version`; option `emsfb_l10n_diff`):**
  an entry is kept only when it differs from the current defaults in the site's language, English and each
  administrator's profile language (the languages the old screen could have saved it in), and, for a row whose
  `efb_version` is older than 4.4.0, from the defaults of 4.3.1 and of the 4.3.2 test builds in `includes/data/l10n-legacy-defaults-efb.php`.
  A row of an unknown version is compared with the current defaults only. The eleven phrases the old compatibility code
  (`normalize_text_settings_compat()`) forced to their defaults are dropped; that code is not used after the move, so
  those phrases can be changed now. Phrases of add-ons that are not active are kept (their defaults are unknown here).
  A failed write is tried again after 10 minutes.
- **Screen:** `includes/admin/assets/js/l10n-settings-efb.js` and `css/l10n-settings-efb.css`: a "Changed" mark, the
  default under a changed phrase, "Reset this phrase", "Reset all", a search box (key, text or default) with a count,
  "Show changed only". `efb_var.l10n.o` gives the defaults of the changed phrases. The save sends only the changes.
- **When you reword a phrase:** run `php tests/core-i18n/l10n-legacy-snapshot.php` (it reads 4.3.1 and the 4.3.2 test build from git
  and writes the snapshot of their defaults that this version words differently). `tests/test-l10n-overrides.php` fails
  until you do. Only the shapes `"key" => static fn() => __('…')` (a phrase is translated when it is asked for),
  `"key" => $state && isset($ac->text->key) ? … : __('…')` and `'key' => __('…')` in
  `text_efb()` and `includes/phrases.php` are read; a phrase built another way (sprintf, a computed value) has no
  snapshot entry and is compared with the current defaults only.
- **Tests:** `tests/test-l10n-overrides.php` (pure), `tests/test-l10n-overrides-http.php` (the move, the runtime merge,
  the save, the screen's data on the test site), `tests/test-l10n-settings-ui.js` (the screen in Chromium, 375 px RTL),
  `tests/test-bug03-settings-list.js`.
