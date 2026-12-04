# Releasing Easy Form Builder

How a core release is built, checked and published (REL-04). The zip is built from a commit by `bin/build-zip.sh`;
it is never built by hand and never committed.

## 1. Before the build

- `emsfb.php` `Version:`, `EMSFB_PLUGIN_VERSION` and `readme.txt` `Stable tag:` are the same version (the build
  refuses otherwise; `tests/test-release-readme.php` checks it too).
- `readme.txt`: the changelog starts with `= <version> =` (short and user-facing, at most 30 bullets), the Upgrade
  Notice has `= <version> =` (at most 300 characters), and `== External services ==` names every host the code calls
  (the test scans the code). The full list of changes goes to `CHANGELOG.md` under `## <version>`.
- Between releases, changes are listed as bullets of one `= Unreleased =` entry, the changelog's first. At the release,
  rename it to `= <version> =` (and write that version's upgrade notice); the tests accept it only there.
- The unit suite is green: `php tests/run-suite.php` (site tests under the e2e lock), and the e2e suite on a test site.
- Everything for the release is committed: the build packs the commit, not the working tree.

### Going back to an older release (encrypted secrets)

Since phase 2 (SEC-05) the settings' secrets (reCAPTCHA secret keys, the activation code, the e-mail link key) are
stored encrypted, and 4.3.2 or older reads them as they are stored. Before installing an older release, add
`define('EFB_SECRETS_PLAINTEXT', true);` to wp-config.php and open any page of the site once: the secrets are written
back in plain text and stay so while the constant is set. Remove the constant after updating again; the next page
encrypts them.

## 2. Build

```bash
bin/build-zip.sh                       # HEAD; --ref <commit> for another commit
```

What it does (details at the top of the script):

1. `git archive` of the commit, minus `.distignore` (tests, docs, bin, node_modules, _workspace, temp, agents' and
   editors' folders, the unused root Composer copy, README.md and planning notes).
2. `bin/fetch-public-assets.sh`: the response-box fonts, the country / state / city lists and Chart.js at pinned
   versions (owner decision 9), checked against `bin/public-assets.lock.sha256`. When an upstream file changed the
   build stops; review the difference, run `bin/build-zip.sh --update-asset-lock` and commit the lock. List files no
   code requests and whose names Plugin Check refuses (copies like `mah (1).json`) are left out.
3. Minified twins (`x.min.js`, `x.min.css`, terser and csso at pinned versions, installed in
   `~/.cache/efb-build-tools`) of every asset `_Public::asset_efb()` can pick. The sources stay in the zip; with
   `SCRIPT_DEBUG` the plugin serves them.
4. Checks (top-level entries, no development file, no `@` or space in a file name, PHP syntax, every twin present
   and parsing), fixed times (the commit's), fixed permissions and a fixed order (each twin after its source): the
   same commit and lock give the same zip, byte for byte.

Output in `dist/` (git-ignored):

| File | What |
|---|---|
| `easy-form-builder-<version>.zip` | the release |
| `easy-form-builder-<version>.zip.sha256` | the zip's sha256 |
| `easy-form-builder-<version>.sha256` | every file's sha256 (`sha256sum -c` in an unzipped copy) |
| `easy-form-builder-<version>.manifest.json` | commit, version, tools, the zip's sha256, each file's size and sha256 |
| `plugin-check-<version>.csv` | Plugin Check's findings (step 3) |

## 3. Plugin Check

On a WordPress of its own (never the shared test site: the build replaces the plugin folder there) with the
[Plugin Check](https://wordpress.org/plugins/plugin-check/) plugin active:

```bash
EFB_PLUGIN_CHECK_WP=/path/to/wordpress EFB_WPCLI="php /path/to/wp-cli.phar" bin/build-zip.sh
```

The release needs 0 errors, or a written waiver for each remaining sniff (QA plan, exit criteria): the waivers and
the reasons the remaining warnings stay are in [`plugin-check-waivers.md`](plugin-check-waivers.md). As root, add
`--allow-root` to `EFB_WPCLI` (WP-CLI refuses to run otherwise and the CSV comes out empty).

## 4. Publish (owner decision 3)

1. Upload the add-on zips to the add-on server and set the catalog's minimum versions and `v = <version>`.
   Add-on zips of the add-ons repository (`vendores-efb`, `dev4` at `208a437`, 2026-11-25; checked again in the final
   regression on 2026-11-26: each zip rebuilt in a scratch folder has the same files and bytes) changed for 4.3.2 and
   not yet uploaded; check each sha256 after the upload. The full list of the 29 zips, with the minimum core of each,
   is in `RELEASE-CHECKLIST-4.3.2.fa.md`:

   | Zip | Bytes | sha256 |
   |---|---|---|
   | address.zip | 89422 | `051cf5efae873c349f65f484a41a59c08a57eceb8bc94f86631ba28dacb34279` |
   | human-shield.zip | 1143760 | `689e5e3efe4eedca29115415884cd7a71cad0c8ecae1d1bf911c62ae9c672ffa` |
   | logic.zip | 529692 | `17c83425e413c8941ca8953238bf1418dc49434432d09b5df5f3dfa548b924a7` |
   | offline.zip | 1998550 | `8ce3144974e9dd64299e361689ba81447295b9fcfe919dc94c59fe4d00c742b2` |
   | paymob.zip | 42187 | `b1df28e37b323e3c5904d4db015b93258c581225877534c5b09cb79a3b129f9d` |
   | paypal.zip | 398814 | `d9bf66739e751a5d7f5852cbf9d0b8ab74fa5fc6ca6ea8b2c9ed5582299203d2` |
   | stripe.zip | 777143 | `12c2a764c4d2dd46d4efb468ef16ba538a697d35a28fae55a6eb1a429ee35498` |
   | xendit.zip | 36271 | `f20a699027b71b5c590377151ec6de4e99d05c879c09fe5dc7ae0e9356d29927` |
   | persiapay.zip | 38270 | `473750af8a6602f8e7e152d6d98058893abcfb3687017d6e82aa0217dc57a3a9` |
   | smssended.zip | 405272 | `ecb1e38559d13f5328b1e0fb1359a1b0a00e50017469a3f98436d5a0c9a9d15e` |
   | telegram.zip | 610180 | `aa7c291a1cc0c3410cda743679f3a800f80e8be6ec70d49ddc54c8f2d3f6a6e8` |
   | googlesheet.zip | 1564019 | `4b66bdba08f406110df0442954796d3362881f70d233d913b081066d9c44a97e` |
   | autofill.zip | 837727 | `5329af3ab80f3fa2ace0640981788587c1e78178f1dca12d2754ed8822ccc7b9` |

   The first eight changed in batch B8 (add-on screens, Paymob payer fields, Xendit refunds made outside EFB,
   Conditional Logic file counts, the `emsfb_pay_` amount column); persiapay and smssended changed earlier and were
   not uploaded yet. FX-PAY (QA-3, 2026-11-25) rebuilt paypal, stripe, xendit and persiapay (older payments screens
   in gettext, Xendit and ZarinPal amount checks before storage, ZarinPal texts in efb-persiapay with its fa_IR file).
   Install each on a clean 4.3.1 and a clean 4.3.2 site before publishing core.

   **Phase 2 (final regression, 2026-12-04).** The add-ons repository `dev4` at `c54d5e9`: each of the 33 zips was
   rebuilt in a scratch folder and has the same files and bytes as the committed one. booking and smssended are the
   exception only in layout: each zip holds the same content as its 4.3.2 zip (same files, same bytes), but the
   committed zip has an older entry order and metadata, so a rebuild gets another sha256; the committed zips (the
   4.3.2 sha256) are the ones to upload.
   Against the 4.3.2 list above (`208a437`), 4 zips are new and 15 changed; this table replaces the one above for
   the phase-2 release:

   | Zip | Version | Bytes | sha256 | |
   |---|---|---|---|---|
   | access-list.zip | 1.0.2 | 52567 | `00fe32120e079ce9b6ca0039210651a1e529c858128c75a65ab66ef5386b40a6` | new |
   | address.zip | (no version field) | 100479 | `9d085c61ed193715f780264128cc3e18eb575ade2f2c30584d044cf9404ca54e` | changed |
   | autofill.zip | (no version field) | 838335 | `82b4b2cd25a54e410b849d31669eb1d2b5d697069d2f74c7a699866acaaa2ced` | changed |
   | calc.zip | (no version field) | 60298 | `8225ea751da79d1030bab2fb3080a0db046b6846a8eca4e5b79acf3618d485e9` | changed |
   | drawing-board.zip | 1.0.0 | 14782 | `99a07fc71956af849429beb11f891304b2c5b2a6cf1f73e92ca80512835ca607` | new |
   | favorite-fields.zip | 1.0.1 | 16018 | `3c30a993bbd5f84042bca53cbc7eb68213468363937c22a2787e07b1c78c113c` | new |
   | fill-blanks.zip | 1.0.1 | 14669 | `4ddb41c1e4052c0a1a4b33da607161611d37ddf1c27c8c131084f78f9a14b9c0` | new |
   | googlesheet.zip | (no version field) | 1565495 | `03671811c92839a25cdd001b9bfc447efc16980903c34b83f3ab64da3b21f3a3` | changed |
   | human-shield.zip | 0.1.2 | 1144982 | `3c9e3ed1f63977a75fc8c663a0eb1e5c1ecad7bef7145649c298c14b2f4eacdc` | changed |
   | logic.zip | (no version field) | 533641 | `0d862d056c0d4596a44ec28abae4ee9a4d332fe86d0eb6dae6bd03050038851e` | changed |
   | mollie.zip | 1.2.1 | 27941 | `ba62fef2003375fc2e804ccb04e84138b40209d1dca514bdfcb46f972dba6050` | changed |
   | offline.zip | (no version field) | 1998551 | `6afbfbc17891ac45be9a576f56afbc5c5b96e0cc4df132df1fa1d2bfe71161b9` | changed |
   | paymob.zip | 1.1.0 | 42378 | `15ef304c14cb627259d60810cdae8395e734b3ab0fc28f38b3b108ae26cf1930` | changed |
   | paypal.zip | (no version field) | 406105 | `8b1bb01c3236bf245788b88b66c259513da23c0323dc2eb47978d2065bc62988` | changed |
   | persiapay.zip | (no version field) | 38984 | `7925990446d473e616facd4e0a5a6d17a8c92b9b5a65f6112a065ad6c128e034` | changed |
   | stripe.zip | (no version field) | 784657 | `143afff331d5e12fdd0111b364c8158066b8cb48176a56979e292232a164a33f` | changed |
   | telegram.zip | (no version field) | 610555 | `5d410421227b888ed03305e5e4010e286ffb7d0903e30c6071bf87dfb02f8e31` | changed |
   | typed-signature.zip | (no version field) | 112000 | `3b33e201844dd246d651b117b9326639f18b2af666216e750ac815015e0f168c` | changed |
   | xendit.zip | 1.1.1 | 37136 | `b33b8d4bc2cb38403ddf42665fe4178fe092a2a4bf4dbbe24c1b135f0bbbea94` | changed |

   Unchanged since 4.3.2: altcha, arabicdatepicker, booking, friendly-captcha, geo, hcaptcha, omise, payplug, paytabs, persiadatepicker, question-captcha, smssended, tappay, turnstile. Folders with no zip: composer, tests, and import-export (it holds only
   `EFB-Import-Export-Addon-ROADMAP.fa.md`, a roadmap: there is no import-export add-on to ship yet). Most add-ons have no version
   field in their main file (the catalog's `v` is the only version); the owner sets the catalog `v` of each changed
   zip, and bumps a header version where one exists.

   Where each version above comes from (add-ons `dev4` at `c54d5e9`, the same value inside the committed zip):
   access-list, drawing-board, favorite-fields, fill-blanks and mollie: the add-on class's `const VERSION`
   (`mollie/mollieefb.php`, `Mollie_Addon::VERSION = '1.2.1'`); human-shield: `define( 'EFB_HUMAN_SHIELD_VERSION',
   '0.1.2' )` in `human-shield/human-shield-efb.php`; paymob: `const VERSION` and `EMSFB_PAYMOB_ADDON_VERSION`;
   xendit: `EMSFB_XENDIT_ADDON_VERSION`. Stripe has no version field of its own: `7.123.0` in
   `stripe/stripe-php/lib/Stripe.php` (`Stripe::VERSION`) is the bundled Stripe PHP SDK, not the add-on, so it must
   not be used as the catalog `v`. Only this document lists add-on versions and checksums: core has no add-on
   version or checksum list (`includes/class-Emsfb-addon-catalog.php` holds only its contract `VERSION = 1`; the
   sha256 files in `bin/` cover the fetched public assets), and the add-ons repository has none either (its
   `tests/test-repo-hygiene.php` checks that each zip matches its folder and lists import-export as a non-add-on folder).
2. 24 hours later: commit the release folder to the wordpress.org SVN `trunk`, copy it to `tags/<version>`. The zip
   from step 2 is what goes there (unzip it into `trunk`).
3. The same day: Easy Form Builder Data Tools 1.1.0 (its own repository): `bin/build-zip.sh` there packs the
   committed files minus `.distignore` (no tests/ or docs/), reproducibly; with `EFBDT_PLUGIN_CHECK_WP` and
   `EFBDT_WPCLI` (as root with `--allow-root`) it runs Plugin Check too. 1.1.0 from commit `94a3c00` (Undo of an
   import works with core 4.3.2's QA5-001 refusal): `easy-form-builder-data-tools-1.1.0.zip`, 150162 bytes, sha256
   `ac982206faf15a9dff85ee9beb7f7199659b3986f212b0d6aa2a9c77379e3881` (two builds, the same bytes); Plugin Check 0
   errors, 30 warnings (direct database calls on core's tables). The earlier build of `7c49d53` (sha256 `a89d02c3…`)
   must not be uploaded.
4. Keep `dist/easy-form-builder-<version>.manifest.json` with the release notes: it says what was published.

   4.3.2 (final regression, 2026-11-26): `bin/build-zip.sh --ref c2f6c32a` → `easy-form-builder-4.3.2.zip`, 9,638,936
   bytes, 4,014 files, sha256 `1ae016e93285d2391509b893cc842f90fb5218a1878b543c120960c336a1da2c` (two builds, the same
   bytes); manifest sha256 `106ef91c5cd94b06bb77fc64d99324c555a5e68bb62142105fb0d95a9ace7c47`. Plugin Check 5 errors
   (all waived), 1,775 warnings. The owner's checklist: `RELEASE-CHECKLIST-4.3.2.fa.md`.

   Phase 2 (final regression, 2026-12-04, version still 4.3.2 in the header; the owner sets 4.4.0 before the
   release build): `bin/build-zip.sh --ref 147a38bf` → `easy-form-builder-4.3.2.zip`, 9,904,882 bytes, 4,033 files,
   sha256 `cb5cc1fe5c1448cfa7964cd32f1f4a48c0e9726d192bdbdbc80ce2c5c2784d11` (two builds, the same bytes); manifest
   sha256 `6b8cca7c54dce549cbeb903c8ad6c02fc088ee942c435e11e1a15dce652951de`. Plugin Check 5 errors (the same waived
   five), 1,941 warnings. After the version bump the zip's bytes change: build twice again and record that sha256.
