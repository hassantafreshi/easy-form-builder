<?php
/**
 * QA g3 round 2: the owner notice and the admin-only hint say what visitors really meet, case by case, and name the
 * plans as the rest of the admin does.
 *  - "cannot send" only when it is true: an SMS code on Free (the mobile field is not drawn, the form is refused), a
 *    required or "always" code; an e-mail / SMS code on an optional field is asked only when it is filled ("visitors
 *    who fill in that field cannot send"); the access list keeps the form closed ("stay closed");
 *  - the title does not claim that visitors cannot send every listed form;
 *  - the plan names are the admin's own phrases (freePlus / pro, the plan chooser's), the same name in the notice and
 *    in the save warning / builder sentence (vrfEmailNeedsPlan / vrfSmsNeedsPlan take the name as %s), isolated in
 *    <bdi> inside a sentence of another language;
 *  - SMS on Free has its own owner sentence (the field is not shown, so no visitor can send the form).
 *
 * Run: php tests/test-downgrade-notice-wording.php
 */
/* The phrase system of a Persian site: only the plan names are translated (the sentences wait for the language pack). */
class W_Fn {
	public function efb_code_validate_check($sid, $fid) { return true; }
	public function text_efb($k) { $out = array(); foreach ((array) $k as $key) { if (isset($GLOBALS['w_texts'][$key])) $out[$key] = $GLOBALS['w_texts'][$key]; } return $out; }
	public function is_efb_pro($n) { return true; }
	public function send_email_state_new($to, $sub, $cont, $pro, $state, $link, $st) { return true; }
}
function get_efbFunction() { static $f = null; return $f ?: ($f = new W_Fn()); }
$GLOBALS['w_texts'] = array('freePlus' => 'رایگان پلاس', 'pro' => 'ویژه');

require_once __DIR__ . '/verify-test-lib.php';
use Emsfb\Verification;

if (!function_exists('current_user_can')) { function current_user_can($c) { return !empty($GLOBALS['vt_admin']); } }
if (!function_exists('admin_url')) { function admin_url($p = '') { return 'https://example.test/wp-admin/' . $p; } }
if (!function_exists('wp_create_nonce')) { function wp_create_nonce($a = '') { return 'nonce'; } }
eval('namespace Emsfb; class Form_Access { public static function providers() { return isset($GLOBALS["vt_acc"]) ? $GLOBALS["vt_acc"] : array("password" => 1, "age" => 1); } }');
require_once __DIR__ . '/../includes/class-Emsfb-split.php';
require_once __DIR__ . '/../includes/class-Emsfb-unavailable-features.php';
use Emsfb\Unavailable_Features as U;

$line = function ($html, $feature) {
	$out = array();
	if (preg_match_all('#<li data-feature="' . $feature . '"[^>]*>(.*?)</li>#s', $html, $m)) foreach ($m[1] as $l) $out[] = trim(html_entity_decode(strip_tags($l), ENT_QUOTES, 'UTF-8'));
	return $out;
};
$cannot = 'Visitors cannot send these forms:';
$filled = 'Visitors who fill in that field cannot send these forms';
$closed = 'These forms stay closed to visitors:';

$sms_opt = array(array('type' => 'form'), vt_mobile('m1'));
$sms_req = array(array('type' => 'form'), vt_mobile('m1', array('required' => 1)));
$eml_opt = array(array('type' => 'form'), vt_email('e1', 'otp'));
$eml_req = array(array('type' => 'form'), vt_email('e1', 'otp', array('required' => 1)));
$eml_alw = array(array('type' => 'form'), vt_email('e1', 'otp', array('email_otp_required_when' => 'always')));
$acl = array(array('type' => 'form', 'acc_lock' => 'acl'), array('id_' => 't1', 'type' => 'text', 'name' => 'Name'));
$GLOBALS['vt_admin'] = 1;

