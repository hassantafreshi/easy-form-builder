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
stored encrypted, and a version before 4.4.0 reads them as they are stored. The Stripe, PayPal and Persia Pay keys also
moved to the add-ons' own settings (`pay_stripe`, `pay_paypal`, `pay_persiapay` of the settings row). Before installing an
older release press **Prepare to go back** (Payments › Moved forms, after "Move every form back", or the warning on the
upload screen); without the admin, add `define('EFB_SECRETS_PLAINTEXT', true);` to wp-config.php and open any admin page
once. The secrets are written back in plain text, the payment keys under `stripePKey`, `stripeSKey`, `paypalPKey`,
`paypalSKey` and `payToken`, also while the add-ons are not loaded, and stay so until **Encrypt the keys again** (or until
the constant is removed). After the next update a payment key changed in the older release wins, with or without that
step; a replaced key is kept encrypted in the option `emsfb_pay_keys_replaced` (`tests/test-pay-keys-goback.php`).

The add-on server must keep the packages for cores before 4.4.0: the new Stripe, PayPal, Persia Pay and Conditional Logic
packages refuse an older core.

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

### Size

The 4.4.0 zip is about 10 MB (4.3.1: 2.9 MB). What takes the room, in the zip:

| What | MB | Why it is there |
|---|---|---|
| Country / state / city lists (3,800 small files) | 2.2 | bundled instead of a CDN (owner decision 9) |
| Response-box fonts | 2.3 | bundled instead of Google Fonts (owner decision 9) |
| JavaScript and CSS sources | 1.6 | served with `SCRIPT_DEBUG`; WordPress.org asks for readable sources |
| Their minified twins | 0.3 | what the pages load |
| PHP | 1.7 | the plugin |
| Images and icon fonts | 1.0 | admin screens, e-mail icons |
| Persian and German translations | 0.7 | `.po`, `.mo` and `.l10n.php` |

The list of the fetched files (`fetched-assets.sha256`) is no longer in the zip: nothing in the plugin reads it.

PHP's default `post_max_size` is 8 MB, so **Plugins › Add › Upload** refuses this zip on such a host ("The link you
followed has expired"). Installing and updating from WordPress.org is not affected. readme.txt (Installation) and
CHANGELOG.md say it; say it too to anyone who gets the zip by hand: `upload_max_filesize` and `post_max_size` of 16 MB.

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

