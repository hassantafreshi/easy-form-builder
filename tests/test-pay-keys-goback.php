<?php
/**
 * Release 4.4.0: the payment keys of the older Stripe, PayPal and Persia Pay fields when a site goes back to an older
 * version and updates again (includes/payments/class-Emsfb-payment-keys-back.php), on a tiny WordPress with an in-memory
 * settings table, the real efbFunction::set_setting_Emsfb() and, when linked, the real add-ons' Legacy_Gateway_Keys_V1:
 *  1  "Prepare to go back" writes the keys under the names and in the form 4.3.1 reads, with no add-on loaded;
 *  2  while prepared the add-ons use them and move nothing;
 *  3  "Encrypt the keys again": the add-ons move them again, nothing is left in plain text;
 *  4  a key changed in the older version wins after the next update, also in the new payment field's settings where
 *     these still hold the replaced key; the replaced one is kept encrypted;
 *  5  the same without "Prepare to go back";
 *  6  a key changed in the new payment field since the move is the one given back;
 *  7  a failed write, or a key that cannot be read, loses nothing; a second run changes nothing;
 *  8  requests at the same moment (the first ones after an update): one of them moves the keys, none loses them; also
 *     when one stops in the middle for so long that another takes the settings lock over, and then wakes;
 *  9  the settings lock: only the row this request wrote is let go; a dead request's row costs no extra request.
 *
 * Run: php tests/test-pay-keys-goback.php
 */
define('ABSPATH', __DIR__ . '/');
$root = dirname(__DIR__);
$passed = 0; $failed = 0;
function t($name, $actual, $expected = true) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . json_encode($expected) . ', got ' . substr((string) json_encode($actual), 0, 600) . "\n"; $failed++;
}
$GLOBALS['F'] = array(); $GLOBALS['O'] = array(); $GLOBALS['TR'] = array(); $GLOBALS['salt'] = 'salt-one'; $GLOBALS['ADM'] = true;
function add_filter($h, $cb, $p = 10, $n = 1) { $GLOBALS['F'][$h][] = array($cb, $n); return true; }
function add_action($h, $cb, $p = 10, $n = 1) { return add_filter($h, $cb, $p, $n); }
function apply_filters($h, $v, ...$a) { foreach ($GLOBALS['F'][$h] ?? array() as $f) $v = call_user_func_array($f[0], array_slice(array_merge(array($v), $a), 0, max(1, $f[1]))); return $v; }
function get_option($k, $d = false) { $p = apply_filters('pre_option_' . $k, false, $k, $d); if ($p !== false) return $p; if (!array_key_exists($k, $GLOBALS['O'])) return $d; return apply_filters('option_' . $k, $GLOBALS['O'][$k], $k); }
function update_option($k, $v, $a = null) { $old = get_option($k); $v = apply_filters('pre_update_option_' . $k, $v, $old, $k); if ($v === $old) return false; $GLOBALS['O'][$k] = $v; return true; }
function delete_option($k) { unset($GLOBALS['O'][$k]); return true; }
function wp_set_option_autoload($k, $a) { return true; }
function set_transient($k, $v, $t = 0) { $GLOBALS['TR'][$k] = $v; return true; }
function get_transient($k) { return $GLOBALS['TR'][$k] ?? false; }
function wp_cache_delete($k, $g = '') { return true; }
function wp_json_encode($v, $f = 0) { return json_encode($v, $f); }
function wp_salt($s = '') { return $GLOBALS['salt']; }
function get_current_user_id() { return 1; }
function wp_date($f) { return gmdate($f); }
function is_admin() { return $GLOBALS['ADM']; }
function has_action($h, $cb) { return isset($GLOBALS['ACT'][ltrim($cb[0], '\\')]) ? 4 : false; }
function remove_action($h, $cb, $p) { unset($GLOBALS['ACT'][ltrim($cb[0], '\\')]); return true; }
function current_user_can($c) { return true; }
function check_admin_referer($a) { return true; }
function sanitize_text_field($s) { return $s; }
function wp_unslash($s) { return $s; }
function add_query_arg(...$a) { return is_array($a[0]) ? $a[1] . '?' . http_build_query($a[0]) : $a[2] . '?' . $a[0] . '=' . $a[1]; }
function wp_get_referer() { return ''; }
class EfbRedirect extends Exception {}
function wp_safe_redirect($u) { throw new EfbRedirect($u); }
function emsfb_json_normalize_efb($raw) { return (string) $raw; }
function emsfb_json_decode_efb($raw, $assoc = false) { return json_decode((string) $raw, $assoc); }
function get_setting_Emsfb($mode = 'decoded') { if ($mode === '_clear_cache') return true; $d = json_decode((string) $GLOBALS['wpdb']->get_var('SELECT setting')); return $d ? \Emsfb\Setting_Secrets::open($d) : new stdClass(); }
function __($s, $d = '') { return $s; }
function admin_url($p = '') { return 'http://site.test/wp-admin/' . $p; }
function wp_mail() { return true; }
function esc_attr($s) { return $s; }
function esc_html($s) { return $s; }
function esc_html__($s, $d = '') { return $s; }
function esc_url($s) { return $s; }
function wp_nonce_field(...$a) { return ''; }
function efb_addon_contract_versions() { return array('legacy_gateway' => array('version' => 1.2, 'min' => 1)); }

