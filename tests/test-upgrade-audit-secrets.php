<?php
/**
 * Upgrade audit U1, U4, U5 and review 2 S24, S100: Setting_Secrets (includes/class-Emsfb-setting-secrets.php) on a tiny
 * WordPress with an in-memory settings table and the real efbFunction::set_setting_Emsfb().
 *  - U4: the older settings rows (ids 1 and 2) are encrypted too (set_setting_Emsfb() writes only the newest); they open
 *    to the same values; a second run changes nothing (emsfb_secrets_at_rest = 2);
 *  - U5: the Telegram bot token option and each Google Sheets connection's private key are encrypted and read as before;
 *    the row's Stripe / PayPal / Zarinpal secrets only once that gateway's keys are in emsfb_pgw_*;
 *  - "Prepare to go back" (option emsfb_secrets_plaintext): everything back in plain text, the site no longer marked;
 *    "Encrypt the keys again": encrypted again;
 *  - U1: Pro lost on an older release (emsfb_pro 0, cause "domain") comes back when the code is valid for this domain,
 *    and only then;
 *  - S24: the plan is kept for 30 days while the activation code cannot be read, then not;
 *  - S100: an add-on CAPTCHA provider's unreadable key (captcha_<id>) is flagged, one e-mail goes to the admin, and
 *    "Remove the unreadable CAPTCHA keys" removes it (its site key stays).
 *
 * Run: php tests/test-upgrade-audit-secrets.php
 */
define('ABSPATH', __DIR__ . '/');
$root = dirname(__DIR__);
$passed = 0; $failed = 0;
function t($name, $ok, $info = null) {
	global $passed, $failed;
	if ($ok) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}" . ($info !== null ? '  ' . substr(is_string($info) ? $info : json_encode($info, JSON_UNESCAPED_UNICODE), 0, 400) : '') . "\n"; $failed++;
}

$GLOBALS['F'] = array(); $GLOBALS['O'] = array(); $GLOBALS['TR'] = array(); $GLOBALS['salt'] = 'salt-one'; $GLOBALS['MAIL'] = array();
function add_filter($h, $cb, $p = 10, $n = 1) { $GLOBALS['F'][$h][] = array($cb, $n); return true; }
function add_action($h, $cb, $p = 10, $n = 1) { return add_filter($h, $cb, $p, $n); }
function apply_filters($h, $v, ...$a) { foreach ($GLOBALS['F'][$h] ?? array() as $f) $v = call_user_func_array($f[0], array_slice(array_merge(array($v), $a), 0, max(1, $f[1]))); return $v; }
function get_option($k, $d = false) { if (!array_key_exists($k, $GLOBALS['O'])) return $d; return apply_filters('option_' . $k, $GLOBALS['O'][$k], $k); }
function update_option($k, $v, $a = null) { $old = get_option($k); $v = apply_filters('pre_update_option_' . $k, $v, $old, $k); if (array_key_exists($k, $GLOBALS['O']) && $GLOBALS['O'][$k] === $v) return false; $GLOBALS['O'][$k] = $v; return true; }
function delete_option($k) { unset($GLOBALS['O'][$k]); return true; }
function wp_set_option_autoload($k, $a) { return true; }
function set_transient($k, $v, $t = 0) { $GLOBALS['TR'][$k] = $v; return true; }
function get_transient($k) { return $GLOBALS['TR'][$k] ?? false; }
function wp_cache_delete($k, $g = '') { return true; }
function wp_json_encode($v, $f = 0) { return json_encode($v, $f); }
function wp_salt($s = '') { return $GLOBALS['salt']; }
function get_current_user_id() { return 1; }
function wp_date($f) { return gmdate($f); }
function emsfb_json_normalize_efb($raw) { return (string) $raw; }
function emsfb_json_decode_efb($raw, $assoc = false) { return json_decode((string) $raw, $assoc); }
function get_setting_Emsfb($mode = 'decoded') { return true; }
function __($s, $d = '') { return $s; }
function _n($a, $b, $n, $d = '') { return $n == 1 ? $a : $b; }
function wp_specialchars_decode($s, $q = 0) { return $s; }
function admin_url($p = '') { return 'http://site.test/wp-admin/' . $p; }
function wp_mail($to, $s, $b) { $GLOBALS['MAIL'][] = array($to, $s); return true; }

