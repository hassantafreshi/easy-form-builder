<?php
/**
 * R6 G4-7: "Remove the unreadable CAPTCHA keys" asks first (decision 23). The notice's button opens a confirmation in
 * place (a plain link without JavaScript) that lists the keys, says the forms keep working with the fallback checks
 * and where new keys go (Settings, Captchas), with "Remove these keys" and "Cancel". The server removes nothing
 * without confirm=1: it sends the admin back with the confirmation open, at its heading (focus lands there without
 * JavaScript too; QA r7 B5).
 *
 * Run: php tests/test-secrets-forget-confirm.php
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
class EfbRedirect extends Exception {}
function check_admin_referer($a) { return true; }
function wp_get_referer() { return 'http://example.test/wp-admin/index.php'; }
function wp_safe_redirect($u) { throw new EfbRedirect($u); }
function add_query_arg($k, $v, $u) { return $u . (strpos($u, '?') === false ? '?' : '&') . $k . '=' . $v; }
function remove_query_arg($k, $u = '') { return preg_replace('/[?&](' . implode('|', (array) $k) . ')=[^&#]*/', '', (string) $u); }
function wp_die($m = '', $t = '', $a = array()) { throw new Exception('die'); }
function esc_url_raw($s) { return $s; }
function wp_print_inline_script_tag($js, $attr = array()) { echo '<script>' . $js . '</script>'; }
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

$GLOBALS['salt'] = 'salt-one';
efbFunction::set_setting_Emsfb((object) array('secretKey' => 'efbx-rc2-secret-0123456789', 'siteKey' => 'efbx-site-public', 'emailSupporter' => 'owner@example.test'), 'owner@example.test');
$sealed = json_decode($GLOBALS['wpdb']->last())->secretKey;
$GLOBALS['salt'] = 'salt-two';
get_setting_Emsfb();
$GLOBALS['can'] = true; $GLOBALS['screen'] = 'dashboard';
$_SERVER['REQUEST_URI'] = '/wp-admin/index.php';

ob_start(); S::notice(); $html = ob_get_clean();
t('set-up: the notice is shown for the unreadable reCAPTCHA secret', strpos($html, 'efb-secrets-unreadable') !== false, $html);
preg_match_all('#<form[^>]*>.*?</form>#s', $html, $forms);
$forget = array_values(array_filter($forms[0], function ($f) { return strpos($f, 'efb_secrets_forget') !== false; }));
t('the only form that removes keys carries confirm=1 (no one-click removal)', count($forget) === 1 && preg_match('/name="confirm" value="1"/', $forget[0]), $forms[0]);
t('the notice\'s button opens the confirmation: a link (works without JavaScript) with aria-expanded and aria-controls', (bool) preg_match('#<a [^>]*id="efb-secrets-forget-open"[^>]*>#', $html, $op) && strpos($op[0], 'efb_secrets_confirm=1') !== false && strpos($op[0], 'aria-expanded="false"') !== false && strpos($op[0], 'aria-controls="efb-secrets-confirm"') !== false, $html);
t('the confirmation is there, hidden until asked for', (bool) preg_match('#<div [^>]*id="efb-secrets-confirm"[^>]*\shidden#', $html), $html);
$panel = preg_match('#<div [^>]*id="efb-secrets-confirm".*?</form>.*?</div>#s', $html, $pm) ? $pm[0] : '';
t('it names the keys that go', strpos($panel, 'the reCAPTCHA secret key') !== false, $panel);
t('it says the forms keep working with the fallback checks', stripos($panel, 'forms keep working') !== false && stripos($panel, 'hidden field') !== false, $panel);
t('it says where new keys go (Settings, Captchas)', strpos($panel, 'Captchas') !== false, $panel);
t('"Remove these keys" and "Cancel"', strpos($panel, 'Remove these keys') !== false && strpos($panel, 'Cancel') !== false, $panel);
t('its heading takes focus (tabindex=-1) and names the panel', (bool) preg_match('#id="efb-secrets-confirm-h"[^>]*tabindex="-1"#', $panel) && strpos($panel, 'aria-labelledby="efb-secrets-confirm-h"') !== false, $panel);
t('Esc closes it and focus goes back to the button', strpos($html, "'Escape'") !== false && strpos($html, 'efb-secrets-forget-open') !== false);

$_GET['efb_secrets_confirm'] = '1';
ob_start(); S::notice(); $open = ob_get_clean();
unset($_GET['efb_secrets_confirm']);
t('without JavaScript (efb_secrets_confirm=1) the confirmation is open', (bool) preg_match('#<div [^>]*id="efb-secrets-confirm"[^>]*>#', $open, $om2) && strpos($om2[0], ' hidden') === false, $open);

$_POST = array('action' => 'efb_secrets_forget');
$to = '';
try { S::forget_action(); } catch (EfbRedirect $e) { $to = $e->getMessage(); }
t('a removal without confirm=1 removes nothing', json_decode($GLOBALS['wpdb']->last())->secretKey === $sealed);
t('… and sends the admin back with the confirmation open', strpos($to, 'efb_secrets_confirm=1') !== false && strpos($to, 'efb_secrets_forgot') === false, $to);
// QA r7 B5: the page opens at the panel's heading (tabindex=-1), so without JavaScript focus lands on it too.
t('… at the panel\'s heading: the address ends with #efb-secrets-confirm-h', substr($to, -strlen('#efb-secrets-confirm-h')) === '#efb-secrets-confirm-h', $to);
t('the notice\'s link (no JavaScript) also goes to #efb-secrets-confirm-h', (bool) preg_match('#<a [^>]*id="efb-secrets-forget-open"[^>]*href="[^"]*\#efb-secrets-confirm-h"#', $html), $html);

$_POST = array('action' => 'efb_secrets_forget', 'confirm' => '1');
$to = '';
try { S::forget_action(); } catch (EfbRedirect $e) { $to = $e->getMessage(); }
t('with confirm=1 the unreadable CAPTCHA key is removed', json_decode($GLOBALS['wpdb']->last())->secretKey === '', json_decode($GLOBALS['wpdb']->last()));
t('… and the result is reported', strpos($to, 'efb_secrets_forgot=1') !== false, $to);

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