class EfbGoBackDb {
	public $prefix = 'wp_'; public $options = 'wp_options'; public $rows = array(); public $last_error = ''; public $fail = false; public $writes = 0;
	public $lock = ''; // the value of the lock row, '' = none
	public $after = null; // runs once, right after a stale lock row was removed
	public function suppress_errors($s = true) { return false; }
	public function last() { return $this->rows ? $this->rows[max(array_keys($this->rows))]['setting'] : null; }
	public function prepare($q, ...$a) { return vsprintf(str_replace('%s', "'%s'", $q), $a); }
	public function query($q) {
		$this->step();
		if (strpos($q, 'DELETE') === 0) {
			if ($this->lock === '' || (preg_match("/option_value = '([^']*)'/", $q, $m) && $m[1] !== $this->lock)) return 0;
			$this->lock = '';
			if ($this->after && $m) { $f = $this->after; $this->after = null; $f(); }
			return 1;
		}
		if ($this->lock === '') { preg_match("/VALUES \\('[^']*', '([^']*)'/", $q, $m); $this->lock = $m[1]; return 1; }
		if (class_exists('Fiber') && Fiber::getCurrent()) Fiber::suspend('wait');
		return 0;
	}
	/** Between two steps another request may run (8). */
	private function step() { if (class_exists('Fiber') && Fiber::getCurrent()) Fiber::suspend(); }
	public function get_var($q) {
		$this->step();
		if (stripos($q, 'COUNT(*)') !== false) return count($this->rows);
		if (stripos($q, 'MAX(id)') !== false) return $this->rows ? max(array_keys($this->rows)) : null;
		if (preg_match('/WHERE id = (\d+)/', $q, $m)) return $this->rows[(int) $m[1]]['setting'] ?? null;
		if (strpos($q, 'SELECT option_value') === 0) return $this->lock === '' ? null : $this->lock;
		return stripos($q, 'SELECT setting') !== false ? $this->last() : null;
	}
	public function get_results($q, $o = null) { return array(); }
	public function update($t, $data, $where) { $this->step(); if ($this->fail) return false; $this->writes++; $this->rows[$where['id']] = array_merge($this->rows[$where['id']], $data); return 1; }
	public function insert($t, $data) { return $this->fail ? false : 1; }
}
$GLOBALS['wpdb'] = new EfbGoBackDb();
$src = (string) file_get_contents("$root/includes/functions.php");
$a = strpos($src, '/** Whether this request holds the settings lock');
$b = strpos($src, "\n    }\n", strpos($src, 'public static function set_setting_Emsfb'));
$GLOBALS['clock'] = 0;
function clock() { return time() + $GLOBALS['clock']; }
eval('class efbFunction { public function text_efb($k) { return array(); } ' . preg_replace(array('/usleep\(25000\)/', '/(?<!\w)time\(\)/'), array('usleep(1)', 'clock()'), substr($src, $a, $b - $a + 6)) . ' }');
preg_match('/    public static function settings_option_efb\(\$json\) \{.*?\n    \}\n/s', (string) file_get_contents("$root/includes/class-Emsfb.php"), $om);
eval('class Emsfb { ' . ($om[0] ?? '') . ' }');
function get_efbFunction() { static $f; return $f ?: $f = new efbFunction(); }
require "$root/includes/payments/class-Emsfb-payment-secrets.php";
require "$root/includes/class-Emsfb-setting-secrets.php";
use Emsfb\Setting_Secrets as S;
use Emsfb\Payments\Secrets as X;
use Emsfb\Payments\Settings as G;
S::register();
$has = class_exists('\Emsfb\Payments\Keys_Back');