class EfbAuditDb {
	public $prefix = 'wp_';
	public $rows = array();
	public $last_error = '';
	public function suppress_errors($s = true) { return false; }
	public function last() { return $this->rows ? $this->rows[max(array_keys($this->rows))]['setting'] : null; }
	public function get_var($q) {
		if (stripos($q, 'COUNT(*)') !== false) return count($this->rows);
		if (stripos($q, 'MAX(id)') !== false) return $this->rows ? max(array_keys($this->rows)) : null;
		if (preg_match('/WHERE id = (\d+)/', $q, $m)) return $this->rows[(int) $m[1]]['setting'] ?? null;
		if (stripos($q, 'SELECT setting') !== false) return $this->last();
		return null;
	}
	public function get_results($q, $o = null) {
		preg_match('/id < (\d+)/', $q, $m);
		$out = array();
		foreach ($this->rows as $id => $r) if ($id < (int) ($m[1] ?? 0)) $out[] = array('id' => $id, 'setting' => $r['setting']);
		return $out;
	}
	public function update($t, $data, $where) { $this->rows[$where['id']] = array_merge($this->rows[$where['id']], $data); return 1; }
	public function insert($t, $data) { $this->rows[count($this->rows) + 1] = $data; return 1; }
}
$GLOBALS['wpdb'] = new EfbAuditDb();

$src = (string) file_get_contents("$root/includes/functions.php");
$a = strpos($src, '/** Whether this request holds the settings lock');
$b = strpos($src, "\n    }\n", strpos($src, 'public static function set_setting_Emsfb'));
eval('class efbFunction { ' . substr($src, $a, $b - $a + 6) . ' }');
$csrc = (string) file_get_contents("$root/includes/class-Emsfb.php");
preg_match('/    public static function settings_option_efb\(\$json\) \{.*?\n    \}\n/s', $csrc, $om);
eval('class Emsfb { ' . ($om[0] ?? '') . ' }');
// The plan's pieces restore_pro() uses: the lapse cause (Renewal_Reminder) and the local domain check (a code "md5(host)@…").
eval('namespace Emsfb; class Renewal_Reminder { static function lapse_cause() { $c = (string) get_option("emsfb_license_lapse_cause", ""); return in_array($c, array("expired","not_found","domain","outage","code"), true) ? $c : ""; } static function set_cause($c) { if ($c === "") delete_option("emsfb_license_lapse_cause"); else update_option("emsfb_license_lapse_cause", $c); } }');
class EfbAuditPlan { public $log = array(); public function code_valid_here_efb($c) { return strlen($c) > 5 && explode('@', $c)[0] === md5('site.test'); } public function emsfb_pro_log($m, $k = '') { $this->log[] = $m; } }
$GLOBALS['PLAN'] = new EfbAuditPlan();
function get_efbFunction() { return $GLOBALS['PLAN']; }

require "$root/includes/class-Emsfb-setting-secrets.php";
use Emsfb\Setting_Secrets as S;
S::register();
$enc = function ($v) { return is_string($v) && strpos($v, 'enc:v1:') === 0; };
$has = method_exists('\Emsfb\Setting_Secrets', 'restore_pro');

