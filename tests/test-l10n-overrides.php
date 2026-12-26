<?php
/**
 * L10N-1 (phase 2), the pure part: \Emsfb\L10n_Overrides keeps only the phrases that differ from the defaults.
 *  - norm(): what the old screen and save did to a phrase is undone before comparing (the quote stand-ins ̎ᐥ / ᐠ,
 *    HTML entities, tags, %XX, white space);
 *  - diff(): an entry equal to a default of any given language is dropped, a real change kept (an empty text too), a
 *    null dropped, a phrase no set knows (an add-on that is not active) kept;
 *  - the 4.3.1 / 4.3.2 snapshot (includes/data/l10n-legacy-defaults-efb.php): an entry that is a default of those
 *    releases reworded since ("NO", the old offline message, the old reCAPTCHA hint) is dropped; the snapshot is what
 *    tests/core-i18n/l10n-legacy-snapshot.php makes from git (skipped without that history);
 *  - text_efb() has a defaults-only mode and skips the old compatibility code once the site is moved; the save and the
 *    Panel use the class.
 * The move on a real site, the runtime merge and the save: tests/test-l10n-overrides-http.php.
 *
 * Run: php tests/test-l10n-overrides.php
 */
if (PHP_SAPI !== 'cli') exit(2);
if (!defined('ABSPATH')) define('ABSPATH', __DIR__ . '/');
$root = dirname(__DIR__);
$passed = 0; $failed = 0;
function t($name, $got, $want) {
	global $passed, $failed;
	$ok = $got === $want;
	if ($ok) $passed++; else $failed++;
	echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . ($ok ? '' : "\n  got:  " . json_encode($got, JSON_UNESCAPED_UNICODE) . "\n  want: " . json_encode($want, JSON_UNESCAPED_UNICODE)) . "\n";
}
$file = $root . '/includes/class-Emsfb-l10n-overrides.php';
if (!is_readable($file)) { t('includes/class-Emsfb-l10n-overrides.php exists', false, true); echo "\nRESULTS: {$passed} passed, {$failed} failed\n"; exit(1); }
if (!function_exists('wp_strip_all_tags')) { function wp_strip_all_tags($t) { return trim(strip_tags((string) preg_replace('@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $t))); } } // WordPress's own, for a run without WordPress
require_once $file;
$L = '\\Emsfb\\L10n_Overrides';

/* norm() */
t('norm: the old save\'s quote stand-ins are quotes again', $L::norm("Don\u{1420}t use \u{030E}\u{1425}x\u{030E}\u{1425}"), "Don't use \"x\"");
t('norm: entities (also twice escaped), tags, %XX and white space', $L::norm("  You can&amp;#039;t <b>add</b>%20 reCAPTCHA\n\tto payment forms.&hellip; "), "You can't add reCAPTCHA to payment forms.\u{2026}");
t('norm: a real change stays different', $L::norm('Build') === $L::norm('Create'), false);

/* diff() */
$en = array('create' => 'Create', 'edit' => 'Edit', 'trackNo' => 'Confirmation Code', 'paymentNcaptcha' => "You can&#039;t add reCAPTCHA to payment forms.", 'loading' => "Loading\u{2026}", 'no' => 'No', 'offlineMSend' => 'Your internet connection was lost. Your answers are kept and are sent when you are back online, or select Try again.');
$fa = array('create' => 'ایجاد', 'edit' => 'ویرایش', 'trackNo' => 'کد تأیید', 'no' => 'خیر');
$saved = array(
	'create' => 'Build',                                          // a real change
	'edit' => 'Edit',                                             // the default
	'trackNo' => 'کد تأیید',                                       // the default in Persian (another language of the site)
	'paymentNcaptcha' => "You can\u{1420}t add reCAPTCHA to payment forms.", // the default, as the old save stored it
	'loading' => 'Loading&hellip;',                               // the default with its entity
	'no' => 'NO',                                                 // the 4.3.1 default ("NO", now "No")
	'offlineMSend' => 'Your internet connection has been lost, but do not worry, we have saved the information you entered on this form. Once you are reconnected to the internet, you can easily send your information by clicking the submit button.', // 4.3.1
	'zzAddonPhrase' => 'Keep me',                                 // an add-on that is not active
	'emptyOne' => '',                                             // a choice
	'nullOne' => null,                                            // read as the default
);
$sets = array($en, $fa);
$legacy = $L::legacy_defaults();
t('the 4.3.1 / 4.3.2 snapshot is shipped (includes/data/l10n-legacy-defaults-efb.php) and lists "no", "offlineMSend", "checkedBoxIANotRobot"', isset($legacy['no'], $legacy['offlineMSend'], $legacy['checkedBoxIANotRobot']), true);
t('diff with the snapshot (a row saved before 4.4.0): only the real changes are kept', $L::diff($saved, $sets, $legacy), array('create' => 'Build', 'zzAddonPhrase' => 'Keep me', 'emptyOne' => ''));
t('diff without it (a row of an unknown version): the 4.3.1 texts are kept (they may be the admin\'s)', $L::diff($saved, $sets), array('create' => 'Build', 'no' => 'NO', 'offlineMSend' => $saved['offlineMSend'], 'zzAddonPhrase' => 'Keep me', 'emptyOne' => ''));
t('diff against English only: the Persian text is a change there (kept)', array_key_exists('trackNo', $L::diff($saved, array($en), $legacy)), true);
t('the 4.3.1 hint of the reCAPTCHA box and "$NN/year" are in the snapshot', in_array($L::hash('Please check the box of I am Not robot'), $legacy['checkedBoxIANotRobot'], true) && in_array($L::hash('$NN/year'), $legacy['priceyr'], true), true);
t('the old compatibility code\'s forced phrases are known (an entry for them changed nothing)', in_array('checkedBoxIANotRobot', $L::FORCED_KEYS, true) && count($L::FORCED_KEYS) === 11, true);
t('the first release that saves only the changes is 4.4.0 (a row of 4.3.1, 4.3.1.1 or a 4.3.2 test build is an older one)', $L::DIFF_SINCE, '4.4.0');

/* The snapshot is what the generator makes from the git history of 4.3.1 and 4.3.2. */
$out = shell_exec('php ' . escapeshellarg($root . '/tests/core-i18n/l10n-legacy-snapshot.php') . ' --check 2>&1');
if (strpos((string) $out, '[SKIP]') !== false) echo "[SKIP] the git history of 4.3.1 / 4.3.2 is not here (the snapshot check)\n";
else t('includes/data/l10n-legacy-defaults-efb.php is up to date (run tests/core-i18n/l10n-legacy-snapshot.php after rewording a phrase)', strpos((string) $out, '[PASS]') !== false, true);

/* Wiring */
$fn = file_get_contents($root . '/includes/functions.php');
t('text_efb(): a defaults-only mode (no saved phrase is read; its own cache key)', strpos($fn, '$state= $efb_dflt === false && $ac!==') !== false && strpos($fn, "(\$efb_dflt !== false ? ':dflt:' . \$efb_dflt : '')") !== false, true);
t('text_efb(): the old compatibility code only before the move', strpos($fn, "\\Emsfb\\L10n_Overrides::migrated()) ? static::\$cached_settings : \$this->normalize_text_settings_compat(") !== false, true);
t('the version update moves the phrases first (while the row still says which version saved them)', (bool) preg_match('/L10n_Overrides::maybe_migrate\(\);[\s\S]{0,200}\$st = \$this->normalize_addon_settings_efb\(\$st\);\s*\$st->efb_version=EMSFB_PLUGIN_VERSION;/', $fn), true);
$adm = file_get_contents($root . '/includes/admin/class-Emsfb-admin.php');
t('the settings save stores only the changed phrases (for_save())', strpos($adm, '\\Emsfb\\L10n_Overrides::for_save($m[$key], is_object($ac) && isset($ac->text) ? $ac->text : null)') !== false, true);
$pan = file_get_contents($root . '/includes/admin/class-Emsfb-panel.php');
t('the Panel gives the screen the defaults of the changed phrases (efb_var.l10n) and loads the list script', strpos($pan, "'l10n' => class_exists('\\\\Emsfb\\\\L10n_Overrides') ? \\Emsfb\\L10n_Overrides::panel_data()") !== false && strpos($pan, 'l10n-settings-efb.js') !== false, true);
$core = file_get_contents($root . '/includes/class-Emsfb.php');
t('the class is loaded and registered (the move on init)', strpos($core, "require_plugin_file_efb('includes/class-Emsfb-l10n-overrides.php')) \\Emsfb\\L10n_Overrides::register();") !== false, true);

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