$K = array('stripePKey' => 'pk_test_efbxAAAA1111', 'stripeSKey' => 'sk_test_efbxAAAA1111', 'paypalPKey' => 'efbx-client-AAAA', 'paypalSKey' => 'efbx-secret-AAAA', 'payToken' => '00000000-aaaa-4000-8000-000000000001');
$N = array('stripePKey' => 'pk_live_efbxBBBB2222', 'stripeSKey' => 'sk_live_efbxBBBB2222', 'paypalPKey' => 'efbx-client-BBBB', 'paypalSKey' => 'efbx-secret-BBBB', 'payToken' => '00000000-bbbb-4000-8000-000000000002');
$row = function () { return json_decode((string) $GLOBALS['wpdb']->last(), true); };
$old = function () use ($row, $K) { $r = $row(); $o = array(); foreach ($K as $k => $v) $o[$k] = $r[$k] ?? null; return $o; };
$put = function (array $v) use ($row) { $GLOBALS['wpdb']->rows[3]['setting'] = json_encode(array_merge($row(), $v)); };   // what an older version writes: plain text
$post = function ($do) { $_SERVER['REQUEST_METHOD'] = 'POST'; try { S::$do(); } catch (EfbRedirect $e) { return $e->getMessage(); } return ''; };
$free = function () { if (method_exists('\Emsfb\Payments\Keys_Back', 'free')) \Emsfb\Payments\Keys_Back::free(); };
$init = function () use ($has, $free) { if ($has) \Emsfb\Payments\Keys_Back::sync(); $free(); };
$pgw = function ($slug, $key, $mode, $public = false) { $s = G::load($slug); return array($s->mode(), $public ? $s->get($key, $mode) : $s->secret($key, $mode)); };
/** A site updated from 4.3.1 to 4.4.0: the add-ons' move done, the new payment fields' settings seeded with the same keys. */
$moved = function () use ($K) {
	$GLOBALS['O'] = array('emsfb_secrets_at_rest' => 2); $GLOBALS['TR'] = array(); S::reset_moved();
	$at = time() - 100;
	$own = function ($p, $s) use ($at) { return array('v' => 1, 'public' => $p, 'secret' => array_map(array('\Emsfb\Payments\Secrets', 'encrypt'), $s), 'updated_at' => $at, 'moved_at' => $at); };
	$r = array('siteKey' => 'efbx-site', 'secretKey' => X::encrypt('efbx-captcha-secret'), 'emailSupporter' => 'owner@example.test', 'stripePKey' => null, 'stripeSKey' => null, 'paypalPKey' => null, 'paypalSKey' => null, 'payToken' => null,
		'pay_stripe' => $own(array('pkey' => $K['stripePKey']), array('skey' => $K['stripeSKey'])), 'pay_paypal' => $own(array('client_id' => $K['paypalPKey']), array('secret' => $K['paypalSKey'])), 'pay_persiapay' => $own(array(), array('merchant' => $K['payToken'])));
	$GLOBALS['wpdb']->rows = array(1 => array('setting' => '{}'), 2 => array('setting' => '{}'), 3 => array('setting' => json_encode($r)));
	foreach (array('stripe', 'paypal', 'persiapay') as $ty) $GLOBALS['O']['emsfb_pay_' . $ty . '_moved'] = 1;
	$GLOBALS['O']['emsfb_pgw_stripecheckout'] = array('v' => 1, 'mode' => 'test', 'secret' => array('test' => array('secret_key' => X::encrypt($K['stripeSKey']), 'webhook_secret' => X::encrypt('whsec_efbx'))));
	$GLOBALS['O']['emsfb_pgw_paypalcheckout'] = array('v' => 1, 'mode' => 'live', 'public' => array('live' => array('client_id' => $K['paypalPKey'])), 'secret' => array('live' => array('secret' => X::encrypt($K['paypalSKey']))));
	$GLOBALS['O']['emsfb_pgw_zarinpalgate'] = array('v' => 1, 'mode' => 'live', 'secret' => array('live' => array('merchant_id' => X::encrypt($K['payToken']))));
};