/* A site moved by SEC-05 version 1: the newest row encrypted, the two older rows (history) still in plain text. */
$SECRETS = array('secretKey' => 'efbx-rc2-secret-0123456789', 'activeCode' => 'EFBXLICENCE-12345678', 'email_key' => 'efbxmailkey99');
$old = array_merge(array('siteKey' => 'efbx-site-key-public', 'stripeSKey' => 'sk_test_efbx_gateway_key', 'paypalSKey' => 'efbx-paypal-secret-key', 'payToken' => 'efbx-zarinpal-merchant', 'package_type' => 1), $SECRETS);
$GLOBALS['wpdb']->rows = array(1 => array('setting' => json_encode($old)), 2 => array('setting' => json_encode($old)));
efbFunction::set_setting_Emsfb((object) $old, 'owner@example.test');   // row 3, encrypted (SEC-05)
$GLOBALS['O']['emsfb_secrets_at_rest'] = 1;
$GLOBALS['O']['emsfb_telegram_bot_token'] = '123456:efbx-telegram-bot-token';
$GLOBALS['O']['emsfb_googlesheet_settings'] = array('enabled' => 1, 'connections' => array('c1' => array('id' => 'c1', 'client_email' => 'bot@example.test', 'private_key' => "-----BEGIN PRIVATE KEY-----\nefbx-gs\n-----END PRIVATE KEY-----\n")));
$GLOBALS['O']['emsfb_pgw_stripecheckout'] = array('mode' => 'test', 'secret' => array('test' => array('skey' => 'enc:v1:xx')));   // Stripe moved; PayPal and Zarinpal not
t('setup: row 3 encrypted, rows 1 and 2 plain (as the audit found)', $enc(json_decode($GLOBALS['wpdb']->rows[3]['setting'], true)['secretKey']) && json_decode($GLOBALS['wpdb']->rows[1]['setting'], true)['email_key'] === 'efbxmailkey99');

S::maybe_migrate();
// P2 final regression: the Stripe add-on moves the row's keys to its own store by reading the newest row as stored
// (Legacy_Gateway_Keys_V1::migrate()); a key sealed before that move was sealed twice and could not be used.
$r3a = json_decode($GLOBALS['wpdb']->rows[3]['setting'], true);
t('U5: Stripe in emsfb_pgw_stripecheckout but the add-on has not moved the row\'s keys yet: the row\'s Stripe secret stays plain text', $r3a['stripeSKey'] === 'sk_test_efbx_gateway_key', $r3a);
$GLOBALS['O']['emsfb_pay_stripe_moved'] = '1';   // the add-on's move done (it nulls the newest row's keys; the older rows keep theirs)
S::reset_moved();
S::migrate();
$r1 = json_decode($GLOBALS['wpdb']->rows[1]['setting'], true);
$r2 = json_decode($GLOBALS['wpdb']->rows[2]['setting'], true);
$r3 = json_decode($GLOBALS['wpdb']->rows[3]['setting'], true);
t('U4: the older rows\' secrets are encrypted (no plain secret in any row)', !preg_match('/efbx-rc2|EFBXLICENCE|efbxmailkey/', $GLOBALS['wpdb']->rows[1]['setting'] . $GLOBALS['wpdb']->rows[2]['setting']), $r1);
t('U4: … and open to the same values', S::open($r1)['email_key'] === 'efbxmailkey99' && S::open($r2)['activeCode'] === 'EFBXLICENCE-12345678');
t('U4: the other keys of the older rows are kept', $r1['siteKey'] === 'efbx-site-key-public' && (int) $r1['package_type'] === 1);
t('U5: the row\'s Stripe secret is encrypted once Stripe\'s keys are in emsfb_pgw_stripecheckout and the add-on moved its keys (every row)', $enc($r3['stripeSKey']) && $enc($r1['stripeSKey']) && S::open($r3)['stripeSKey'] === 'sk_test_efbx_gateway_key', $r3);
t('U5: PayPal and Zarinpal (not moved) stay plain text for their add-ons, which read the newest row', $r3['paypalSKey'] === 'efbx-paypal-secret-key' && $r3['payToken'] === 'efbx-zarinpal-merchant');
t('4.4.0: in the older rows, which nothing reads, they are encrypted at once and open to the same values', !preg_match('/sk_test_efbx|efbx-paypal|efbx-zarin/', $GLOBALS['wpdb']->rows[1]['setting'] . $GLOBALS['wpdb']->rows[2]['setting']) && S::open($r1)['payToken'] === 'efbx-zarinpal-merchant' && S::open($r2)['paypalSKey'] === 'efbx-paypal-secret-key', $r1);
t('U5: the Telegram bot token is encrypted; get_option() reads it as before', $enc($GLOBALS['O']['emsfb_telegram_bot_token']) && get_option('emsfb_telegram_bot_token') === '123456:efbx-telegram-bot-token');
$gs = $GLOBALS['O']['emsfb_googlesheet_settings'];
t('U5: the Google Sheets private key is encrypted (the rest of the option unchanged); get_option() reads it as before', $enc($gs['connections']['c1']['private_key']) && $gs['connections']['c1']['client_email'] === 'bot@example.test' && strpos(get_option('emsfb_googlesheet_settings')['connections']['c1']['private_key'], 'efbx-gs') !== false, $gs);
t('the site is marked with the new version of the move (2)', (int) $GLOBALS['O']['emsfb_secrets_at_rest'] === 2);
$snap = json_encode(array($GLOBALS['wpdb']->rows, $GLOBALS['O']['emsfb_telegram_bot_token'], $GLOBALS['O']['emsfb_googlesheet_settings']));
S::migrate();
t('a second run changes nothing (idempotent)', json_encode(array($GLOBALS['wpdb']->rows, $GLOBALS['O']['emsfb_telegram_bot_token'], $GLOBALS['O']['emsfb_googlesheet_settings'])) === $snap);

