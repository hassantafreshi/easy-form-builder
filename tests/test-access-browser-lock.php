<?php
/**
 * QA round 6, G5-2: the shared-password lock of a form (Form_Access 'ap:') and the Access List add-on's limits ('aq:',
 * and 'ai:' for its password modes) counted failures per IP address only, so behind one office or school address
 * (NAT) one person's mistakes locked the form for everyone for 15 minutes.
 *
 * Now the failures are counted per browser first: the address + a signed random id in the HttpOnly, SameSite=Lax
 * cookie efb_acc_b, set only by the unlock answer (never on a cached page). QA r7 D1: the id is given before the try
 * is judged, so a newcomer's first try counts in its own bucket. Without the cookie (or with a forged one) the
 * provider alone counts in one modest bucket of the address. The address as a whole has a limit 10 times higher, against
 * a bot that clears its cookies. The visitor's message stays accTooMany with the minutes.
 * Clock: Rate_Limit::$now.
 *
 * Run: php tests/test-access-browser-lock.php (the Access List part needs vendor/access-list or EFB_ACL_DIR)
 */
define('ABSPATH', __DIR__ . '/');
define('EFB_TESTING', true);

$passed = 0;
$failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
	$failed++;
}

$GLOBALS['efb_test_tz'] = 'Asia/Tehran';
$GLOBALS['filters'] = array();
$GLOBALS['locale'] = 'en_US';
$GLOBALS['opts'] = array('start_of_week' => 6, 'date_format' => 'Y-m-d', 'time_format' => 'H:i');
$GLOBALS['transients'] = array();
function apply_filters($h, $v) { $a = func_get_args(); return isset($GLOBALS['filters'][$h]) ? call_user_func_array($GLOBALS['filters'][$h], array_slice($a, 1)) : $v; }
function sanitize_text_field($v) { return trim(preg_replace('/[\r\n\t ]+/', ' ', strip_tags((string) $v))); }
function sanitize_textarea_field($v) { return trim(strip_tags((string) $v)); }
function sanitize_key($k) { return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string) $k)); }
function esc_url_raw($u) { return filter_var($u, FILTER_SANITIZE_URL); }
function wp_timezone() { return new DateTimeZone($GLOBALS['efb_test_tz']); }
function get_option($k, $d = false) { return array_key_exists($k, $GLOBALS['opts']) ? $GLOBALS['opts'][$k] : $d; }
function update_option($k, $v, $a = null) { $GLOBALS['opts'][$k] = $v; return true; }
function delete_option($k) { unset($GLOBALS['opts'][$k]); return true; }
function get_transient($k) { $t = $GLOBALS['transients'][$k] ?? null; return $t ? $t : false; }
function set_transient($k, $v, $e = 0) { $GLOBALS['transients'][$k] = $v; return true; }
function delete_transient($k) { unset($GLOBALS['transients'][$k]); return true; }
function determine_locale() { return $GLOBALS['locale']; }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function esc_attr($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function wp_date($f, $ts) { return (new DateTimeImmutable('@' . $ts))->setTimezone(wp_timezone())->format($f); }
function wp_salt($s = 'auth') { return 'unit-test-salt-' . $s; }
function wp_hash_password($p) { return password_hash($p, PASSWORD_BCRYPT); }
function wp_check_password($p, $h) { return password_verify($p, $h); }
function efb_plan_at_least_efb($p) { return true; }

class WP_Error { public $c; public $m; public $d; public function __construct($c = '', $m = '', $d = array()) { $this->c = $c; $this->m = $m; $this->d = $d; } public function get_error_code() { return $this->c; } public function get_error_message() { return $this->m; } public function get_error_data() { return $this->d; } }
function is_wp_error($x) { return $x instanceof WP_Error; }
require __DIR__ . '/f11-test-db.php';
require_once __DIR__ . '/../includes/class-Emsfb-rate-limit.php';
require_once __DIR__ . '/../includes/class-Emsfb-drafts.php';
require_once __DIR__ . '/../includes/class-Emsfb-privacy.php';
require_once __DIR__ . '/../includes/class-Emsfb-client-ip.php';
require_once __DIR__ . '/../includes/class-Emsfb-form-css.php';
require_once __DIR__ . '/../includes/class-Emsfb-form-gate.php';
require_once __DIR__ . '/../includes/class-Emsfb-form-access.php';
use Emsfb\Form_Gate as G;
use Emsfb\Form_Access as A;
use Emsfb\Rate_Limit;
use Emsfb\Drafts;

$db = $GLOBALS['wpdb'] = new EfbF11TestDb();
$db->create_f11_tables();
$db->exec_mysql_ddl(G::ledger_ddl($db->prefix, ''));
Rate_Limit::reset_ready();
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';

$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
function add_option($k, $v = '', $d = '', $a = 'yes') { if (!array_key_exists($k, $GLOBALS['opts'])) $GLOBALS['opts'][$k] = $v; return true; }
function __($s, $d = null) { return $s; }
function get_locale() { return $GLOBALS['locale']; }
function add_action() { return true; }
function add_filter() { return true; }

Rate_Limit::$now = 1797400000;
$has = method_exists(A::class, 'browser_set');
t('Form_Access::browser_set() / lock_wait() / lock_hit() exist', $has && method_exists(A::class, 'lock_wait') && method_exists(A::class, 'lock_hit'), true);
/** A new browser: an empty cookie jar, then the id the unlock answer gives it. */
function browser() { A::$cookies = array(); if (method_exists(A::class, 'browser_set')) A::browser_set(); return A::$cookies; }

A::$cookies = array();
A::normalize(array(array('acc_lock' => 'password', 'acc_pw' => 'open-sesame')), null);
A::on_form_saved(5);
$f5 = array('acc_lock' => 'password', 'acc_pw_set' => '1');
$p = A::providers()['password'];
$try = function ($pw) use ($p, $f5) { return $p->unlock($f5, 5, array('password' => $pw), 'password', array()); };

echo "--- the cookie ---\n";
$a = browser();
t('the unlock answer gives the browser an id (efb_acc_b): 32 hex characters', isset($a['efb_acc_b']) && (bool) preg_match('/^[a-f0-9]{32}$/', $a['efb_acc_b']), true);
t('… signed: the same browser keeps it, browser() reads it back', $has ? A::browser() === $a['efb_acc_b'] : false, true);
A::$cookies = array('efb_acc_b' => str_repeat('ab', 16));
t('… a forged id is not a browser', $has ? A::browser() : null, '');
$src = (string) file_get_contents(__DIR__ . '/../includes/class-Emsfb-form-access.php');
$u = strpos($src, '$res = $pend[\'provider\']->unlock(');
$b = strpos($src, 'self::browser_set();');
t('rest_unlock sets the cookie after the provider answered (so a first try counts as "no cookie")', $u !== false && $b !== false && $b > $u && $b < strpos($src, 'public static function rest_me'), true);
t('the cookie is HttpOnly and SameSite=Lax (cookie_set)', (bool) preg_match("/'httponly' => true, 'samesite' => 'Lax'/", $src), true);

echo "--- the shared password: one browser locks itself, not the office ---\n";
$a = browser();
for ($i = 0; $i < 10; $i++) $try('wrong' . $i);
$lock = $try('open-sesame');
t('browser A: after 10 failures even the right password waits (efb_access_locked, minutes in the text)', array($lock['ok'], $lock['code'], (bool) preg_match('/try again in \d+ minutes/', $lock['message'])), array(false, 'efb_access_locked', true));
browser();
$ok = $try('open-sesame');
t('browser B on the same address: the right password opens the form', $ok['ok'], true);
$bad = $try('typo');
t('browser B: a typo is an ordinary "wrong password", not a lock', $bad['code'], 'efb_access_denied');
A::$cookies = $a;
t('browser A is still locked', $try('open-sesame')['code'], 'efb_access_locked');

echo "--- without a cookie ---\n";
A::$cookies = array();
for ($i = 0; $i < 10; $i++) $try('bot' . $i);
t('no cookie: 10 failures lock the no-cookie bucket of the address', $try('open-sesame')['code'], 'efb_access_locked');
A::$cookies = array('efb_acc_b' => str_repeat('cd', 16));
t('… a forged cookie counts as no cookie (still locked)', $try('open-sesame')['code'], 'efb_access_locked');
browser();
t('… a browser with its own id still gets in', $try('open-sesame')['ok'], true);

echo "--- QA r7 D1: a newcomer (no cookie yet) through forms/access/unlock ---\n";
// The first try of a browser has no cookie, so it was judged in the address's shared "no cookie" bucket: once others
// (or a cookie-less bot) filled it, a newcomer with the right password was told "Too many tries … minutes", and a
// second try worked. Now that answer carries retry: the page asks again at once, with the id it was just given.
eval('namespace Emsfb; class Request_Health { public static function same_origin() { return true; } }');
eval('namespace Emsfb\\Payments; class Service { public static function form_rows($fid) { return (int) $fid === 5 ? array(array(\'acc_lock\' => \'password\', \'acc_pw_set\' => \'1\'), array(\'id_\' => \'1\', \'type\' => \'step\')) : null; } }');
class WP_REST_Response { public $data; public $status; public function __construct($d = null, $s = 200) { $this->data = $d; $this->status = $s; } }
class Req { public $j; public function __construct($j) { $this->j = $j; } public function get_json_params() { return $this->j; } }
function nocache_headers() {}
$rest = function ($pw) { $r = A::rest_unlock(new Req(array('form_id' => 5, 'step' => 'password', 'input' => array('password' => $pw)))); return $r->data; };
/** What form-access-efb.js does: one try, and once more when the answer says retry (the cookie jar is kept). */
$page = function ($pw) use ($rest) { $d = $rest($pw); return !empty($d['retry']) ? $rest($pw) : $d; };
$js = (string) file_get_contents(__DIR__ . '/../public/assets/js/form-access-efb.js');
t('form-access-efb.js asks once more when the answer says retry', (bool) preg_match("/res\.data\.retry\) res = await post\('unlock', b\)/", $js), true);
A::$cookies = array();
t('the no-cookie bucket of the address is full (10 failures above)', $try('open-sesame')['code'], 'efb_access_locked');
A::$cookies = array();
$n1 = $page('open-sesame');
t('a newcomer\'s first try with the right password opens the form (not "Too many tries" for others\' failures)', array($n1['ok'], $n1['code'] ?? ''), array(true, ''));
A::$cookies = array();
$n2 = $page('typo');
t('a newcomer\'s first typo is an ordinary "wrong password" (efb_access_denied), not a lock', $n2['code'] ?? '', 'efb_access_denied');
A::$cookies = array();
$bot = $rest('open-sesame');
t('a client that keeps no cookie (a bot) stays locked by the no-cookie bucket, with the true message', array($bot['code'] ?? '', (bool) preg_match('/^Too many tries\. Please try again in \d+ minutes\.$/', $bot['message'] ?? '')), array('efb_access_locked', true));
$a = browser();
for ($i = 0; $i < 10; $i++) $try('mine' . $i);
$own = $page('open-sesame');
t('a browser locked by its own failures: no retry, the lock message', array($own['code'] ?? '', isset($own['retry'])), array('efb_access_locked', false));

echo "--- the address as a whole ---\n";
Rate_Limit::$now += 900;
for ($n = 0; $n < 10; $n++) { browser(); for ($i = 0; $i < 10; $i++) $try('x' . $n . '-' . $i); }
browser();
$w = $try('open-sesame');
t('100 failures from 10 browsers: the address-wide limit locks a fresh browser too', $w['code'], 'efb_access_locked');
t('… the same visitor message (accTooMany with minutes)', (bool) preg_match('/^Too many tries\. Please try again in \d+ minutes\.$/', $w['message']), true);
Rate_Limit::$now += 900;
t('after the window: open again', $try('open-sesame')['ok'], true);

Rate_Limit::$now += 900;
for ($n = 0; $n < 10; $n++) { $_SERVER['REMOTE_ADDR'] = '2001:db8:5:' . $n . '::1'; browser(); for ($i = 0; $i < 10; $i++) $try('y' . $n . '-' . $i); }
$_SERVER['REMOTE_ADDR'] = '2001:db8:5:ff::1'; browser();
t('IPv6: the networks of one /48 share the address-wide limit', $try('open-sesame')['code'], 'efb_access_locked');
$_SERVER['REMOTE_ADDR'] = '2001:db8:6::1'; browser();
t('… another /48 does not', $try('open-sesame')['ok'], true);
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';

$dir = getenv('EFB_ACL_DIR') ?: __DIR__ . '/../vendor/access-list';
if (!is_readable($dir . '/class-acl-provider.php')) {
	echo "[SKIP] the Access List add-on is not in vendor/access-list\n";
} else {
	echo "--- Access List, shared password mode ---\n";
	require_once $dir . '/class-acl-match.php';
	require_once $dir . '/class-acl-store.php';
	require_once $dir . '/class-Emsfb-access-list.php';
	require_once $dir . '/class-acl-provider.php';
	Rate_Limit::$now += 3600;
	update_option('emsfb_acl_form_8', array('mode' => 'pw_shared', 'shared' => wp_hash_password('list-pass')));
	$f8 = array('acc_lock' => 'acl');
	$acl = new \Emsfb\Acl_Provider();
	$at = function ($pw) use ($acl, $f8) { return $acl->unlock($f8, 8, array('password' => $pw), 'id', array()); };
	$a = browser();
	$first = $at('nope');
	t('a wrong list password: efb_access_denied', $first['code'], 'efb_access_denied');
	for ($i = 0; $i < 25; $i++) $at('nope' . $i);
	t('browser A: locked after its failures', $at('list-pass')['code'], 'efb_access_locked');
	browser();
	t('browser B on the same address: the right list password opens the form', $at('list-pass')['ok'], true);
	Rate_Limit::$now += 3600;
	for ($n = 0; $n < 12; $n++) { browser(); for ($i = 0; $i < 5; $i++) $at('y' . $n . '-' . $i); }
	browser();
	t('many browsers of one address: the address-wide limit still trips', $at('list-pass')['code'], 'efb_access_locked');
}

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
