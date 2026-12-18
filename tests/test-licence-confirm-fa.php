<?php
/**
 * QA round 6, G5-1: an fa_IR site turned Pro on for any code "md5(domain)@anything" without asking the licence
 * server, so anyone who knew the domain could mint a code (make_post_request_efb() never left the site on fa_IR).
 *
 * The rule now (Emsfb\Licence_Check):
 *  - a site that already had Pro on with a stored code is stamped 'legacy' once and stays on (no silent downgrade);
 *    its weekly check stays local, as before;
 *  - a NEW activation on fa_IR asks the licence server once, with a short timeout:
 *      valid → 'server' (confirmed);  unreachable → Pro on, 'pending' (owner-only notice), re-checked every day;
 *      invalid → Pro on for a 14-day grace with an owner notice, then Pro is paused (cause not_found); the code is kept;
 *  - the md5 domain check is a pre-check only (a code of another domain never reaches the server).
 * The real efbFunction methods run (functions.php with WordPress stand-ins); only the network answer is scripted.
 *
 * Run: php tests/test-licence-confirm-fa.php
 */
define('ABSPATH', __DIR__ . '/');
define('EMSFB_PLUGIN_VERSION', '4.3.2-test');
define('DAY_IN_SECONDS', 86400);
define('HOUR_IN_SECONDS', 3600);
define('MINUTE_IN_SECONDS', 60);
define('EMSFB_LICENSE_SERVER_URL', 'https://license.invalid');
define('EMSFB_SERVER_URL', 'https://whitestudio.team');
$EFB = dirname(__DIR__);