/* Upgrade audit (final dev4): the older payment forms are moved in the background AFTER the secrets move, so a
 * gateway's keys reach emsfb_pgw_* when the site is already marked 2; the row's copy of that secret must still be
 * encrypted (it stayed in plain text: stripeSKey / paypalSKey / payToken on the audit site). */
$GLOBALS['O']['emsfb_pgw_paypalcheckout'] = array('mode' => 'live', 'secret' => array('live' => array('secret' => 'enc:v1:yy')));
apply_filters('add_option_emsfb_pgw_paypalcheckout', 'emsfb_pgw_paypalcheckout');   // WordPress's add_option_{name} action
// P2 final: the PayPal add-on has not moved the row's keys to its own store yet (it reads the newest row as stored).
t('gateway moved later, the add-on\'s own move not done: no extra pass, the row stays plain for that move', (int) $GLOBALS['O']['emsfb_secrets_at_rest'] === 2 && json_decode($GLOBALS['wpdb']->rows[3]['setting'], true)['paypalSKey'] === 'efbx-paypal-secret-key');
$GLOBALS['O']['emsfb_pay_paypal_moved'] = '1';
apply_filters('add_option_emsfb_pay_paypal_moved', 'emsfb_pay_paypal_moved');   // the add-on's move done
t('gateway moved later: the site is marked for one more pass (nothing written yet)', (int) $GLOBALS['O']['emsfb_secrets_at_rest'] === 1 && json_decode($GLOBALS['wpdb']->rows[3]['setting'], true)['paypalSKey'] === 'efbx-paypal-secret-key');
S::maybe_migrate();
$r1 = json_decode($GLOBALS['wpdb']->rows[1]['setting'], true);
$r3 = json_decode($GLOBALS['wpdb']->rows[3]['setting'], true);
t('gateway moved later: the row\'s PayPal secret is encrypted on the next load (every row) and opens to the same value', $enc($r3['paypalSKey']) && $enc($r1['paypalSKey']) && S::open($r3)['paypalSKey'] === 'efbx-paypal-secret-key' && (int) $GLOBALS['O']['emsfb_secrets_at_rest'] === 2, $r3);
t('gateway moved later: Zarinpal (still not moved) stays plain text', $r3['payToken'] === 'efbx-zarinpal-merchant');
apply_filters('update_option_emsfb_pgw_paypalcheckout', null);
t('gateway saved again with nothing left in plain text: no extra pass', (int) $GLOBALS['O']['emsfb_secrets_at_rest'] === 2);
$snap = json_encode($GLOBALS['wpdb']->rows);
S::migrate();
t('gateway moved later: a second run changes nothing', json_encode($GLOBALS['wpdb']->rows) === $snap);