/* 1 */
$moved();
t('1 before: the older names are empty (the add-ons keep their own keys)', $old(), array_fill_keys(array_keys($K), null));
$u = $post('back_action');
t('1 "Prepare to go back" answers that all was written', strpos($u, 'efb_secrets_back=1') !== false);
t('1 the five keys under the older names, in plain text', $old(), $K);
t('1 the add-ons\' copies are empty and their moves are not marked done', array($row()['pay_stripe'] ?? null, $row()['pay_paypal'] ?? null, $row()['pay_persiapay'] ?? null, array_values(preg_grep('/^emsfb_pay_\w+_moved$/', array_keys($GLOBALS['O'])))), array(null, null, null, array()));
$opt = json_decode((string) ($GLOBALS['O']['emsfb_settings'] ?? ''), true);
t('1 the option emsfb_settings, which an older version reads too, holds them and the CAPTCHA secret', array($opt['stripeSKey'] ?? null, $opt['payToken'] ?? null, $opt['secretKey'] ?? null), array($K['stripeSKey'], $K['payToken'], 'efbx-captcha-secret'));
t('1 the other settings are unchanged', array($row()['siteKey'], $row()['emailSupporter']), array('efbx-site', 'owner@example.test'));
$w = $GLOBALS['wpdb']->writes; $before = json_encode($GLOBALS['O']); $init(); $init();
t('1 the next page loads change nothing', array($GLOBALS['wpdb']->writes, json_encode($GLOBALS['O'])), array($w, $before));

/* 2, 3 with the real add-ons */
$addons = getenv('EFB_ADDONS_REPO') ?: (is_dir($root . '/vendor/stripe') ? dirname((string) realpath($root . '/vendor/stripe')) : '');
$real = $addons !== '' && is_readable($addons . '/stripe/class-Emsfb-stripe-keys.php');
if ($real) {
	foreach (array('stripe', 'paypal', 'persiapay') as $ty) require_once $addons . "/$ty/class-Emsfb-$ty-keys.php";
	$C = array('\Emsfb\Stripe_Keys_Efb', '\Emsfb\Paypal_Keys_Efb', '\Emsfb\PersiaPay_Keys_Efb');
	$load = function () use ($C, $init) { foreach ($C as $c) $c::forget(); $init(); foreach ($C as $c) $c::migrate(); foreach ($C as $c) $c::forget(); };
	$keys = function () use ($C) { return array('stripePKey' => $C[0]::get('pkey'), 'stripeSKey' => $C[0]::get('skey'), 'paypalPKey' => $C[1]::get('client_id'), 'paypalSKey' => $C[1]::get('secret'), 'payToken' => $C[2]::get('merchant')); };
	$load();
	t('2 while prepared the add-ons use the keys and move nothing', array($keys(), $old()), array($K, $K));
	$C[0]::save(array('pkey' => $K['stripePKey']), array('skey' => 'sk_test_efbxCCCC3333')); $load();
	t('2 a key saved on the add-on\'s screen while prepared also reaches the older name', array($old()['stripeSKey'], $keys()['stripeSKey']), array('sk_test_efbxCCCC3333', 'sk_test_efbxCCCC3333'));
	$html = function ($c, $k) { $m = new ReflectionMethod($c, 'row'); if (PHP_VERSION_ID < 80100) $m->setAccessible(true); return (string) $m->invoke(null, $c::field($k)); };
	$sorted = function ($a) { ksort($a); return $a; };
	$moved(); $post('back_action'); $load();
	$h = $html($C[0], 'skey');
	t('2 while prepared the add-on\'s screen shows that a key is saved, and offers to remove it', array(strpos($h, '•••• 1111') !== false, strpos($h, 'name="clear[skey]"') !== false, strpos($h, $K['stripeSKey']) !== false), array(true, true, false));
	$C[0]::save(array('pkey' => $K['stripePKey']), array(), array('skey' => 1)); $C[2]::save(array(), array(), array('merchant' => 1)); $C[1]::save(array('client_id' => ''), array());
	$gone = array('stripeSKey' => '', 'payToken' => '', 'paypalPKey' => '');
	$now = array_filter($keys()); $load(); $load();
	$left = $sorted(array_diff_key($K, $gone));
	t('2 a key removed on the add-on\'s screen while prepared does not come back', array($sorted($now), $sorted(array_filter($keys())), $sorted(array_filter($old()))), array($left, $left, $left));
	$post('resume_action'); $load();
	t('2 … nor after "Encrypt the keys again"', $sorted(array_filter($keys())), $left);
	$moved(); $post('back_action'); $load();
	$C[0]::save(array('pkey' => $K['stripePKey']), array('skey' => '')); $C[1]::save(array('client_id' => $K['paypalPKey']), array()); $C[2]::save(array(), array('merchant' => ''));
	$post('resume_action'); foreach ($C as $c) { $c::forget(); $c::migrate(); $c::forget(); }
	t('2 saving the add-on\'s screen with empty boxes while prepared keeps every key, also after "Encrypt the keys again"', $sorted($keys()), $sorted($K));
} else {
	echo "[SKIP] 2, 3 and the add-ons' own move: the Stripe, PayPal and PersiaPay add-ons are missing (vendor/<addon> or EFB_ADDONS_REPO)\n";
	$load = $init;
}
if ($real) {
	$moved(); $post('back_action'); $post('resume_action'); $load();
	t('3 "Encrypt the keys again": the add-ons hold them, nothing in plain text in the row', array($keys(), array_filter($old()), (bool) preg_match('/efbx(AAAA|-secret)|aaaa-4000/', str_replace($K['stripePKey'], '', $GLOBALS['wpdb']->last())), isset($GLOBALS['O']['emsfb_pay_keys_back'])), array($K, array(), false, false));
}

