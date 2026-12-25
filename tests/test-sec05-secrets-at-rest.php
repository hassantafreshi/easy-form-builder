<?php
/**
 * SEC-05 / F12-1 (phase 2): the secrets of the settings are encrypted at rest (includes/class-Emsfb-setting-secrets.php).
 * Before, the reCAPTCHA secrets, the activation code and the e-mail link key were plain text in the settings row, its
 * transient and the options emsfb_pro_activeCode / emsfb_email_key.
 *
 *  - Setting_Secrets: seal() / open() of a row (object, array, JSON) with the payment framework's helper; an unchanged
 *    value keeps its stored text; the payment add-ons' row keys, site keys and other keys are untouched; a JSON without
 *    an encrypted value passes byte for byte; a secret from other security keys reads as '' and is reported;
 *  - efbFunction::set_setting_Emsfb() (the real method, an in-memory table): the row, the transient and the option copy
 *    never hold a secret in plain text; a whole-row write-back keeps the row byte for byte; a row without secrets is
 *    written as before;
 *  - the option filters (emsfb_pro_activeCode, emsfb_email_key): get_option() gives plain text, update_option() stores it
 *    encrypted;
 *  - migrate() on a 4.3.1 settings row: written encrypted, read back, the site marked; a second run does nothing;
 *  - EFB_SECRETS_PLAINTEXT (going back to an older release): the same migration writes them back in plain text
 *    (a second process: php tests/test-sec05-secrets-at-rest.php plain);
 *  - page_copy(): efb_var.setting has no secret.
 * The real site (a 4.3.1 row moved on a request, reCAPTCHA still verified, nothing in efb_var or a public page):
 * php tests/test-sec05-secrets-at-rest-http.php.
 *
 * Run: php tests/test-sec05-secrets-at-rest.php
 */
define('ABSPATH', __DIR__ . '/');
$PLAIN = isset($argv[1]) && $argv[1] === 'plain';
if ($PLAIN) define('EFB_SECRETS_PLAINTEXT', true);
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
function get_setting_Emsfb($mode = 'decoded') { return true; }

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
eval('class efbFunction { ' . substr($src, $a, $b - $a + 6) . ' }');
$csrc = (string) file_get_contents("$root/includes/class-Emsfb.php");
preg_match('/    public static function settings_option_efb\(\$json\) \{.*?\n    \}\n/s', $csrc, $om);
eval('class Emsfb { ' . ($om[0] ?? '') . ' }');

if (!is_readable("$root/includes/class-Emsfb-setting-secrets.php")) { t('includes/class-Emsfb-setting-secrets.php exists', false); echo "\nRESULTS: {$passed} passed, {$failed} failed\n"; exit(1); }
require "$root/includes/class-Emsfb-setting-secrets.php";
use Emsfb\Setting_Secrets as S;
S::register();
$enc = function ($v) { return is_string($v) && strpos($v, 'enc:v1:') === 0; };

/* A settings row as 4.3.1 kept it (made-up values). */
$SECRETS = array('secretKey' => 'efbx-rc2-secret-0123456789', 'rciSecretKey' => 'efbx-rci-secret-0123456789', 'rc3SecretKey' => 'efbx-rc3-secret-0123456789', 'activeCode' => 'EFBXLICENCE-12345678', 'email_key' => 'efbxmailkey99');
$ROW431 = array_merge(array('siteKey' => 'efbx-site-key-public', 'emailSupporter' => 'owner@example.test', 'apiKeyMap' => 'efbx-map-key-public', 'stripeSKey' => 'sk_test_efbx_gateway_key', 'payToken' => 'efbx-zarinpal-merchant', 'hcSecretKey' => '', 'smtp' => '1', 'package_type' => 1, 'efb_version' => '4.3.1'), $SECRETS);