/* A row that becomes an older one after the move (a table with one or two rows gets a new row with each save): its payment
 * keys are encrypted when the add-on has moved them, or by the daily maintenance, and the row stays. */
$keep = array($GLOBALS['wpdb']->rows, $GLOBALS['O']);
foreach (array('add_option_emsfb_pay_persiapay_moved', 'emsfb_daily_maintenance') as $event) {
	$GLOBALS['wpdb']->rows = array(1 => array('setting' => json_encode($old)), 2 => array('setting' => json_encode(array('siteKey' => 'k2'))));
	apply_filters($event, null);
	$r1 = json_decode($GLOBALS['wpdb']->rows[1]['setting'], true);
	t("late older row ($event): no payment key in plain text, the row and its values kept", !preg_match('/sk_test_efbx|efbx-paypal|efbx-zarin/', $GLOBALS['wpdb']->rows[1]['setting']) && S::open($r1) == $old && count($GLOBALS['wpdb']->rows) === 2, $r1);
}
list($GLOBALS['wpdb']->rows, $GLOBALS['O']) = $keep;

// The add-ons' writes go through the same filters.
update_option('emsfb_telegram_bot_token', '999:efbx-new-token');
t('U5: a new Telegram token is stored encrypted', $enc($GLOBALS['O']['emsfb_telegram_bot_token']) && get_option('emsfb_telegram_bot_token') === '999:efbx-new-token');
$set = get_option('emsfb_googlesheet_settings');
$before = $GLOBALS['O']['emsfb_googlesheet_settings']['connections']['c1']['private_key'];
$set['my_email'] = 'me@example.test';
update_option('emsfb_googlesheet_settings', $set);
t('U5: a Google Sheets save with the key unchanged keeps its stored text', $GLOBALS['O']['emsfb_googlesheet_settings']['connections']['c1']['private_key'] === $before && $GLOBALS['O']['emsfb_googlesheet_settings']['my_email'] === 'me@example.test');
t('U5: the add-ons\' helper calls exist in core (open_value, nested_out)', method_exists('\Emsfb\Setting_Secrets', 'open_value') && method_exists('\Emsfb\Setting_Secrets', 'nested_out'));

