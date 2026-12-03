<?php
/**
 * P2 review R23 / R24 (SEC-05 after a change of the site's security keys). Before: a secret encrypted under the old
 * keys read as '' and
 *  - R24: any settings write (another key, a whole-row write-back, an add-on migration) wrote that '' over the stored
 *    ciphertext, so putting the old keys back could not bring the secrets back;
 *  - R23: is_efb_pro() read the activation code as '' on an ordinary page view and deleted emsfb_pro (a paying site
 *    dropped to no plan); reCAPTCHA fell back to the soft check and only the plugin's own screens said so.
 * Now an unreadable secret is never wiped: its ciphertext is kept and flagged (option emsfb_secrets_unreadable), the
 * plan is kept, and a notice on the Dashboard, the Plugins screen and the plugin's screens asks the admin to enter the
 * keys again (or to put the old security keys back). Only the admin's "Remove the unreadable CAPTCHA keys" clears them.
 *
 * The real Setting_Secrets, efbFunction::set_setting_Emsfb() and efbFunction::is_efb_pro() on a tiny WordPress.
 *
 * Run: php tests/test-p2r-sec05-unreadable.php
 */
define('ABSPATH', __DIR__ . '/');
$root = dirname(__DIR__);
$passed = 0; $failed = 0;
function t($name, $ok, $info = null) {
	global $passed, $failed;
	if ($ok) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}" . ($info !== null ? '  ' . substr(is_string($info) ? $info : json_encode($info, JSON_UNESCAPED_UNICODE), 0, 400) : '') . "\n"; $failed++;
}
/* ---- a tiny WordPress: filters, options (with their filters), transients, caches ---- */
$GLOBALS['F'] = array(); $GLOBALS['O'] = array(); $GLOBALS['TR'] = array(); $GLOBALS['salt'] = 'salt-one';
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
function get_setting_Emsfb($mode = 'decoded') { $r = $GLOBALS['wpdb']->last(); $d = $r ? json_decode($r) : null; return is_object($d) ? \Emsfb\Setting_Secrets::open($d) : $d; }
function current_user_can($c) { return !empty($GLOBALS['can']); }
function esc_html__($s, $d = '') { return $s; }
function esc_html($s) { return $s; }
function esc_attr($s) { return $s; }
function esc_url($s) { return $s; }
function __($s, $d = '') { return $s; }
function admin_url($p = '') { return 'http://example.test/wp-admin/' . $p; }
function wp_nonce_field($a, $n = '_wpnonce', $r = true, $e = true) { $h = '<input type="hidden" name="' . $n . '" value="nonce-' . $a . '">'; if ($e) echo $h; return $h; }
function get_current_screen() { return (object) array('id' => $GLOBALS['screen'] ?? 'dashboard'); }
function sanitize_text_field($s) { return trim((string) $s); }
function wp_unslash($s) { return $s; }
function number_format_i18n($n) { return (string) $n; }
function _n($a, $b, $n, $d = '') { return $n == 1 ? $a : $b; }

class EfbSecDb {
	public $prefix = 'wp_';
	public $rows = array();
	public $last_error = '';
	public function suppress_errors($s = true) { return false; }
	public function last() { return $this->rows ? end($this->rows)['setting'] : null; }
	public function get_var($q) {
		if (stripos($q, 'COUNT(*)') !== false) return count($this->rows);
		if (stripos($q, 'MAX(id)') !== false) return $this->rows ? max(array_keys($this->rows)) : null;
		if (stripos($q, 'SELECT setting') !== false) return $this->last();
		return null;
	}
	public function update($t, $data, $where) { $this->rows[$where['id']] = array_merge($this->rows[$where['id']], $data); return 1; }
	public function insert($t, $data) { $this->rows[count($this->rows) + 1] = $data; return 1; }
}
$GLOBALS['wpdb'] = new EfbSecDb();

