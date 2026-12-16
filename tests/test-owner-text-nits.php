<?php
/**
 * QA round 3, owner-text nits of round 2 (no WordPress needed):
 *  - the downgrade notice's title: on fa_IR an English (not yet translated) title began with a Persian digit
 *    ("۸ of your published forms…"); the number now follows the script of the sentence (Latin digits in an English
 *    sentence, Persian digits in a Persian one);
 *  - the admin-only hint on the public page said "this form uses E-mail verification codes" (a capital E in the
 *    middle of the sentence); the hint uses the mid-sentence names (own phrases, translatable);
 *  - the "Restore the last saved version (date)" button of an unreadable form: the date wrapped onto two lines at
 *    375 px; the date is kept on one line;
 *  - the toast a partial add-on Remove leaves had the heading "warning" in lower case; it starts with a capital.
 *
 * Run: php tests/test-owner-text-nits.php
 */
require_once __DIR__ . '/verify-test-lib.php';
if (!function_exists('current_user_can')) { function current_user_can($c) { return !empty($GLOBALS['vt_admin']); } }
if (!function_exists('get_user_locale')) { function get_user_locale() { return isset($GLOBALS['vt_locale']) ? $GLOBALS['vt_locale'] : 'en_US'; } }
if (!function_exists('admin_url')) { function admin_url($p = '') { return 'https://example.test/wp-admin/' . $p; } }
if (!function_exists('wp_create_nonce')) { function wp_create_nonce($a = '') { return 'nonce'; } }
eval('namespace Emsfb; class Form_Access { public static function providers() { return array("password" => 1, "age" => 1); } }');
$root = dirname(__DIR__);
require_once $root . '/includes/class-Emsfb-unavailable-features.php';
use Emsfb\Unavailable_Features as U;

$email_form = array(array('type' => 'form', 'formName' => 'Contact'), vt_email('e1', 'otp'));
vt_env(); vt_provider(); $GLOBALS['vt_plan'] = 'free'; $GLOBALS['vt_admin'] = 1;
U::reset();
$forms = array();
for ($i = 1; $i <= 8; $i++) $forms[$i] = array('name' => 'Form ' . $i, 'rows' => $email_form);

$GLOBALS['vt_locale'] = 'fa_IR';
$h = U::notice_html(U::scan($forms));
vt('fa_IR, English title: the number is in Latin digits ("8 of your published forms")', (bool) preg_match('#<strong id="efbUnavailTitle">8 of your published forms#u', $h), true);
$many = array(); for ($i = 101; $i <= 112; $i++) $many[$i] = array('name' => 'Form ' . $i, 'rows' => $email_form);
U::reset();
vt('fa_IR, English list: "+2" in Latin digits', strpos(U::notice_html(U::scan($many)), '>+2</a>') !== false, true);
$has = method_exists('\Emsfb\Unavailable_Features', 'number_in');
vt('Unavailable_Features::number_in() exists', $has, true);
if ($has) {
	vt('fa_IR, a Persian sentence: Persian digits', U::number_in(8, '%s فرم از فرم‌های منتشرشده‌ی شما…'), '۸');
	vt('fa_IR, an English sentence: Latin digits', U::number_in(12, '%s of your published forms…'), '12');
	$GLOBALS['vt_locale'] = 'en_US';
	vt('en_US: Latin digits', U::number_in(8, '%s of your published forms…'), '8');
}
$GLOBALS['vt_locale'] = 'en_US';
$hint = U::hint_html(1, $email_form);
vt('the admin-only hint: "this form uses e-mail verification codes" (no capital mid-sentence)', strpos($hint, 'this form uses e-mail verification codes') !== false && strpos($hint, 'uses E-mail') === false, true);
$fn = (string) file_get_contents($root . '/includes/functions.php');
vt('the mid-sentence names are phrases with a translator comment', (bool) preg_match('#/\* translators:[^*]*\*/\s*"unavFeatVerifyEmailIn" =>#', $fn) && strpos($fn, '"unavFeatVerifySmsIn" =>') !== false && strpos($fn, '"unavFeatAclIn" =>') !== false, true);

$fs = (string) file_get_contents($root . '/includes/class-Emsfb-form-status.php');
vt('the restore button keeps its date on one line', strpos($fs, "'<bdi style=\"white-space:nowrap\">' . esc_html(\$restore['date'])") !== false, true);

$js = (string) file_get_contents($root . '/includes/admin/assets/js/admin-efb.js');
$s = strpos($js, 'function addons_leftover_notice_efb()'); $jf = substr($js, $s, 1200);
vt('the Remove toast heading starts with a capital', (bool) preg_match('/toUpperCase\(\)/', $jf) && strpos($jf, "alert_message_efb(efb_var.text.warning || ''") === false, true);

// QA round 4: the shared admin toast's heading and text take their own direction: an English sentence on a fa_IR / ar
// screen keeps its numbers and full stop in place. Round 5: a translated one that starts with a Latin word keeps the
// page's direction (dir="auto" alone turned it LTR), so the direction is set per text by efb_text_dir_efb() after the
// toast is drawn (tests/test-admin-toast-direction.js checks it in a browser).
$nj = (string) file_get_contents($root . '/includes/admin/assets/js/new-efb.js');
$s = strpos($nj, 'function alert_message_efb('); $na = $s !== false ? substr($nj, $s, 3000) : '';
vt('the toast heading (h6) and text (p) get their direction from efb_text_dir_efb (dir="auto" only for untranslated English)', array(strpos($na, "querySelectorAll(`#\${alertId} h6, #\${alertId} p`).forEach((el) => efb_text_dir_efb(el, isRtl))") !== false, strpos($nj, ".test(el.textContent)) return el.dir = 'auto';") !== false), array(true, true));

vt_done();