/* "Prepare to go back" (no wp-config.php edit) and "Encrypt the keys again" */
$GLOBALS['O'][S::BACK] = time();
$ok = S::migrate();
$r1 = json_decode($GLOBALS['wpdb']->rows[1]['setting'], true);
$r3 = json_decode($GLOBALS['wpdb']->rows[3]['setting'], true);
t('prepare to go back: every row in plain text again, as the older release reads it', $ok && $r1['email_key'] === 'efbxmailkey99' && $r3['secretKey'] === 'efbx-rc2-secret-0123456789' && $r3['stripeSKey'] === 'sk_test_efbx_gateway_key', $r3);
t('prepare to go back: the options too, and the site is not marked', $GLOBALS['O']['emsfb_telegram_bot_token'] === '999:efbx-new-token' && strpos($GLOBALS['O']['emsfb_googlesheet_settings']['connections']['c1']['private_key'], 'efbx-gs') !== false && !isset($GLOBALS['O']['emsfb_secrets_at_rest']));
efbFunction::set_setting_Emsfb((object) array('secretKey' => 'efbx-rc2-secret-LATER-11'), 'owner@example.test');
t('prepare to go back: a later save stays plain text', json_decode($GLOBALS['wpdb']->last(), true)['secretKey'] === 'efbx-rc2-secret-LATER-11');
unset($GLOBALS['O'][S::BACK]);
S::maybe_migrate();
$r1 = json_decode($GLOBALS['wpdb']->rows[1]['setting'], true);
$r3 = json_decode($GLOBALS['wpdb']->rows[3]['setting'], true);
t('encrypt the keys again: every row and option encrypted, opening to the same values', $enc($r1['email_key']) && $enc($r3['secretKey']) && S::open($r3)['secretKey'] === 'efbx-rc2-secret-LATER-11' && $enc($GLOBALS['O']['emsfb_telegram_bot_token']) && (int) $GLOBALS['O']['emsfb_secrets_at_rest'] === 2);
$sx = (string) file_get_contents("$root/includes/class-Emsfb-setting-secrets.php");
// QA fix g1 bug 2: WordPress applies 'install_plugin_overwrite_comparison' (wp-admin/includes/class-plugin-installer-skin.php,
// since 5.5); the name with "_details" is never applied, so the warning and its button never showed.
t('the downgrade warning uses the plugin screens\' hooks and asks to confirm (a nonce, a POST)', strpos($sx, "'upgrader_source_selection'") !== false && strpos($sx, "'install_plugin_overwrite_comparison'") !== false && strpos($sx, "check_admin_referer('efb_secrets_back')") !== false);
t('QA g1-2: no hook named install_plugin_overwrite_comparison_details (WordPress never applies it)', strpos($sx, 'install_plugin_overwrite_comparison_details') === false && strpos((string) file_get_contents("$root/includes/payments/class-Emsfb-payment-legacy-migration.php"), 'install_plugin_overwrite_comparison_details') === false);
t('QA g1-2: the warning is on the hook WordPress applies', isset($GLOBALS['F']['install_plugin_overwrite_comparison']) && !isset($GLOBALS['F']['install_plugin_overwrite_comparison_details']));
if (!function_exists('esc_html')) { function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES); } }
if (!function_exists('esc_url')) { function esc_url($s) { return str_replace('&', '&#038;', (string) $s); } }
if (!defined('EMSFB_PLUGIN_VERSION')) define('EMSFB_PLUGIN_VERSION', '4.4.0');
$pkgDir = sys_get_temp_dir() . '/efb-dg-' . getmypid();
@mkdir($pkgDir, 0777, true);
file_put_contents($pkgDir . '/emsfb.php', "<?php\n/*\n * Plugin Name: Easy Form Builder\n * Version: 4.3.1\n */\n");
$skin = new class { public $said = array(); public function feedback($m) { $this->said[] = $m; } };
$up = new stdClass(); $up->skin = $skin;
$GLOBALS['O']['emsfb_secrets_at_rest'] = 2;
S::downgrade_feedback($pkgDir, '', $up, array());
$said = $skin->said[0] ?? '';
t('QA g1-2: the upload of 4.3.1 says "Prepare to go back" with a real link (not the address as escaped text)', count($skin->said) === 1 && strpos($said, '<a ') !== false && strpos($said, 'href="http://site.test/wp-admin/admin-post.php?action=efb_secrets_back"') !== false && strpos($said, '&lt;') === false, $said);
$cmp = S::downgrade_compare('<table></table>', array('Name' => 'Easy Form Builder', 'Version' => '4.4.0'), array('Name' => 'Easy Form Builder', 'Version' => '4.3.1'));
t('QA g1-2: the comparison table gets the warning and the button', strpos($cmp, '<table></table>') === 0 && strpos($cmp, 'efb-secrets-downgrade-warn') !== false && strpos($cmp, 'Prepare to go back') !== false);
@unlink($pkgDir . '/emsfb.php'); @rmdir($pkgDir);