/* 4 */
$now = function () use ($pgw) { return array($pgw('stripecheckout', 'secret_key', 'live'), $pgw('paypalcheckout', 'client_id', 'live', true), $pgw('paypalcheckout', 'secret', 'live'), $pgw('zarinpalgate', 'merchant_id', 'live')); };
$want = array(array('live', $N['stripeSKey']), array('live', $N['paypalPKey']), array('live', $N['paypalSKey']), array('live', $N['payToken']));
$kept = function () { $o = array(); foreach ((array) ($GLOBALS['O']['emsfb_pay_keys_replaced'] ?? array()) as $e) $o[] = X::decrypt($e['enc'] ?? ''); sort($o); return $o; };
$first = array_values($K); sort($first);
$moved(); $post('back_action'); $put($N); $load();
t('4 keys changed in the older version stay the ones in use after the next update', $old(), $N);
t('4 … also in the new payment fields\' settings, which still held the replaced keys', $now(), $want);
t('4 … the webhook secret there is kept', $pgw('stripecheckout', 'webhook_secret', 'test')[1], 'whsec_efbx');
t('4 the replaced keys are kept, encrypted only', array($kept(), (bool) preg_match('/AAAA|aaaa-4000/', json_encode($GLOBALS['O']['emsfb_pay_keys_replaced'] ?? ''))), array($first, false));
if ($real) { $post('resume_action'); $load(); t('4 … and the add-ons move the newer ones once the keys are encrypted again', array($keys(), array_filter($old()), $now()), array($N, array(), $want)); }
$moved();
$GLOBALS['O']['emsfb_pgw_zarinpalgate']['secret']['live']['merchant_id'] = X::encrypt('00000000-dddd-4000-8000-000000000009');
$r = $row(); $r['pay_persiapay']['updated_at'] = time(); $GLOBALS['wpdb']->rows[3]['setting'] = json_encode($r);   // the owner saved the add-on's own key later
$post('back_action'); $put(array('payToken' => $N['payToken'])); $load();
t('4 a new payment field with other keys of its own keeps them', array($old()['payToken'], $pgw('zarinpalgate', 'merchant_id', 'live')[1]), array($N['payToken'], '00000000-dddd-4000-8000-000000000009'));
$moved(); $post('back_action'); $put(array('payToken' => '')); $load();
t('4 a key removed in the older version is kept, encrypted', array($kept(), $pgw('zarinpalgate', 'merchant_id', 'live')[1]), array(array($K['payToken']), $K['payToken']));