/* Free: the mobile field is not drawn. */
vt_env(); vt_provider(); $GLOBALS['vt_plan'] = 'free'; $GLOBALS['vt_acc'] = array('password' => 1);
U::reset();
$h = U::notice_html(U::scan(array(1 => array('name' => 'Callback', 'rows' => $sms_opt), 2 => array('name' => 'Newsletter', 'rows' => $eml_opt), 3 => array('name' => 'Order', 'rows' => $eml_req), 4 => array('name' => 'Members', 'rows' => $acl), 5 => array('name' => 'Always', 'rows' => $eml_alw))));
$t = html_entity_decode(strip_tags($h), ENT_QUOTES, 'UTF-8');
vt('title: no blanket "Visitors cannot send N of your published forms"', strpos($t, 'Visitors cannot send 5') === false && strpos($t, 'use a feature this site cannot run now') !== false, true);
$sms = $line($h, 'verify_sms');
vt('Free, SMS on an optional field: the field is not drawn, so visitors cannot send it', count($sms) === 1 && strpos($sms[0], $cannot) !== false && strpos($sms[0], 'Callback') !== false, true);
$em = $line($h, 'verify_email');
vt('Free, e-mail: two lines (asked when filled / asked of every visitor)', count($em), 2);
$em_cannot = array_values(array_filter($em, function ($l) use ($cannot) { return strpos($l, $cannot) !== false; }));
$em_filled = array_values(array_filter($em, function ($l) use ($filled) { return strpos($l, $filled) !== false; }));
vt('Free, e-mail on an optional field: "visitors who fill in that field cannot send" (not "cannot send")', count($em_filled) === 1 && strpos($em_filled[0], 'Newsletter') !== false && strpos($em_filled[0], 'Order') === false, true);
vt('Free, a required or "always" e-mail code: "cannot send"', count($em_cannot) === 1 && strpos($em_cannot[0], 'Order') !== false && strpos($em_cannot[0], 'Always') !== false && strpos($em_cannot[0], 'Newsletter') === false, true);
$al = $line($h, 'access_list');
vt('the access list: "stay closed to visitors" (not "cannot send")', count($al) === 1 && strpos($al[0], $closed) !== false && strpos($al[0], $cannot) === false, true);
vt('hint, Free, optional e-mail code: "visitors who fill in that field cannot send it"', strpos(html_entity_decode(strip_tags(U::hint_html(2, $eml_opt)), ENT_QUOTES, 'UTF-8'), 'visitors who fill in that field cannot send it') !== false, true);
vt('hint, Free, SMS code: "visitors cannot send it"', strpos(html_entity_decode(strip_tags(U::hint_html(1, $sms_opt)), ENT_QUOTES, 'UTF-8'), 'so visitors cannot send it') !== false, true);
vt('hint, the access list: "it stays closed to visitors"', strpos(html_entity_decode(strip_tags(U::hint_html(4, $acl)), ENT_QUOTES, 'UTF-8'), 'it stays closed to visitors') !== false, true);
$w = Verification::form_warnings($sms_opt);
vt('Free: the SMS owner sentence says the field is not shown and visitors cannot send the form', isset($w[0]['m']) && strpos($w[0]['m'], 'not shown') !== false && strpos($w[0]['m'], 'a visitor who fills in') === false, true);

/* Plan names: the admin's own phrases, the same in the notice and in the owner sentences. */
vt('notice: the Free Plus name is the admin\'s phrase (freePlus), isolated', strpos($h, '<bdi>رایگان پلاس</bdi>') !== false, true);
$we = Verification::form_warnings($eml_opt);
vt('save warning: the same Free Plus name as the notice', isset($we[0]['m']) && strpos($we[0]['m'], 'رایگان پلاس') !== false && strpos($we[0]['m'], 'Free Plus') === false, true);
vt('save warning (SMS on Free): the same Pro name as the notice', strpos($w[0]['m'], 'ویژه') !== false && strpos($w[0]['m'], ' Pro ') === false, true);

/* Free Plus: the mobile field is drawn, SMS codes are Pro. */
vt_env(); vt_provider(); $GLOBALS['vt_plan'] = 'free_plus'; $GLOBALS['vt_acc'] = array('password' => 1);
U::reset();
$h2 = U::notice_html(U::scan(array(1 => array('name' => 'Callback', 'rows' => $sms_opt), 6 => array('name' => 'Booking', 'rows' => $sms_req))));
$sms2 = $line($h2, 'verify_sms');
$s_f = array_values(array_filter($sms2, function ($l) use ($filled) { return strpos($l, $filled) !== false; }));
$s_c = array_values(array_filter($sms2, function ($l) use ($cannot) { return strpos($l, $cannot) !== false; }));
vt('Free Plus, SMS on an optional field: "who fill in that field"', count($s_f) === 1 && strpos($s_f[0], 'Callback') !== false && strpos($s_f[0], 'Booking') === false, true);
vt('Free Plus, SMS on a required field: "cannot send"', count($s_c) === 1 && strpos($s_c[0], 'Booking') !== false, true);
vt('notice: the Pro name is the admin\'s phrase (pro), isolated', strpos($h2, '<bdi>ویژه</bdi>') !== false, true);
$w2 = Verification::form_warnings($sms_opt);
vt('Free Plus: the SMS owner sentence keeps "a visitor who fills in this field" and names the plan as the notice does', isset($w2[0]['m']) && strpos($w2[0]['m'], 'fills in this field') !== false && strpos($w2[0]['m'], 'ویژه') !== false, true);

vt_done();