if (!$PLAIN) {
	/* ---- 1. seal / open ---- */
	$sealed = S::seal((object) $ROW431, null, $ch);
	$all = true; foreach ($SECRETS as $k => $v) $all = $all && $enc($sealed->$k);
	t('seal(): the reCAPTCHA secrets, the activation code and the e-mail link key are encrypted', $all && $ch === true, $sealed);
	t('seal(): site keys, the map key, other settings and an empty secret are unchanged', $sealed->siteKey === $ROW431['siteKey'] && $sealed->apiKeyMap === $ROW431['apiKeyMap'] && $sealed->smtp === '1' && $sealed->hcSecretKey === '');
	t('seal(): the payment add-ons\' row keys (stripeSKey, payToken) are left for their add-ons (plain, they move them)', $sealed->stripeSKey === $ROW431['stripeSKey'] && $sealed->payToken === $ROW431['payToken']);
	$json = json_encode($sealed);
	t('the stored JSON holds none of the secrets', !preg_match('/efbx-rc|EFBXLICENCE|efbxmailkey/', $json), $json);
	$open = S::open($sealed);
	$same = true; foreach ($SECRETS as $k => $v) $same = $same && $open->$k === $v;
	t('open(): every secret back in plain text (object)', $same, $open);
	$oj = json_decode(S::open($json), true);
	t('open(): the same from the JSON text and from an array', $oj['secretKey'] === $SECRETS['secretKey'] && S::open(json_decode($json, true))['activeCode'] === $SECRETS['activeCode']);
	$again = S::seal($open, $sealed, $ch2);
	t('seal() of unchanged values with the stored row keeps the stored text (no new row)', $again->secretKey === $sealed->secretKey && $again->activeCode === $sealed->activeCode && $ch2 === true);
	$open->secretKey = 'efbx-rc2-secret-NEW-98765';
	$new = S::seal($open, $sealed);
	t('a changed secret gets a new text', $new->secretKey !== $sealed->secretKey && $enc($new->secretKey) && $new->rciSecretKey === $sealed->rciSecretKey);
	$plainJson = '{"siteKey":"","secretKey":"","emailSupporter":"","femail":"no-reply@example.test"}';
	t('a JSON row without secrets passes seal() and open() byte for byte', S::seal($plainJson) === $plainJson && S::open($plainJson) === $plainJson);
	$m = S::seal((object) array('secretKey' => '••••••'), $sealed);
	t('the option copy\'s mask ("••••••") written back keeps the stored secret', $m->secretKey === $sealed->secretKey);
	t('seal() never encrypts twice', S::seal($sealed)->secretKey === $sealed->secretKey);
	$GLOBALS['salt'] = 'salt-two';
	$lost = S::open($sealed);
	t('other security keys: the secret reads as empty (never the encrypted text), and is reported', $lost->secretKey === '' && in_array('secretKey', S::unreadable(), true), S::unreadable());
	$GLOBALS['salt'] = 'salt-one';
	$pc = S::page_copy((object) array_merge($ROW431, array('rc3SecretKey' => array('set' => true))));
	t('page_copy(): a secret Captcha\\Admin::redact_settings() already gave as {"set":true} stays so', $pc->rc3SecretKey === array('set' => true));
	t('page_copy() (efb_var.setting): no secret, no activation code, no e-mail key, no payment token', !preg_match('/efbx-rc|EFBXLICENCE|efbxmailkey|efbx-zarinpal|sk_test/', json_encode($pc)) && $pc->activeCode === '••••••' && $pc->siteKey === $ROW431['siteKey'], $pc);

	/* ---- 2. set_setting_Emsfb() ---- */
	$GLOBALS['wpdb']->rows = array();
	efbFunction::set_setting_Emsfb((object) $ROW431, 'owner@example.test');
	$row = $GLOBALS['wpdb']->last();
	t('set_setting_Emsfb(): the row holds the secrets encrypted', !preg_match('/efbx-rc|EFBXLICENCE|efbxmailkey/', $row) && $enc(json_decode($row)->secretKey), $row);
	t('… the transient too', $GLOBALS['TR']['emsfb_settings_transient'] === $row);
	t('… and the option copy has only masks', !preg_match('/efbx-rc|EFBXLICENCE|efbxmailkey|enc:v1:/', $GLOBALS['O']['emsfb_settings']));
	$whole = S::open(json_decode($row));
	efbFunction::set_setting_Emsfb($whole, 'owner@example.test');
	t('a whole-row write-back (read, hand back) leaves the row byte for byte', $GLOBALS['wpdb']->last() === $row);
	efbFunction::set_setting_Emsfb((object) array('smtp' => '0'), 'owner@example.test');
	$r2 = json_decode($GLOBALS['wpdb']->last());
	t('a write of another key keeps every secret as stored (the wipe guard)', $r2->secretKey === json_decode($row)->secretKey && $r2->smtp === '0');
	efbFunction::set_setting_Emsfb((object) array('secretKey' => 'efbx-rc2-secret-CHANGED-1'), 'owner@example.test');
	$r3 = json_decode($GLOBALS['wpdb']->last());
	t('a new secret is stored encrypted and reads back', $enc($r3->secretKey) && S::open($r3)->secretKey === 'efbx-rc2-secret-CHANGED-1');
	$GLOBALS['wpdb']->rows = array();
	efbFunction::set_setting_Emsfb('{"siteKey":"","secretKey":"","femail":"no-reply@example.test"}');
	t('a row without secrets is written as before (byte for byte)', $GLOBALS['wpdb']->last() === '{"siteKey":"","secretKey":"","femail":"no-reply@example.test"}', $GLOBALS['wpdb']->last());

	/* ---- 3. the options ---- */
	update_option('emsfb_pro_activeCode', 'EFBXLICENCE-12345678');
	t('update_option(emsfb_pro_activeCode): stored encrypted; get_option(): plain text', $enc($GLOBALS['O']['emsfb_pro_activeCode']) && get_option('emsfb_pro_activeCode') === 'EFBXLICENCE-12345678');
	$st = $GLOBALS['O']['emsfb_pro_activeCode'];
	update_option('emsfb_pro_activeCode', 'EFBXLICENCE-12345678');
	t('… the same value again keeps the stored text', $GLOBALS['O']['emsfb_pro_activeCode'] === $st);
	update_option('emsfb_email_key', 'efbxmailkey99');
	t('emsfb_email_key: the same', $enc($GLOBALS['O']['emsfb_email_key']) && get_option('emsfb_email_key') === 'efbxmailkey99');
	update_option('emsfb_pro_activeCode', '');
	t('an empty value stays empty', $GLOBALS['O']['emsfb_pro_activeCode'] === '' && get_option('emsfb_pro_activeCode') === '');

	/* ---- 4. migrate() on a 4.3.1 row ---- */
	$GLOBALS['wpdb']->rows = array(1 => array('setting' => json_encode($ROW431)));
	$GLOBALS['O'] = array('emsfb_pro_activeCode' => 'EFBXLICENCE-12345678', 'emsfb_email_key' => 'efbxmailkey99');
	$GLOBALS['TR'] = array();
	t('a 4.3.1 row needs the move', S::needs_move(json_decode($GLOBALS['wpdb']->last(), true)));
	$done = S::migrate();
	$row = $GLOBALS['wpdb']->last();
	$d = json_decode($row, true);
	t('migrate(): done, the site is marked (emsfb_secrets_at_rest = the version of the move, 2 since upgrade audit U4/U5)', $done === true && (int) $GLOBALS['O']['emsfb_secrets_at_rest'] >= 1);
	t('migrate(): the row\'s secrets are encrypted and read back as they were', !preg_match('/efbx-rc|EFBXLICENCE|efbxmailkey/', $row) && S::open($d)['rc3SecretKey'] === $SECRETS['rc3SecretKey'] && S::open($d)['email_key'] === $SECRETS['email_key'], $row);
	t('migrate(): every other key of the row is kept (site key, e-mail, plan, gateway keys for their add-ons)', $d['siteKey'] === $ROW431['siteKey'] && $d['emailSupporter'] === 'owner@example.test' && (int) $d['package_type'] === 1 && $d['stripeSKey'] === $ROW431['stripeSKey'] && $d['efb_version'] === '4.3.1');
	t('migrate(): the two options are encrypted and read as before', $enc($GLOBALS['O']['emsfb_pro_activeCode']) && $enc($GLOBALS['O']['emsfb_email_key']) && get_option('emsfb_pro_activeCode') === 'EFBXLICENCE-12345678' && get_option('emsfb_email_key') === 'efbxmailkey99');
	$n = count($GLOBALS['wpdb']->rows);
	S::maybe_migrate();
	t('a second run does nothing (marked)', $GLOBALS['wpdb']->last() === $row && count($GLOBALS['wpdb']->rows) === $n);
	// For the plain-text process.
	file_put_contents(sys_get_temp_dir() . '/efb-sec05-state.json', json_encode(array('rows' => $GLOBALS['wpdb']->rows, 'O' => $GLOBALS['O'])));

	/* ---- 5. going back: EFB_SECRETS_PLAINTEXT ---- */
	$out = array(); $code = 0;
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' plain 2>&1', $out, $code);
	foreach ($out as $l) if (strpos($l, '[') === 0) echo '  ' . $l . "\n";
	t('EFB_SECRETS_PLAINTEXT: the plain-text process passed', $code === 0, implode(' | ', array_slice($out, -3)));
	@unlink(sys_get_temp_dir() . '/efb-sec05-state.json');

	/* ---- 6. wiring in core ---- */
	$pub = (string) file_get_contents("$root/includes/class-Emsfb-public.php");
	$adm = (string) file_get_contents("$root/includes/admin/class-Emsfb-admin.php");
	t('get_setting_Emsfb() opens the settings for its caller and caches them encrypted', strpos($csrc, "if (\$sk) \$result = \\Emsfb\\Setting_Secrets::open(\$result);") !== false && strpos($csrc, "\\Emsfb\\Setting_Secrets::key_ready()) \$staticCache[\$mode] = \$result;") !== false && strpos($csrc, "\$cached = \\Emsfb\\Setting_Secrets::open(\$cached);") !== false);
	t('the submit handler\'s cache holds them encrypted', strpos($pub, "\\Emsfb\\Setting_Secrets::seal(\$settings)") !== false);
	t('efb_var.setting of the Create, Panel and Add-ons screens is page_copy()', substr_count((string) file_get_contents("$root/includes/admin/class-Emsfb-create.php") . file_get_contents("$root/includes/admin/class-Emsfb-panel.php") . file_get_contents("$root/includes/admin/class-Emsfb-addon.php"), '\'setting\'=>class_exists(\'\\\\Emsfb\\\\Setting_Secrets\') ? \\Emsfb\\Setting_Secrets::page_copy(') === 3);
	t('the settings save keeps the stored e-mail link key', strpos($adm, "\$m['email_key'] = \$ac->email_key;") !== false);
} else {
	$st = json_decode((string) @file_get_contents(sys_get_temp_dir() . '/efb-sec05-state.json'), true);
	$GLOBALS['wpdb']->rows = $st['rows'] ?? array();
	$GLOBALS['O'] = $st['O'] ?? array();
	t('plain text: the encrypted row needs the move back', S::needs_move(json_decode($GLOBALS['wpdb']->last(), true)));
	S::maybe_migrate();
	$d = json_decode($GLOBALS['wpdb']->last(), true);
	$ok = true; foreach ($SECRETS as $k => $v) $ok = $ok && $d[$k] === $v;
	t('plain text: the row holds the secrets as 4.3.1 read them', $ok, $d);
	t('plain text: the options too, and the site is no longer marked', $GLOBALS['O']['emsfb_pro_activeCode'] === 'EFBXLICENCE-12345678' && $GLOBALS['O']['emsfb_email_key'] === 'efbxmailkey99' && !isset($GLOBALS['O']['emsfb_secrets_at_rest']), $GLOBALS['O']);
	efbFunction::set_setting_Emsfb((object) array('secretKey' => 'efbx-rc2-secret-LATER-11'), 'owner@example.test');
	t('plain text: a later save stays plain text', json_decode($GLOBALS['wpdb']->last())->secretKey === 'efbx-rc2-secret-LATER-11');
	update_option('emsfb_email_key', 'efbxmailkey-later');
	t('plain text: a later option write too', $GLOBALS['O']['emsfb_email_key'] === 'efbxmailkey-later');
}
echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