/* The real set_setting_Emsfb() (functions.php) and Emsfb::settings_option_efb() (class-Emsfb.php). */
$src = (string) file_get_contents("$root/includes/functions.php");
$a = strpos($src, '/** Whether this request holds the settings lock');
$b = strpos($src, "\n    }\n", strpos($src, 'public static function set_setting_Emsfb'));
$ia = strpos($src, '	public function is_efb_pro($s=1) {');
$ib = strpos($src, "\n	}\n", $ia);
$xa = strpos($src, '	/** R23: whether the stored activation code');
$xb = $xa === false ? false : strpos($src, "\n	}\n", $xa);
eval('class efbFunction { public $log = array(); public function validated_pro_efb($s) { return $s === md5(\'example.test\'); } public function is_farsi_offline_license_efb() { return false; } public function emsfb_pro_log($m, $k = \'\') { $this->log[] = $m; } public function license_lapse_cause_efb($c) { $this->log[] = \'lapse:\' . $c; } '
	. substr($src, $a, $b - $a + 6) . substr($src, $ia, $ib - $ia + 3) . ($xa !== false ? substr($src, $xa, $xb - $xa + 3) : '') . ' }');
$csrc = (string) file_get_contents("$root/includes/class-Emsfb.php");
preg_match('/    public static function settings_option_efb\(\$json\) \{.*?\n    \}\n/s', $csrc, $om);
eval('class Emsfb { ' . ($om[0] ?? '') . ' }');

if (!is_readable("$root/includes/class-Emsfb-setting-secrets.php")) { t('includes/class-Emsfb-setting-secrets.php exists', false); echo "\nRESULTS: {$passed} passed, {$failed} failed\n"; exit(1); }
require "$root/includes/class-Emsfb-setting-secrets.php";
use Emsfb\Setting_Secrets as S;
S::register();
$enc = function ($v) { return is_string($v) && strpos($v, 'enc:v1:') === 0; };

$CODE = md5('example.test') . '@EFBXLICENCE';
$GLOBALS['salt'] = 'salt-one';
efbFunction::set_setting_Emsfb((object) array('secretKey' => 'efbx-rc2-secret-0123456789', 'siteKey' => 'efbx-site-public', 'activeCode' => $CODE, 'email_key' => 'efbxmailkey99', 'emailSupporter' => 'owner@example.test', 'smtp' => '1'), 'owner@example.test');
update_option('emsfb_pro_activeCode', $CODE);
update_option('emsfb_pro', 1);
$sealed_row = json_decode($GLOBALS['wpdb']->last());
$sealed_opt = $GLOBALS['O']['emsfb_pro_activeCode'];
t('set-up: the row and the option hold the secrets encrypted under the first keys', $enc($sealed_row->secretKey) && $enc($sealed_row->activeCode) && $enc($sealed_opt));

/* ---- R24: a settings write under other keys keeps the ciphertext ---- */
$GLOBALS['salt'] = 'salt-two';
efbFunction::set_setting_Emsfb((object) array('smtp' => '0'), 'owner@example.test');
$r = json_decode($GLOBALS['wpdb']->last());
t('R24 a write of another key under other security keys keeps each unreadable secret as stored (not \'\')', $r->secretKey === $sealed_row->secretKey && $r->activeCode === $sealed_row->activeCode && $r->email_key === $sealed_row->email_key && $r->smtp === '0', $r);
$whole = get_setting_Emsfb();
t('R24 (the opened copy reads the unreadable secret as \'\', nothing is sent with it)', $whole->secretKey === '' && $whole->activeCode === '');
efbFunction::set_setting_Emsfb($whole, 'owner@example.test');
$r = json_decode($GLOBALS['wpdb']->last());
t('R24 a whole-row write-back of that copy keeps the ciphertext', $r->secretKey === $sealed_row->secretKey && $r->activeCode === $sealed_row->activeCode, $r);
update_option('emsfb_pro_activeCode', '');
t('R24 update_option(emsfb_pro_activeCode, \'\') keeps the unreadable stored code', $GLOBALS['O']['emsfb_pro_activeCode'] === $sealed_opt);
$GLOBALS['salt'] = 'salt-one';
$back = \Emsfb\Setting_Secrets::open(json_decode($GLOBALS['wpdb']->last()));
t('R24 with the first keys back, every secret reads as it was', $back->secretKey === 'efbx-rc2-secret-0123456789' && $back->activeCode === $CODE && $back->email_key === 'efbxmailkey99' && get_option('emsfb_pro_activeCode') === $CODE, $back);

/* ---- R23: the plan is kept ---- */
$GLOBALS['salt'] = 'salt-two';
$fn = new efbFunction();
$pro = $fn->is_efb_pro(1);
t('R23 is_efb_pro() with an activation code it cannot read: Pro is kept (true), emsfb_pro is not deleted', $pro === true && isset($GLOBALS['O']['emsfb_pro']) && (int) $GLOBALS['O']['emsfb_pro'] === 1, array($pro, $GLOBALS['O']['emsfb_pro'] ?? 'deleted'));
t('R23 and the code is not overwritten', $GLOBALS['O']['emsfb_pro_activeCode'] === $sealed_opt);
$GLOBALS['salt'] = 'salt-one';
t('R23 with the first keys back the code checks as before', $fn->is_efb_pro(1) === true && get_option('emsfb_pro_activeCode') === $CODE);