/* U1: Pro back after a straight rollback */
$code = md5('site.test') . '@efbx';
$GLOBALS['O']['emsfb_pro_activeCode'] = S::seal_value($code);
$GLOBALS['O']['emsfb_pro'] = '0';
$GLOBALS['O']['emsfb_license_lapse_cause'] = 'domain';
t('U1: the code valid for this domain gives Pro back (emsfb_pro 1, the cause cleared)', $has && S::restore_pro() === true && $GLOBALS['O']['emsfb_pro'] === 1 && !isset($GLOBALS['O']['emsfb_license_lapse_cause']));
$GLOBALS['O']['emsfb_pro'] = '0'; $GLOBALS['O']['emsfb_license_lapse_cause'] = 'domain';
$GLOBALS['O']['emsfb_pro_activeCode'] = S::seal_value(md5('other.test') . '@efbx');
t('U1: a code of another domain stays refused', $has && S::restore_pro() === false && $GLOBALS['O']['emsfb_pro'] === '0');
$GLOBALS['O']['emsfb_pro_activeCode'] = S::seal_value($code);
$GLOBALS['O']['emsfb_license_lapse_cause'] = 'expired';
t('U1: an expired licence is not given back', $has && S::restore_pro() === false && $GLOBALS['O']['emsfb_pro'] === '0');
$GLOBALS['O']['emsfb_license_lapse_cause'] = 'domain';
S::maybe_migrate();
t('U1: it runs on its own (maybe_migrate on init)', $GLOBALS['O']['emsfb_pro'] === 1);

/* QA fix g1 bug 3: 4.3.1 -> dev4 without "Prepare to go back". 4.3.1 never writes emsfb_license_lapse_cause: it only set
 * emsfb_pro to 0 when it read the encrypted code as another domain's. The valid stored code gives Pro back (and asks the
 * licence server soon); no code, or a code of another domain, never does (Q58); a server verdict (expired) still wins. */
$GLOBALS['SCHED'] = array();
if (!function_exists('wp_next_scheduled')) { function wp_next_scheduled($h, $a = array()) { return $GLOBALS['SCHED'][$h] ?? false; } }
if (!function_exists('wp_schedule_single_event')) { function wp_schedule_single_event($t, $h, $a = array()) { $GLOBALS['SCHED'][$h] = $t; return true; } }
$GLOBALS['O']['emsfb_pro'] = '0';
unset($GLOBALS['O']['emsfb_license_lapse_cause']);
$GLOBALS['O']['emsfb_pro_activeCode'] = S::seal_value($code);
$GLOBALS['O']['emsfb_pro_ac_date'] = gmdate('Y-m-d H:i:s');
t('QA g1-3: no cause recorded (4.3.1 round trip) and a valid stored code: Pro is back', $has && S::restore_pro() === true && $GLOBALS['O']['emsfb_pro'] === 1);
t('QA g1-3: ... and the licence server is asked soon (last check made old, a check scheduled)', isset($GLOBALS['SCHED']['emsfb_revalidate_license']) && strtotime($GLOBALS['O']['emsfb_pro_ac_date']) < time() - 7 * 86400);
$GLOBALS['O']['emsfb_pro'] = '0';
$GLOBALS['O']['emsfb_pro_activeCode'] = S::seal_value(md5('other.test') . '@efbx');
t('QA g1-3: no cause recorded, a code of another domain: no Pro', $has && S::restore_pro() === false && $GLOBALS['O']['emsfb_pro'] === '0');
unset($GLOBALS['O']['emsfb_pro_activeCode']);
t('QA g1-3: no cause recorded and no code: no Pro (Q58)', $has && S::restore_pro() === false && $GLOBALS['O']['emsfb_pro'] === '0');
// QA round 4: the refusal records why (cause "code"): the card asks for the activation code, not "subscription has ended".
t('R4: the refused restore (no code) records the cause "code"', ($GLOBALS['O']['emsfb_license_lapse_cause'] ?? '') === 'code', $GLOBALS['O']['emsfb_license_lapse_cause'] ?? '');
$GLOBALS['O']['emsfb_pro_activeCode'] = S::seal_value($code);
$r4 = array(S::restore_pro(), $GLOBALS['O']['emsfb_pro'], $GLOBALS['O']['emsfb_license_lapse_cause'] ?? '');
t('R4: ... the code entered again (valid here) still gives Pro back, the cause cleared', $r4 === array(true, 1, ''), $r4);
$GLOBALS['O']['emsfb_pro'] = '0'; unset($GLOBALS['O']['emsfb_license_lapse_cause']);
$GLOBALS['O']['emsfb_pro_activeCode'] = S::seal_value(md5('other.test') . '@efbx');
$r4 = array(S::restore_pro(), $GLOBALS['O']['emsfb_license_lapse_cause'] ?? '');
t('R4: another site\'s code refused with no cause recorded: the cause "code" too', $r4 === array(false, 'code'), $r4);
unset($GLOBALS['O']['emsfb_license_lapse_cause']);
$GLOBALS['O']['emsfb_pro_activeCode'] = S::seal_value($code);
$GLOBALS['O']['emsfb_license_lapse_cause'] = 'not_found';
t('QA g1-3: the server said the code does not exist: not given back', $has && S::restore_pro() === false && $GLOBALS['O']['emsfb_pro'] === '0');
$GLOBALS['O']['emsfb_license_lapse_cause'] = 'domain';
S::restore_pro();