/* 5 */
$moved(); $put(array('stripePKey' => $N['stripePKey'], 'stripeSKey' => $N['stripeSKey'], 'paypalSKey' => $N['paypalSKey'])); $load();
$got = $real ? $keys() : $old();
t('5 without "Prepare to go back": keys typed in the older version win; what was not typed there is kept', array($got['stripePKey'], $got['stripeSKey'], $got['paypalPKey'], $got['paypalSKey']), array($N['stripePKey'], $N['stripeSKey'], $K['paypalPKey'], $N['paypalSKey']));
t('5 … the new payment fields follow, the replaced keys are kept', array($pgw('stripecheckout', 'secret_key', 'live'), $pgw('paypalcheckout', 'secret', 'live')[1], count($kept())), array(array('live', $N['stripeSKey']), $N['paypalSKey'], 3));
if ($real) t('5 … and nothing is left in plain text', array_filter($old()), array());
$b = json_encode(array($GLOBALS['wpdb']->rows, $GLOBALS['O'])); $load();
t('5 a second load changes nothing', json_encode(array($GLOBALS['wpdb']->rows, $GLOBALS['O'])) === $b);

/* 6 */
$moved();
// A Stripe key names its account in its first characters (5 + the account's id): a renewed secret key has the same ones.
$acct = array('51EFBXACCT0000001', '51EFBXOTHER000002');
$pair = function ($pk, $sk) use ($row) { $r = $row(); $r['pay_stripe']['public']['pkey'] = $pk; $r['pay_stripe']['secret']['skey'] = X::encrypt($sk); $GLOBALS['wpdb']->rows[3]['setting'] = json_encode($r); };
$pair('pk_test_' . $acct[0] . 'AA', 'sk_test_' . $acct[0] . 'AA');
$GLOBALS['O']['emsfb_pgw_stripecheckout']['secret']['test']['secret_key'] = X::encrypt('sk_test_' . $acct[0] . 'EE');
$GLOBALS['O']['emsfb_pgw_paypalcheckout']['public']['live']['client_id'] = 'efbx-client-EEEE';
$GLOBALS['O']['emsfb_pgw_paypalcheckout']['secret']['live']['secret'] = X::encrypt('efbx-secret-EEEE');
$post('back_action');
t('6 keys changed in the new payment fields since the move are the ones given back', $old(), array('stripePKey' => 'pk_test_' . $acct[0] . 'AA', 'stripeSKey' => 'sk_test_' . $acct[0] . 'EE', 'paypalPKey' => 'efbx-client-EEEE', 'paypalSKey' => 'efbx-secret-EEEE', 'payToken' => $K['payToken']));
t('6 … and the ones they replaced are kept', $kept(), array($K['paypalPKey'], $K['paypalSKey'], 'sk_test_' . $acct[0] . 'AA'));
$_GET['page'] = 'Emsfb';
$note = function () { ob_start(); S::back_notice(); return strpos((string) ob_get_clean(), 'enter its publishable key and its secret key') !== false; };
t('6 … the notice says nothing about Stripe: the older version uses the newer key', $note(), false);
foreach (array('another account' => array($acct[0], 'sk_test_' . $acct[1] . 'EE'), 'keys of an old form, which do not name their account' => array('efbxAAAA1111', 'sk_test_' . $acct[1] . 'EE')) as $what => $c) {
	$moved(); $pair('pk_test_' . $c[0] . 'AA', 'sk_test_' . $c[0] . 'AA');
	$GLOBALS['O']['emsfb_pgw_stripecheckout']['secret']['test']['secret_key'] = X::encrypt($c[1]);
	$post('back_action'); $init();
	t("6 a new secret key that may be of another Stripe account ($what): the pair that belongs together is written, the owner is told", array($old()['stripePKey'], $old()['stripeSKey'], $note(), $pgw('stripecheckout', 'secret_key', 'test')[1]), array('pk_test_' . $c[0] . 'AA', 'sk_test_' . $c[0] . 'AA', true, $c[1]));
}
$moved();
$GLOBALS['O']['emsfb_pgw_stripecheckout'] = array('v' => 1, 'mode' => 'live', 'secret' => array('live' => array('secret_key' => X::encrypt($N['stripeSKey']))));
$post('back_action');
t('6 a Stripe key of the other mode never joins the publishable key of this one', array($old()['stripePKey'], $old()['stripeSKey'], $note()), array($K['stripePKey'], $K['stripeSKey'], true));