1. Upload the add-on zips to the add-on server and compare each sha256 after the upload. The table is the whole list for
   4.4.0 (add-ons repository `vendores-efb`, `dev4`); it replaces every earlier one. Each zip has the same files and
   bytes as its folder (`tests/test-repo-hygiene.php` there).

   *Version* is the add-on's own (`const VERSION` or `define('…_VERSION')` in the file that
   `includes/class-Emsfb-addon-catalog.php` names as `version_file`; the catalogue lists the same number, and a site with
   an older copy is offered **Update**). `-` means that it declares none. *Core* is the catalog's `v`, the oldest core
   that may install it: 4.4.0 for every add-on that is new or uses a contract of this release. The others only call the
   new core behind `method_exists()` / `class_exists()` checks, so 4.3.1 may have them too. Set `v = 4.4.0` in
   the same step as the upload of such a zip, never later: an older core then refuses it instead of installing code it
   cannot run. *Since 4.3.1* compares with `main`.

   | Zip | Code | Version | Core (`v`) | Bytes | sha256 | Since 4.3.1 |
   |---|---|---|---|---|---|---|
   | access-list.zip | AdnACL | 1.0.3 | 4.4.0 | 54863 | `ae688358977e051384093727addf97f7a95959dfc08b2529bb447d407410930a` | new |
   | address.zip | AdnADR | 1.0.3 | 4.4.0 | 104590 | `60da26e48298398c23e251ac6719efe135b6ee8e612fc962ebc28421c1b02b95` | new |
   | altcha.zip | AdnALT | 1.0.2 | 4.4.0 | 52388 | `7313bc30bbd0e2221d8b28fe02979489d4e44973025ce868cb31c1a267054567` | new |
   | arabicdatepicker.zip | AdnADP | 1.0.4 | 4.3.1 | 111578 | `0b2e51e99fc68f54a875d716c86443ea1618ca8c1fe1309ef3d00f6907e6f826` | changed |
   | autofill.zip | AdnATF | 1.0.1 | 4.3.1 | 840822 | `3ad3387298812e2b7cb92d707ed64e5bd28e15ffa1eedc1282c12d0c1230400c` | changed |
   | booking.zip | AdnBEF | - | 4.4.0 | 6497 | `2a86586ea124d868e465c5d6eaaa9350fd6627b923a4ae0754975fa3a88ed23f` | new |
   | calc.zip | AdnCLC | - | 4.4.0 | 60298 | `8225ea751da79d1030bab2fb3080a0db046b6846a8eca4e5b79acf3618d485e9` | new |
   | drawing-board.zip | AdnDRW | 1.0.1 | 4.4.0 | 14829 | `3c8c2d8520cee5afd8fdcc36f34b8ca0639523dc405855917bf16b2e58cc8b08` | new |
   | favorite-fields.zip | AdnFAV | 1.0.1 | 4.4.0 | 16018 | `3c30a993bbd5f84042bca53cbc7eb68213468363937c22a2787e07b1c78c113c` | new |
   | fill-blanks.zip | AdnFIB | 1.0.2 | 4.4.0 | 16039 | `d0844e178c5d6489a958a332aa0cd54f978c8fe6caa650b1617bac44a4b6acf1` | new |
   | friendly-captcha.zip | AdnFRC | - | 4.4.0 | 8672 | `65a80bdd1cce3a80a5ffc7dfed0eac720251ea9c891c964cb2269f1b36fc4d8c` | new |
   | geo.zip | AdnGEO | - | 4.4.0 | 11860 | `d6d0673ba097954dce67e21e57b5a58bbf65e26699f2b3a329c0bf56e6545120` | new |
   | googlesheet.zip | AdnGoS | 1.0.2 | 4.3.1 | 1566111 | `54d931243c92cb631c78a69066b8680b1b5487a1d470fe48df849f9e026a68bb` | changed |
   | hcaptcha.zip | AdnHCP | - | 4.4.0 | 8355 | `b4a87272bb67816bad3ab4c0e7f3eaca64e4c34bdefdcf8e2db984cfe8326d42` | new |
   | human-shield.zip | AdnHSH | 0.1.4 | 4.3.1 | 1148568 | `5a3aa8dac5c5497413c213704f75ae7b7e239ce1f97853f6a9914fe758fe03e6` | changed |
   | logic.zip | AdnSMF | 1.0.1 | 4.4.0 | 533986 | `13a1c47d6c7c35a82ddf9a8c724e6b24d6fa24960d92fb7874e61c83593c0212` | changed |
   | mollie.zip | AdnMOL | 1.2.1 | 4.4.0 | 27941 | `ba62fef2003375fc2e804ccb04e84138b40209d1dca514bdfcb46f972dba6050` | new |
   | offline.zip | AdnOF | - | 4.3.1 | 1998551 | `6afbfbc17891ac45be9a576f56afbc5c5b96e0cc4df132df1fa1d2bfe71161b9` | changed |
   | omise.zip | AdnOMS | 1.0.1 | 4.4.0 | 22576 | `0bfb6b212264c8aa02b1807ca9c77994d7c0ddcf0d17f144f7d3ce84311ed532` | new |
   | paymob.zip | AdnPMB | 1.1.1 | 4.4.0 | 42453 | `6a419464ec3e6276bf610e07c3f8fe434872485d09138f31a5e7b429238b4495` | new |
   | paypal.zip | AdnPAP | 1.0.3 | 4.4.0 | 411390 | `3bc169f5fbba90365967525e5a28a88359339c2bbe72ee038ade478003dc4418` | changed |
   | payplug.zip | AdnPPG | 1.0.1 | 4.4.0 | 27618 | `915f5f3c35321ebf61ddf5f4792a9740fb68b6a09005768764d5cc9cb6a22965` | new |
   | paytabs.zip | AdnPTB | 1.0.1 | 4.4.0 | 32959 | `e5c4889f9aa7a4d868aa8a47551a8aee9af1bde49558b74ddf0a4a6b5a3557c9` | new |
   | persiadatepicker.zip | AdnPDP | 1.0.4 | 4.3.1 | 10557 | `5a338a27167507fb970e29194cca41ae93569e5a1c1ec80d1b4b77a49db690d7` | changed |
   | persiapay.zip | AdnPPF | 1.0.9 | 4.4.0 | 62390 | `35a9da7d03ddc8607825d2c02cd7d1322d21c63740827278a8b3197061caa79b` | changed |
   | question-captcha.zip | AdnQCP | 1.0.1 | 4.4.0 | 13457 | `9f50ccd3a1e0b6903f9dec4c9d686e22c3225f66008ee10d510c181913a113cf` | new |
   | smssended.zip | AdnSS | 1.0.1 | 4.3.1 | 405726 | `b75a80811a60ee2f9d7217f631b621d8e4618cf6fbf8c5238fc5d9932b8cb217` | changed |
   | stripe.zip | AdnSPF | 1.0.2 | 4.4.0 | 788085 | `06ab0eb198dbf45b8263eba3fc12e1573b34086be8f739d6f3e2618978e9b177` | changed |
   | tappay.zip | AdnTAP | 1.0.1 | 4.4.0 | 24503 | `4d82c3adbe57c63495355a12b627df68ed3cdbc1da5de241be817d09ad063695` | new |
   | telegram.zip | AdnTLG | 1.0.2 | 4.3.1 | 609161 | `9c08c9e6f4b99d19fcf2fd6af5bad0673c10039a10f52b98b87230345f41cf65` | changed |
   | turnstile.zip | AdnCTS | 1.0.1 | 4.4.0 | 9477 | `5d77c9dd5f1cbdc36f61246f30cfb3da6dd18d4fe5ea1b6adc115ff70b71c909` | new |
   | typed-signature.zip | AdnTSG | - | 4.4.0 | 112000 | `3b33e201844dd246d651b117b9326639f18b2af666216e750ac815015e0f168c` | new |
   | xendit.zip | AdnXND | 1.1.2 | 4.4.0 | 37197 | `66c3ee80fe5dd9e8bf28486f12f9b3eb45ec8c2695d2096ee2c01f88dc293cbf` | new |

   Folders with no zip: composer, tests, and import-export (it holds only a roadmap). offline is data only (JSON), with no
   PHP file that could declare a version. `7.123.0` in `stripe/stripe-php/lib/Stripe.php` is the bundled Stripe SDK's
   version, not the add-on's.