/* S24 */
$GLOBALS['O'][S::UNREADABLE] = array('emsfb_pro_activeCode' => time() - 10 * 86400);
t('S24: 10 days after the code became unreadable the plan is kept (20 days left)', $has && (int) round(S::code_grace_left() / 86400) === 20);
$GLOBALS['O'][S::UNREADABLE] = array('activeCode' => time() - 31 * 86400);
t('S24: after 30 days the grace period is over', $has && S::code_grace_left() === 0);
$fx = (string) file_get_contents("$root/includes/functions.php");
t('S24: is_efb_pro() keeps the plan only while code_grace_left() > 0, then the domain-lapse path (the code is kept)', strpos($fx, 'if (\Emsfb\Setting_Secrets::code_grace_left() > 0) {') !== false && strpos($fx, "update_option('emsfb_pro', 0);\n\t\t\t\t\t\$this->license_lapse_cause_efb('domain');\n\t\t\t\t\t\$this->emsfb_pro_log('is_efb_pro: the stored activation code still cannot be decrypted") !== false);
unset($GLOBALS['O'][S::UNREADABLE]);

/* S100 */
$GLOBALS['MAIL'] = array(); $GLOBALS['TR'] = array(); $GLOBALS['O']['admin_email'] = 'owner@example.test';
efbFunction::set_setting_Emsfb((object) array('captcha_hcaptcha' => array('public' => array('site' => 'efbx-hc-site'), 'secret' => array('secret' => S::seal_value('efbx-hc-secret')))), 'owner@example.test');
$GLOBALS['salt'] = 'salt-two';   // the site's security keys changed
if (method_exists('\Emsfb\Setting_Secrets', 'scan_captcha')) { S::scan_captcha(true); S::mark('captcha_turnstile', true); }
t('S100: an add-on provider\'s unreadable key is flagged (the hourly check)', isset(S::flags()['captcha_hcaptcha']));
t('S100: one e-mail to the admin (not one per key)', count($GLOBALS['MAIL']) === 1, $GLOBALS['MAIL']);
$n = S::forget_unreadable();
$row = json_decode($GLOBALS['wpdb']->last(), true);
t('S100: "Remove the unreadable CAPTCHA keys" removes its secret, keeps its site key, and the flag goes', $n >= 1 && $row['captcha_hcaptcha']['secret'] === array() && $row['captcha_hcaptcha']['public']['site'] === 'efbx-hc-site' && !isset(S::flags()['captcha_hcaptcha']), $row['captcha_hcaptcha'] ?? null);
$GLOBALS['salt'] = 'salt-one';

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
