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

   Nineteen add-ons carry the minified twin of what a visitor's page loads. After a change of such a script or style run
   `node tests/make-min.js <plugin checkout> <add-on>` there after the zip is rebuilt (`tests/test-min-twins.php` says when).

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
   | address.zip | AdnADR | 1.0.3 | 4.4.0 | 121482 | `57daded256b2453271a1c8a6edce2f314afd26f558b3f84ebe20e46e664f1ddb` | new |
   | altcha.zip | AdnALT | 1.0.2 | 4.4.0 | 52615 | `6b891d70636f11c4d8966cb5f43f937a2f3a52d9815259bf6ccd268445c118d7` | new |
   | arabicdatepicker.zip | AdnADP | 1.0.4 | 4.3.1 | 189141 | `ef542c43f37ac44c43759c7df8b93477dfb65402240b4ceb00e46a11d3872e55` | changed |
   | autofill.zip | AdnATF | 1.0.1 | 4.3.1 | 851120 | `9c9e1f9237633b0ad201a49a518af3324c12e6b4df6390099a5ec508ded7d2ad` | changed |
   | booking.zip | AdnBEF | - | 4.4.0 | 6497 | `2a86586ea124d868e465c5d6eaaa9350fd6627b923a4ae0754975fa3a88ed23f` | new |
   | calc.zip | AdnCLC | 1.0.1 | 4.4.0 | 81140 | `31b23846abecb3eca5eac8f60bfd69a7a1f2c182b92f88950a995bbc7db3b2ae` | new |
   | drawing-board.zip | AdnDRW | 1.0.1 | 4.4.0 | 19075 | `0658c383623cb9da71189bfc628f53b041ca7cae49c277f00f02d958061697eb` | new |
   | favorite-fields.zip | AdnFAV | 1.0.1 | 4.4.0 | 16154 | `f5e3e817fbcde7243f735db35a121f4848c9e199b2c57d27b1a42c192435f2c9` | new |
   | fill-blanks.zip | AdnFIB | 1.0.2 | 4.4.0 | 20702 | `b2f23884cef37065c7e91c06e518ddca6ee906761c4ef51f0e93c08b8df181f7` | new |
   | friendly-captcha.zip | AdnFRC | - | 4.4.0 | 8672 | `65a80bdd1cce3a80a5ffc7dfed0eac720251ea9c891c964cb2269f1b36fc4d8c` | new |
   | geo.zip | AdnGEO | - | 4.4.0 | 11860 | `d6d0673ba097954dce67e21e57b5a58bbf65e26699f2b3a329c0bf56e6545120` | new |
   | googlesheet.zip | AdnGoS | 1.0.2 | 4.3.1 | 1572297 | `96aceae97d9d11ce3ca36de11cf39348ba6fc99222129f65b442ce92876c304e` | changed |
   | hcaptcha.zip | AdnHCP | - | 4.4.0 | 8355 | `b4a87272bb67816bad3ab4c0e7f3eaca64e4c34bdefdcf8e2db984cfe8326d42` | new |
   | human-shield.zip | AdnHSH | 0.1.4 | 4.3.1 | 1157457 | `78c06c878e5fb0756b4d07d1921a32953412eb6cfef337d4b8b26419fc67d63d` | changed |
   | logic.zip | AdnSMF | 1.0.1 | 4.4.0 | 566470 | `cfcba98b4798bad212f3fa1ed6d4564e28a9d54c5216988d557753ff3ccf436f` | changed |
   | mollie.zip | AdnMOL | 1.2.1 | 4.4.0 | 28001 | `6e7eea294a5996fbcc8477b7df2fd1f69d7d591fdc85c17fa3d65d8d7b29655b` | new |
   | offline.zip | AdnOF | 1.0.1 | 4.3.1 | 1999220 | `7a1952b94d199e16508039d43599842e2346560f084c114d4aef76df46194cf0` | changed |
   | omise.zip | AdnOMS | 1.0.1 | 4.4.0 | 25564 | `d190c6c2b5769bfcf961789b4ac471b67faa303315e1e74d3ab8339f9a9b7cef` | new |
   | paymob.zip | AdnPMB | 1.1.1 | 4.4.0 | 46525 | `946b4a2560067a46bbd9c5b4739fbd916da2fa075ed4015d3b35944497ad7734` | new |
   | paypal.zip | AdnPAP | 1.0.3 | 4.4.0 | 419250 | `429f1d6eeb7e531c41b4f34bf41a0295284f76db847a608fe0a9f449d76669c0` | changed |
   | payplug.zip | AdnPPG | 1.0.1 | 4.4.0 | 30940 | `130763710fc4a9cebcb6fd346594341404b53bcdba96505e3c9714ffdae06f2e` | new |
   | paytabs.zip | AdnPTB | 1.0.1 | 4.4.0 | 36213 | `890bd5bf272b6b959ec6828e0036a25b509be9c9e6e307ea6295a15914e453aa` | new |
   | persiadatepicker.zip | AdnPDP | 1.0.4 | 4.3.1 | 18283 | `03f79fdac2c3cf700c61765ac06b39b85467c740ed95bafb393ced77a169b5f7` | changed |
   | persiapay.zip | AdnPPF | 1.0.9 | 4.4.0 | 74878 | `7a32fb5dff6b9435b61a4626d92f42f399d8bac8e58f9622edfd30c892acebd2` | changed |
   | question-captcha.zip | AdnQCP | 1.0.1 | 4.4.0 | 13478 | `bb233ac5de805c2fa268d4355e061c5a5b772da3d435ef5034a61f0587b94aad` | new |
   | smssended.zip | AdnSS | 1.0.1 | 4.3.1 | 406310 | `8eeef636b05cbd5480388c4710431cf6aecfc682238deb78b3a43433237f3115` | changed |
   | stripe.zip | AdnSPF | 1.0.2 | 4.4.0 | 797031 | `0a419bc871bf564c5dacd39cb52d305828d3f979fef224139cee98559a28a137` | changed |
   | tappay.zip | AdnTAP | 1.0.1 | 4.4.0 | 25782 | `ff30788ff8e04caf95bfae73019cdc1ef72e358e82c1a290a37c609b729c69c1` | new |
   | telegram.zip | AdnTLG | 1.0.2 | 4.3.1 | 610978 | `205ded7e8dd413005fb05c559dd85d5f7025963eee5ca1200a58d3fed071adc8` | changed |
   | turnstile.zip | AdnCTS | 1.0.1 | 4.4.0 | 9477 | `5d77c9dd5f1cbdc36f61246f30cfb3da6dd18d4fe5ea1b6adc115ff70b71c909` | new |
   | typed-signature.zip | AdnTSG | 1.0.1 | 4.4.0 | 115646 | `893e7dd5582d834d5c9fb146226defca1668aa09d1ebc40f6fc0f733e3012a16` | new |
   | xendit.zip | AdnXND | 1.1.2 | 4.4.0 | 39312 | `98df73e19a35e768508c9d99b03527225b9e1ac8a9b937ff1b16e85afb78531d` | new |

   Folders with no zip: composer, tests, and import-export (it holds only a roadmap). offline is data only: its
   version stands in the head of `offline/json/countries.js`, a file every copy has. `7.123.0` in `stripe/stripe-php/lib/Stripe.php` is the bundled Stripe SDK's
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