/* ---- the flag and the notice ---- */
$GLOBALS['O']['emsfb_secrets_unreadable'] = null; unset($GLOBALS['O']['emsfb_secrets_unreadable']);
$GLOBALS['salt'] = 'salt-two';
get_setting_Emsfb();
get_option('emsfb_pro_activeCode');
$flag = get_option('emsfb_secrets_unreadable', array());
t('the unreadable keys are kept for the other screens (option emsfb_secrets_unreadable)', is_array($flag) && isset($flag['secretKey'], $flag['activeCode']), $flag);
$GLOBALS['can'] = true; $GLOBALS['screen'] = 'dashboard';
ob_start(); \Emsfb\Setting_Secrets::notice(); $html = ob_get_clean();
t('the notice shows on the Dashboard (not only on the plugin\'s own screens) and names what to do', strpos($html, 'efb-secrets-unreadable') !== false && stripos($html, 'security keys') !== false && strpos($html, 'reCAPTCHA') !== false && stripos($html, 'activation code') !== false, $html);
t('it says what the visitors get meanwhile (no silent CAPTCHA drop) and that the plan is kept', stripos($html, 'hidden') !== false && stripos($html, 'plan') !== false, $html);
$GLOBALS['screen'] = 'edit-post';
ob_start(); \Emsfb\Setting_Secrets::notice(); $none = ob_get_clean();
t('not on an unrelated screen (Posts)', $none === '');
$GLOBALS['can'] = false; $GLOBALS['screen'] = 'dashboard';
ob_start(); \Emsfb\Setting_Secrets::notice(); $none = ob_get_clean();
t('not for a user who cannot manage options', $none === '');
$GLOBALS['can'] = true;
/* a new value entered again clears its flag */
efbFunction::set_setting_Emsfb((object) array('secretKey' => 'efbx-rc2-secret-NEW-55'), 'owner@example.test');
$flag = get_option('emsfb_secrets_unreadable', array());
t('entering the CAPTCHA secret again stores it readable and clears its flag', \Emsfb\Setting_Secrets::open(json_decode($GLOBALS['wpdb']->last()))->secretKey === 'efbx-rc2-secret-NEW-55' && !isset($flag['secretKey']) && isset($flag['activeCode']), $flag);
/* explicit removal */
$sealed_now = json_decode($GLOBALS['wpdb']->last());
$GLOBALS['salt'] = 'salt-three';
get_setting_Emsfb();
$n = \Emsfb\Setting_Secrets::forget_unreadable();
$r = json_decode($GLOBALS['wpdb']->last());
t('"Remove the unreadable CAPTCHA keys" (the admin\'s explicit choice) clears the CAPTCHA secret', $r->secretKey === '' && $n >= 1, $r);
t('… but never the activation code (the admin enters it again; the plan stays)', $r->activeCode === $sealed_now->activeCode && $GLOBALS['O']['emsfb_pro_activeCode'] === $sealed_opt);
$flag = get_option('emsfb_secrets_unreadable', array());
t('… and its flag goes, the activation code\'s stays', !isset($flag['secretKey']) && isset($flag['activeCode']), $flag);
/* readable again → no flag */
$GLOBALS['salt'] = 'salt-one';
get_setting_Emsfb(); get_option('emsfb_pro_activeCode');
$flag = get_option('emsfb_secrets_unreadable', array());
t('with the first keys back, the activation code reads again and the flag is gone', empty($flag['activeCode']), $flag);

/* ---- unchanged: a site with no code at all still loses the plan ---- */
$GLOBALS['O'] = array('emsfb_pro' => 1);
$GLOBALS['wpdb']->rows = array();
efbFunction::set_setting_Emsfb((object) array('activeCode' => '', 'emailSupporter' => 'owner@example.test'), 'owner@example.test');
t('unchanged: no activation code anywhere (nothing unreadable): is_efb_pro() is false and emsfb_pro is deleted, as before', (new efbFunction())->is_efb_pro(1) === false && !isset($GLOBALS['O']['emsfb_pro']));

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