/* 7 */
$moved(); $a = $GLOBALS['wpdb']->rows; $GLOBALS['wpdb']->fail = true; $u = $post('back_action'); $GLOBALS['wpdb']->fail = false;
t('7 a failed write: said, and the add-ons\' keys are still there', array(strpos($u, 'efb_secrets_back=0') !== false, $GLOBALS['wpdb']->rows === $a, (int) ($GLOBALS['O']['emsfb_pay_stripe_moved'] ?? 0)), array(true, true, 1));
$init();
t('7 … the next page load writes them', $old(), $K);
$moved(); $GLOBALS['salt'] = 'salt-two'; $u = $post('back_action');
t('7 keys that cannot be read (the security keys changed): said, nothing removed', array(strpos($u, 'efb_secrets_back=0') !== false, empty($row()['pay_stripe']['secret']['skey']), empty($row()['pay_paypal']['secret']['secret'])), array(true, false, false));
$GLOBALS['salt'] = 'salt-one'; $init();
t('7 … and they are written once the old security keys are back', $old(), $K);
$moved(); unset($GLOBALS['O']['emsfb_secrets_at_rest']);
t('7 the button is offered whenever there are payment keys an older version cannot read', S::at_rest());

/* 8 */
if ($real && class_exists('Fiber')) {
	$first = function () use ($moved, $K, $put) { $moved(); $put($K + array('pay_stripe' => null, 'pay_paypal' => null, 'pay_persiapay' => null)); $GLOBALS['O'] = array('emsfb_secrets_at_rest' => 2); }; // 4.3.1's row, nothing moved yet
	$request = function () use ($C, $free) { // the "init" of one request
		\Emsfb\Payments\Keys_Back::sync(); foreach ($C as $c) if (isset($GLOBALS['ACT'][ltrim($c, '\\')])) $c::migrate();
		$free();
	};
	$ref = array(new ReflectionProperty('efbFunction', 'settings_lock_held_efb')); if (property_exists('\Emsfb\Payments\Keys_Back', 'held')) $ref[] = new ReflectionProperty('\Emsfb\Payments\Keys_Back', 'held');
	$two = count($ref) > 1; if (property_exists('efbFunction', 'settings_lock_value_efb')) $ref[] = new ReflectionProperty('efbFunction', 'settings_lock_value_efb');
	$act = array_fill_keys(array_map(function ($c) { return ltrim($c, '\\'); }, $C), 1);
	// What a request keeps for itself: whether it holds the lock, its hooks, who is logged in.
	$run = function (&$r) use ($ref, $C) {
		foreach ($ref as $i => $p) $p->setValue(null, $r['held'][$i] ?? 0);
		$GLOBALS['ACT'] = $r['act']; $GLOBALS['ADM'] = $r['adm']; foreach ($C as $c) $c::forget();
		$r['says'] = $r['f']->isStarted() ? $r['f']->resume() : $r['f']->start();
		foreach ($ref as $i => $p) $r['held'][$i] = $p->getValue();
		$r['act'] = $GLOBALS['ACT'];
	};
	$go = function (&$r, &$other, $steps, $sleeps = false) use ($run) { // $sleeps: the other one does not go on while this one waits
		 for ($i = 0; $i < $steps && !$r['f']->isTerminated(); $i++) { $run($r); while (!$sleeps && $r['says'] === 'wait' && $GLOBALS['wpdb']->lock !== '' && !$other['f']->isTerminated()) $run($other); }
	};
	foreach (array(array('a visitor', false, false), array('an admin', true, false), array('a visitor', false, true), array('an admin', true, true)) as list($who, $adm, $late)) {
		$bad = array(); $tried = 0;
		for ($n = 1; $n < 90; $n++) for ($m = 1; $m < 90; $m++) {
			$first(); $tried++;
			$x = array('f' => new Fiber($request), 'act' => $act, 'adm' => $adm, 'held' => array()); $y = array('adm' => true, 'f' => new Fiber($request)) + $x;
			$go($x, $y, $n); $xd = $x['f']->isTerminated(); if ($late) $GLOBALS['clock'] += 20; // the lock's holder is silent for 20 s
			 $go($y, $x, $m, $late); $yd = $y['f']->isTerminated(); $go($x, $y, 999); $go($y, $x, 999);
			$GLOBALS['ADM'] = true; $GLOBALS['ACT'] = $act; foreach ($ref as $p) $p->setValue(null, 0); foreach ($C as $c) $c::forget();
			$a = $keys(); $request(); foreach ($C as $c) $c::forget();
			if (array($a, $keys(), array_filter($old()), $GLOBALS['wpdb']->lock) !== array($K, $K, array(), '')) $bad[] = "$n/$m";
			if ($xd) break 2;
			if ($yd) break;
		}
		t('8 two requests at once, ' . $who . ' and an admin, ' . ($late ? 'the first one stops for so long that the second takes the lock over, then wakes' : 'whichever step one waits at') . ": no key is lost, and the next request has moved them all", array($tried > 20, count($bad), array_slice($bad, 0, 5)), array(true, 0, array()));
	}
	$GLOBALS['ACT'] = $act; $first(); $GLOBALS['wpdb']->lock = (string) clock(); $b = $GLOBALS['wpdb']->rows; $w = microtime(true);
	if ($two) $request(); // (before that rule each write waited 5 s)
	t('8 while another request holds the settings nothing is moved and nobody waits; the keys in use stay the same', array($two, $GLOBALS['wpdb']->rows === $b, $keys(), microtime(true) - $w < 1), array(true, true, $K, true));
	$GLOBALS['wpdb']->lock = ''; $GLOBALS['ACT'] = $act; $request();
	t('8 … and the next request moves them', array($keys(), array_filter($old())), array($K, array()));
	$first(); $GLOBALS['wpdb']->lock = (string) (clock() - 60); $GLOBALS['ACT'] = $act; $request();
	t('8 a lock row a dead request left: the same request moves all of them', array($keys(), array_filter($old()), $GLOBALS['wpdb']->lock), array($K, array(), ''));
}
$moved(); $put($K); // the keys moved, the older names not emptied yet (the add-on's move is between its two steps)
$own = $row(); if (class_exists('\Emsfb\Payments\Keys_Back')) \Emsfb\Payments\Keys_Back::run();
t('8 the same keys under both names: the add-on\'s copy is left as it is, and its move finishes', array($row()['pay_stripe'] === $own['pay_stripe'], $row()['pay_paypal'] === $own['pay_paypal'], $row()['pay_persiapay'] === $own['pay_persiapay'], isset($GLOBALS['O']['emsfb_pay_paypal_moved'])), array(true, true, true, false));