2. Merge `dev4` into the default branch of both repositories: `v4` in the core repository (it has no `main`), `main` in
   `vendores-efb`. The plugin sends owners to a page of the default branch
   (`blob/HEAD/docs/language-packs/manual-install.md`, `guide_url` in `includes/class-Emsfb.php`): open it before the
   next step, it answers 404 until the merge.
3. 24 hours after step 1: commit the release folder to the wordpress.org SVN `trunk`, copy it to `tags/<version>`. The zip
   from section 2 is what goes there (unzip it into `trunk`).
4. The same day: Easy Form Builder Data Tools 1.1.0 (its own repository): `bin/build-zip.sh` there packs the
   committed files minus `.distignore` (no tests/ or docs/), reproducibly; with `EFBDT_PLUGIN_CHECK_WP` and
   `EFBDT_WPCLI` (as root with `--allow-root`) it runs Plugin Check too. 1.1.0 from commit `94a3c00` (Undo of an
   import works with core 4.4.0's QA5-001 refusal): `easy-form-builder-data-tools-1.1.0.zip`, 150162 bytes, sha256
   `ac982206faf15a9dff85ee9beb7f7199659b3986f212b0d6aa2a9c77379e3881` (two builds, the same bytes); Plugin Check 0
   errors, 30 warnings (direct database calls on core's tables). The earlier build of `7c49d53` (sha256 `a89d02c3…`)
   must not be uploaded.
5. Keep `dist/easy-form-builder-<version>.manifest.json` with the release notes: it says what was published.

   The builds before 4.4.0 carried the number 4.3.2. They were test builds and must not be uploaded. The 4.4.0 build's
   commit, size and sha256 are in the owner's checklist: `RELEASE-CHECKLIST-4.4.0.fa.md`.