$GLOBALS['opts'] = array();
$GLOBALS['locale'] = 'fa_IR';
$GLOBALS['posts'] = array();
$GLOBALS['heads'] = 0;
$GLOBALS['can'] = true;
function get_option($k, $d = false) { return array_key_exists($k, $GLOBALS['opts']) ? $GLOBALS['opts'][$k] : $d; }
function update_option($k, $v, $a = null) { $GLOBALS['opts'][$k] = $v; return true; }
function delete_option($k) { unset($GLOBALS['opts'][$k]); return true; }
function get_transient($k) { return false; }
function set_transient($k, $v, $t = 0) { return true; }
function delete_transient($k) { return true; }
function get_locale() { return $GLOBALS['locale']; }
function get_user_locale() { return $GLOBALS['locale']; }
function determine_locale() { return $GLOBALS['locale']; }
function sanitize_text_field($v) { return is_scalar($v) ? trim(strip_tags((string) $v)) : ''; }
function wp_unslash($v) { return is_string($v) ? stripslashes($v) : $v; }
function wp_parse_url($u, $c = -1) { return parse_url($u, $c); }
function apply_filters($h, $v) { return $v; }
function add_filter() { return true; }
function add_action() { return true; }
function do_action() {}
function esc_html__($s, $d = null) { return $s; }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
function esc_attr($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
function esc_url($s) { return (string) $s; }
function __($s, $d = null) { return $s; }
function admin_url($p = '') { return 'https://site.example/wp-admin/' . $p; }
function wp_nonce_url($u, $a = -1) { return $u . '&_wpnonce=N'; }
function current_user_can($c) { return $GLOBALS['can']; }
function get_current_user_id() { return 1; }
function wp_date($f, $t = null) { return gmdate('Y-m-d', $t); }
function wp_json_encode($v, $f = 0) { return json_encode($v, $f); }
function is_wp_error($v) { return $v instanceof WP_Error; }
class WP_Error {}
function wp_remote_head($u, $a = array()) { $GLOBALS['heads']++; return $GLOBALS['answer'] === 'down' ? new WP_Error() : array('response' => array('code' => 200)); }
function wp_remote_post($u, $a = array()) {
	$GLOBALS['posts'][] = $a;
	$s = $GLOBALS['answer'];
	if ($s === 'down') return new WP_Error();
	return array('code' => 200, 'body' => json_encode(array('r' => in_array($s, array('active', 'new'), true), 'state' => $s, 'key' => $GLOBALS['CODE'])));
}
function wp_remote_retrieve_response_code($r) { return is_array($r) ? $r['code'] : 0; }
function wp_remote_retrieve_body($r) { return is_array($r) ? $r['body'] : ''; }
function get_bloginfo($k) { return '6.9'; }
function get_template() { return 'twentytwentyfive'; }
function get_setting_Emsfb($m = 'decoded') { return empty($GLOBALS['row_code']) ? (object) array() : (object) array('activeCode' => $GLOBALS['row_code']); }
function emsfb_is_email_sending_enabled_efb($s) { return false; }

require $EFB . '/includes/json-efb.php';
require $EFB . '/includes/class-Emsfb-masks.php';
require $EFB . '/includes/functions.php';
require $EFB . '/includes/class-Emsfb-renewal-reminder.php';
$lc_file = $EFB . '/includes/class-Emsfb-licence-check.php';
if (is_readable($lc_file)) require $lc_file;
$has = class_exists('\Emsfb\Licence_Check');

$fn = new class extends efbFunction {
	public function __construct() {}
	public function setting_version_efb_update($st, $pro, $skip_redirect = false) {}
	public function resume_addon_downloads_efb() {}
};
function get_efbFunction() { return $GLOBALS['fn']; }
$CODE = md5('site.example') . '@MINTEDBYANYONE';

$pass = 0; $fail = 0;
function t($label, $actual, $expected) {
	global $pass, $fail;
	if ($actual === $expected) { $pass++; echo "[PASS] $label\n"; return; }
	$fail++; echo "[FAIL] $label\n      expected " . var_export($expected, true) . "\n      actual   " . var_export($actual, true) . "\n";
}
function site($pro, $code = true) {
	$GLOBALS['opts'] = array('siteurl' => 'https://site.example', 'home' => 'https://site.example');
	if ($code) $GLOBALS['opts']['emsfb_pro_activeCode'] = $GLOBALS['CODE'];
	if ($pro !== null) $GLOBALS['opts']['emsfb_pro'] = $pro;
	if ($pro === 1) $GLOBALS['opts']['emsfb_pro_ac_date'] = date('Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS);
	$GLOBALS['posts'] = array(); $GLOBALS['heads'] = 0;
}
function state() { return get_option('emsfb_pro_confirmed', '(none)'); }
$pro = function () { return (int) get_option('emsfb_pro', 2); };
function notice() {
	if (!class_exists('\Emsfb\Licence_Check')) return '';
	ob_start(); \Emsfb\Licence_Check::render(); return (string) ob_get_clean();
}
function stamp() { if (class_exists('\Emsfb\Licence_Check')) \Emsfb\Licence_Check::stamp(); }

echo "--- the class exists ---\n";
t('Emsfb\Licence_Check is loaded from includes/class-Emsfb-licence-check.php', $has, true);

t('the plugin loads and registers it (class-Emsfb.php)', strpos((string) file_get_contents($EFB . '/includes/class-Emsfb.php'), "require_plugin_file_efb('includes/class-Emsfb-licence-check.php')) \\Emsfb\\Licence_Check::register();") !== false, true);

echo "--- legacy: a site that already had Pro on stays on ---\n";
site(1); stamp();
t('upgrade stamp: Pro on with a stored code → legacy', state(), 'legacy');
stamp();
update_option('emsfb_pro_activeCode', md5('site.example') . '@OTHER');
stamp();
t('the stamp is idempotent (a second run changes nothing)', state(), 'legacy');
site(1); stamp(); $GLOBALS['answer'] = 'notExists';
update_option('emsfb_pro_ac_date', date('Y-m-d H:i:s', time() - 8 * DAY_IN_SECONDS));
t('legacy: the weekly check stays local (no server call), Pro stays on', array($fn->cron_check_pro_efb(), $pro(), count($GLOBALS['posts'])), array(true, 1, 0));
t('legacy: no owner notice', notice(), '');
site(1, false); $GLOBALS['row_code'] = $CODE; stamp(); $GLOBALS['row_code'] = '';
t('upgrade stamp: Pro on, the code only in the settings row (SEC-05) → legacy', state(), 'legacy');
site(2); stamp();
t('a Free site is stamped none (not legacy)', state(), 'none');
site(0); stamp();
t('a paused site is stamped none (not legacy)', state(), 'none');

echo "--- a new activation, the server reachable and saying valid ---\n";
site(2, false); stamp(); $GLOBALS['answer'] = 'active';
t('typed code: Pro on', array($fn->is_efb_pro($CODE), $pro()), array(true, 1));
t('… the licence server was asked exactly once', count($GLOBALS['posts']), 1);
t('… with a short timeout (<= 6 s)', isset($GLOBALS['posts'][0]['timeout']) && $GLOBALS['posts'][0]['timeout'] <= 6, true);
t('… state confirmed by the server', state(), 'server');
t('… no owner notice', notice(), '');
$GLOBALS['posts'] = array();
update_option('emsfb_pro_ac_date', date('Y-m-d H:i:s', time() - 8 * DAY_IN_SECONDS));
t('confirmed: the weekly check stays local afterwards', array($fn->cron_check_pro_efb(), count($GLOBALS['posts'])), array(true, 0));

echo "--- a new activation, the server unreachable ---\n";
site(2, false); stamp(); $GLOBALS['answer'] = 'down';
t('typed code: Pro on', array($fn->is_efb_pro($CODE), $pro()), array(true, 1));
t('… state pending', state(), 'pending');
t('… one attempt, no extra reachability probe', array(count($GLOBALS['posts']), $GLOBALS['heads']), array(1, 0));
$n = notice();
t('… the owner sees a "will be confirmed" notice', strpos($n, 'will be confirmed') !== false, true);
t('… with a "Check now" link', strpos($n, 'action=efb_licence_check') !== false, true);
$GLOBALS['can'] = false;
t('… not shown to a user who cannot manage options', notice(), '');
$GLOBALS['can'] = true;
$GLOBALS['posts'] = array();
t('the daily check re-asks a pending site the next day (ac_date is fresh), still down: Pro stays on', array($fn->cron_check_pro_efb(), $pro(), state(), count($GLOBALS['posts'])), array(true, 1, 'pending', 1));
$GLOBALS['answer'] = 'active';
t('the daily check, the server back with valid: confirmed', array($fn->cron_check_pro_efb(), $pro(), state()), array(true, 1, 'server'));
t('… the notice is gone', notice(), '');

echo "--- a new activation, the server says the code is not a licence ---\n";
site(2, false); stamp(); $GLOBALS['answer'] = 'notExists';
t('typed code: Pro on for the grace period', array($fn->is_efb_pro($CODE), $pro()), array(true, 1));
t('… state refused', state(), 'refused');
$n = notice();
t('… the owner notice says the server did not recognise the code', strpos($n, 'did not recognise') !== false, true);
t('… and names the day Pro pauses, in Persian digits', strpos($n, '<bdi>' . \Emsfb\Renewal_Reminder::digits(gmdate('Y-m-d', time() + 14 * DAY_IN_SECONDS)) . '</bdi>') !== false, true);
t('… and links to the activation code field', strpos($n, 'field=activeCode_emsFormBuilder') !== false, true);
t('day 1: the daily check, still refused: Pro on', array($fn->cron_check_pro_efb(), $pro()), array(true, 1));
$m = get_option('emsfb_pro_confirm', array());
t('… the grace start is kept (not restarted by each check)', is_array($m) && isset($m['r']) && abs($m['r'] - time()) < 60, true);
$m['r'] = time() - 15 * DAY_IN_SECONDS; update_option('emsfb_pro_confirm', $m);
t('day 15, no cron ran: a page view sees the grace is over: Pro paused', array($fn->is_efb_pro(), $pro(), get_option('emsfb_license_lapse_cause')), array(false, 0, 'not_found'));
t('… the activation code is kept (nothing deleted)', get_option('emsfb_pro_activeCode'), $CODE);
update_option('emsfb_pro', 1);
t('day 15, the daily check, still refused: Pro paused', array($fn->cron_check_pro_efb(), $pro()), array(false, 0));
$GLOBALS['answer'] = 'down';
t('… then the server down: Pro stays paused (no outage grace for a refused code)', array($fn->cron_check_pro_efb(), $pro()), array(false, 0));
$n = notice();
t('… the grace countdown is gone; r7 A3: a notice says why Pro paused', array(strpos($n, 'Pro stays on until'), strpos($n, 'Pro features are paused') !== false), array(false, true));
$GLOBALS['answer'] = 'active';
t('the server later says valid (licence fixed): Pro on again, confirmed', array($fn->cron_check_pro_efb(), $pro(), state()), array(true, 1, 'server'));

echo "--- refused, then unreachable inside the grace ---\n";
site(2, false); stamp(); $GLOBALS['answer'] = 'invalid_key';
$fn->is_efb_pro($CODE);
$GLOBALS['answer'] = 'down';
t('the server down during the grace: Pro on, state stays refused (not pending)', array($fn->cron_check_pro_efb(), $pro(), state()), array(true, 1, 'refused'));

echo "--- the md5 check is a pre-check only ---\n";
site(2, false); stamp(); $GLOBALS['answer'] = 'active';
t('a code of another domain: refused without asking the server', array($fn->is_efb_pro(md5('other.example') . '@X'), count($GLOBALS['posts'])), array(false, 0));
site(2); stamp();
update_option('emsfb_pro', 0);
t('add-on install gate: a stored minted code on a site that never confirmed it does not unlock add-ons', $fn->addon_plan_allows_install_efb('AdnPDP'), false);
site(1); stamp(); update_option('emsfb_pro', 0);
t('add-on install gate: a legacy site whose plan flag blipped still installs (unchanged)', $fn->addon_plan_allows_install_efb('AdnPDP'), true);

echo "--- other locales are unchanged ---\n";
$GLOBALS['locale'] = 'en_US';
site(2, false); stamp(); $GLOBALS['answer'] = 'active';
t('en_US: typed code, server active: Pro on (one POST after the probe, as before)', array($fn->is_efb_pro($CODE), $GLOBALS['heads'], count($GLOBALS['posts'])), array(true, 1, 1));
t('en_US: no fa notice', notice(), '');
$GLOBALS['locale'] = 'fa_IR';

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