/* 9 */
$db = $GLOBALS['wpdb']; $db->lock = ''; $other = clock() . '.another';
$got = efbFunction::settings_lock_efb(true, 0); $mine = $db->lock; $db->lock = $other; efbFunction::settings_lock_efb(false);
t('9 a request whose lock was taken over leaves the other one\'s row', array($got, $db->lock), array(true, $other));
$db->lock = ''; $got = efbFunction::settings_lock_efb(true, 0); $twice = efbFunction::settings_lock_efb(true, 0); efbFunction::settings_lock_efb(false); $in = $db->lock !== ''; efbFunction::settings_lock_efb(false);
t('9 taken twice by one request: held until the second release', array($got, $twice, $in, $db->lock), array(true, true, true, ''));
$db->lock = (string) (clock() - 60); $got = efbFunction::settings_lock_efb(true, 0); efbFunction::settings_lock_efb(false);
t('9 without waiting: a dead request\'s row is removed and the lock is had in the same call', array($got, $db->lock), array(true, ''));
$db->lock = (string) (clock() - 60); $db->after = function () use ($db, $other) { $db->lock = $other; }; $w = microtime(true); $got = efbFunction::settings_lock_efb(true, 0);
t('9 … unless another request was quicker: one more try, no waiting', array($got, $db->lock, microtime(true) - $w < 1), array(false, $other, true));
$db->lock = $other; $w = microtime(true); $got = efbFunction::settings_lock_efb(true, 0);
t('9 … and a lock in use is not touched', array($got, $db->lock, microtime(true) - $w < 1), array(false, $other, true));
$db->lock = '';

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
