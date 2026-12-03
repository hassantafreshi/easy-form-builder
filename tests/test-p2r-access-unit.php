<?php
/**
 * P2 review (batch P2-FIX-W1), the access fixes of core, standalone (the stubs of test-form-access-unit.php, REST
 * stubs here). BUGS-FOUND "P2 review"; review findings R6, R7, R8, R10 (server half), R11, R13, R17, R18.
 *
 *  R6   (review 2 S25: a submit without a recorded start is now accepted and flagged; the signed start token of
 *       forms/access/start, sent with the submit, needs no cookie) a locked form keeps its start in
 *       the access session (dropping the cookie loses nothing); "again" no longer renews a timer that ran out.
 *  R7   a payment return (?efb_pay=) skips the schedule, never the lock: render_gate(…, access_only) gives the lock
 *       screen (card only) for a view_fill lock, the fill-scope screen above the form, null when unlocked.
 *  R8   forms/access/reset on a kiosk form ends the timer (the next person starts their own); on an open form a
 *       reset does not buy time; R10 the age answer ends with it.
 *  R11  normalize() never takes acc_pw_set from the incoming rows (an import asks for a password); copy_secret().
 *  R13  outside the weekly hours, no "opens again" at or after the final close.
 *  R17  locked prefill: a left-out field is added with the list's value, several rows of one field become one.
 *  R18  a successful unlock moves the session to a new id (a planted id opens nothing).
 *
 * Run: php tests/test-p2r-access-unit.php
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
$tz = new DateTimeZone('Asia/Tehran');
$ts = function ($s) use ($tz) { return (new DateTimeImmutable($s, $tz))->getTimestamp(); };

// REST stand-ins: a same-origin request, the form rows by id, the response object.
eval('namespace Emsfb; class Request_Health { public static function same_origin() { return true; } }');
eval('namespace Emsfb\Payments; class Service { public static $rows = array(); public static function form_rows($fid) { return self::$rows[(int) $fid] ?? null; } }');
class WP_REST_Response { public $data; public $status; public function __construct($d = null, $s = 200) { $this->data = $d; $this->status = $s; } }
class Req { public $j; public function __construct($j) { $this->j = $j; } public function get_json_params() { return $this->j; } }
function nocache_headers() {}
function __($s, $d = '') { return $s; }
$rest = function ($fn, $fid, $extra = array()) { $r = call_user_func(array(A::class, $fn), new Req(array('form_id' => $fid) + $extra)); return $r instanceof WP_REST_Response ? $r->data : $r; };
$form = function ($fid, array $s0, array $fields = array()) { \Emsfb\Payments\Service::$rows[$fid] = array_merge(array($s0, array('id_' => '1', 'type' => 'step')), $fields); return $s0; };
$code = function ($r) { return is_wp_error($r) ? $r->get_error_code() : (is_array($r) ? 'ok' : var_export($r, true)); };

/* ------------------------------------------------------------ R6 time limit on the server */
A::$cookies = array();
G::$now = $ts('2026-12-07 10:00');
$f1 = $form(1, array('time_limit' => '10'));
// Review 2 S25 replaces R6's refusal: with no start known (an older page, no cookie, no token) the answers are taken
// and flagged for the owner (after_insert writes the note), never lost.
t('S25: a timed form sent with no start known is accepted (flagged "start time unknown"), never efb_time_none', $code(A::reserve($f1, 1)), 'ok');
$st = $rest('rest_start', 1);
t('R6: forms/access/start records the start', array($st['ok'], $st['started']), array(true, G::$now));
t('R6: with the start known, a submit inside the limit passes', A::reserve($f1, 1), array());
G::$now += 13 * 60;
t('R6: past the limit and the grace → efb_time_up', $code(A::reserve($f1, 1)), 'efb_time_up');
$st2 = $rest('rest_start', 1, array('again' => true));
t('R6: "again" after the time ran out does not start a new timer (the old start stays)', $st2['started'], $st['started']);
t('R6: so the late submit is still refused', $code(A::reserve($f1, 1)), 'efb_time_up');
$rest('rest_reset', 1);
t('R6: on an open (not kiosk, not locked) form a reset does not buy time either', array($rest('rest_start', 1)['started'], $code(A::reserve($f1, 1))), array($st['started'], 'efb_time_up'));
A::after_insert(1);
t('R6: after a stored answer the next answer starts a new timer', $rest('rest_start', 1)['started'], G::$now);
// A locked timed form: the start lives in the access session too.
A::$cookies = array();
update_option('emsfb_form_secret_2', array('pw' => wp_hash_password('pw-2')));
$f2 = $form(2, array('acc_lock' => 'password', 'acc_pw_set' => '1', 'time_limit' => '10'));
t('R6: a locked timed form cannot start its timer before the unlock', $rest('rest_start', 2)['code'] ?? '', 'efb_access_required');
t('R6: unlock', $rest('rest_unlock', 2, array('step' => 'password', 'input' => array('password' => 'pw-2')))['ok'], true);
$s2 = $rest('rest_start', 2);
unset(A::$cookies['efb_tl_2']);
t('R6: the timer cookie dropped, the session still knows the start', A::started(2), $s2['started']);
G::$now += 13 * 60;
t('R6: so a late submit of a locked form is refused without the cookie too', $code(A::reserve($f2, 2)), 'efb_time_up');
t('R6: and start gives back the same start', $rest('rest_start', 2)['started'], $s2['started']);

/* ------------------------------------------------------------ S25 the signed start token (no cookie needed) */
A::$cookies = array();
G::$now = $ts('2026-12-08 09:00');
$f5 = $form(5, array('time_limit' => '10'));
$s5 = $rest('rest_start', 5);
$tok = $s5['tl'] ?? '';
t('S25: forms/access/start answers a signed token: start, nonce, HMAC', (bool) preg_match('/^' . G::$now . '\.[a-f0-9]{16}\.[a-f0-9]{32}$/', $tok), true);
A::$cookies = array(); // the cookie was blocked (a cross-site iframe, a privacy setting)
t('S25: without the cookie or the token the start is not known', A::started(5), null);
A::submit_token(5, $tok);
t('S25: the token the submit carries gives the start', A::started(5), $s5['started']);
t('S25: so the submit inside the limit passes without any cookie', A::reserve($f5, 5), array());
$r5 = $rest('rest_start', 5, array('tl' => $tok));
t('S25: a reload without the cookie keeps the token\'s start (and the same token)', array($r5['started'], $r5['tl']), array($s5['started'], $tok));
G::$now += 13 * 60;
t('S25: past the limit and the grace with the token → efb_time_up', $code(A::reserve($f5, 5)), 'efb_time_up');
A::after_insert(5);
A::$cookies = array();
A::submit_token(5, (G::$now) . substr($tok, strpos($tok, '.')));
t('S25: a token whose start was moved is ignored (no start known)', A::started(5), null);
A::after_insert(5);
A::submit_token(5, $tok);
A::$cookies = array();
t('S25: a token of another form names nothing', A::tl_token_time(6, $tok), null);
$sig = new ReflectionMethod(A::class, 'tl_sign'); $sig->setAccessible(true);
$later = G::$now - 60;
A::$cookies['efb_tl_5'] = $later . '.' . $sig->invoke(null, 5, $later);
t('S25: the cookie and the token disagree: the earlier start counts', A::started(5), $s5['started']);
A::after_insert(5);
A::$cookies = array();

/* ------------------------------------------------------------ R8 / R10 kiosk restart */
A::$cookies = array();
$f3 = $form(3, array('kiosk_on' => '1', 'kiosk_idle' => '60', 'time_limit' => '5', 'age_min' => '18', 'age_mode' => 'confirm'));
t('R10: kiosk form with an age check: person A says yes', $rest('rest_unlock', 3, array('step' => 'age', 'input' => array('answer' => 'yes')))['ok'], true);
$a = $rest('rest_start', 3);
G::$now += 20 * 60; // A walked away long ago
$rest('rest_reset', 3);
t('R10: after the kiosk reset the next person is asked their age again', A::locked($f3, 3), true);
$rest('rest_unlock', 3, array('step' => 'age', 'input' => array('answer' => 'yes')));
$b = $rest('rest_start', 3);
t('R8: the next person gets a new timer, not A\'s (ran out 13 minutes ago)', array($b['started'] === G::$now, $b['ends_at'] > G::$now), array(true, true));
t('R8: and may send', A::reserve($f3, 3), array());

/* ------------------------------------------------------------ R18 session id turns at the unlock */
A::$cookies = array('efb_acc_2' => str_repeat('ab', 16));
$rest('rest_unlock', 2, array('step' => 'password', 'input' => array('password' => 'pw-2')));
t('R18: after the unlock the session id is a new random one (the planted id is not used)', array(isset(A::$cookies['efb_acc_2']), (A::$cookies['efb_acc_2'] ?? '') !== str_repeat('ab', 16)), array(true, true));
$keep = A::$cookies;
A::$cookies = array('efb_acc_2' => str_repeat('ab', 16));
t('R18: whoever holds the planted id is still locked out', A::locked($f2, 2), true);
A::$cookies = $keep;
t('R18: the visitor is unlocked under the new id', A::locked($f2, 2), false);
$old = A::$cookies['efb_acc_2'];
$rest('rest_unlock', 2, array('step' => 'password', 'input' => array('password' => 'pw-2')));
t('R18: (already unlocked: nothing pending, the id stays)', A::$cookies['efb_acc_2'], $old);

/* ------------------------------------------------------------ R7 payment return */
A::$cookies = array();
G::$now = $ts('2026-12-07 10:00');
$lock = array('acc_lock' => 'password', 'acc_pw_set' => '1', 'sched_close' => '2020-01-01T00:00');
$r7 = G::render_gate($lock, 2, null, true);
t('R7: on a payment return a view_fill lock still gives only its lock screen', array($r7['card_only'], $r7['hide_form'], strpos($r7['html'], 'efb-acc-card') !== false), array(true, true, true));
t('R7: on a payment return the schedule is skipped as before (no lock → no card)', G::render_gate(array('sched_close' => '2020-01-01T00:00'), 4, null, true), null);
$GLOBALS['filters']['efb_access_providers'] = function ($l) {
	$l['tfill'] = new class extends \Emsfb\Access_Provider {
		public function scope(array $s0, $fid) { return 'fill'; }
		public function screen(array $s0, $fid, array $q) { return array('title' => 'Members', 'fields' => array(), 'step' => 'x'); }
		public function unlock(array $s0, $fid, array $in, $step, array $q) { return array('ok' => true, 'claims' => array('id' => 'M-1')); }
		public function visitor(array $s0, $fid, array $c) { return array('prefill' => array('lvl' => 'Basic', 'org' => 'ACME', 'nope' => 'x'), 'lock_prefill' => true); }
	};
	return $l;
};
$rf = G::render_gate(array('acc_lock' => 'tfill'), 5, null, true);
t('R7: a fill-scope lock on a payment return: its screen above the visible form', array($rf['card_only'], $rf['hide_form'], $rf['html'] !== ''), array(false, false, true));
$m = new ReflectionMethod(A::class, 'session_put'); $m->setAccessible(true);
$m->invoke(null, 2, array('p' => array('password' => array('v' => substr(hash('sha256', A::secret(2)), 0, 12))), 'q' => array()));
t('R7: unlocked → nothing to print (the payment result shows)', G::render_gate($lock, 2, null, true), null);

/* ------------------------------------------------------------ R11 duplicate / import */
$rows = A::normalize(array(array('acc_lock' => 'password', 'acc_pw_set' => '1')), null);
t('R11: an imported form (no stored rows, no new password) does not claim a password', isset($rows[0]['acc_pw_set']), false);
$rows = A::normalize(array(array('acc_lock' => 'password')), array(array('acc_pw_set' => '1')));
t('R11: an edit keeps "a password is set" from the stored form', $rows[0]['acc_pw_set'] ?? '', '1');
$rows = A::normalize(array(array('acc_lock' => 'password', 'acc_pw_set' => '1')), array(array('acc_lock' => '')));
t('R11: an edit cannot claim one the stored form never had', isset($rows[0]['acc_pw_set']), false);
if (method_exists(A::class, 'copy_secret')) A::copy_secret(2, 77);
t('R11: copy_secret: the duplicate opens with the same password', array(A::secret(77) === A::secret(2), A::providers()['password']->unlock(array('acc_lock' => 'password'), 77, array('password' => 'pw-2'), 'password', array())['ok']), array(true, true));
update_option('emsfb_form_secret_78', array('pw' => wp_hash_password('own')));
if (method_exists(A::class, 'copy_secret')) A::copy_secret(2, 78);
t('R11: copy_secret never overwrites a password the copy already has', wp_check_password('own', A::secret(78)), true);

/* ------------------------------------------------------------ R13 weekly hours and the final close */
$s13 = array('sched_weekly' => '12345@09:00-17:00', 'sched_close' => '2026-12-11T20:00');
$st = G::state($s13, G::context(13, array('now' => $ts('2026-12-11 18:00'), 'ip_key' => 'k', 'access' => false)));
t('R13: Friday 18:00, final close Friday 20:00: outside the hours, no next opening', array($st['state'], $st['opens_at'], $st['next']), array('hours', null, null));
t('R13: the message says "closed right now", not "opens again on Monday"', G::message($st, G::cfg($s13)), 'This form is closed right now.');
t('R13: error() gives no reopen_at', isset(G::error($st, G::cfg($s13))->get_error_data()['reopen_at']), false);
$st = G::state(array('sched_weekly' => '12345@09:00-17:00', 'sched_close' => '2026-12-21T20:00'), G::context(13, array('now' => $ts('2026-12-11 18:00'), 'ip_key' => 'k', 'access' => false)));
t('R13: with the close later, the next opening is still given (Monday 09:00)', $st['opens_at'], $ts('2026-12-14 09:00'));

/* ------------------------------------------------------------ R17 locked prefill */
A::$cookies = array();
$f5 = $form(5, array('acc_lock' => 'tfill'), array(
	array('id_' => 'lvl', 'type' => 'radio', 'name' => 'Level', 'amount' => 3),
	array('id_' => 'org', 'type' => 'text', 'name' => 'Organisation', 'amount' => 4),
	array('id_' => 'em', 'type' => 'email', 'name' => 'Email', 'amount' => 5),
));
$m->invoke(null, 5, array('p' => array('tfill' => array('id' => 'M-1')), 'q' => array()));
$items = A::entry_rows(array(array('id_' => 'em', 'type' => 'email', 'value' => 'a@example.test')), 5);
$by = array(); foreach ($items as $it) $by[$it['id_']][] = $it;
t('R17: a locked field left out of the submit is added with the list\'s value', array($by['org'][0]['value'] ?? null, $by['org'][0]['name'] ?? null, $by['lvl'][0]['value'] ?? null), array('ACME', 'Organisation', 'Basic'));
t('R17: a prefill key that names no field of the form adds nothing', isset($by['nope']), false);
$items = A::entry_rows(array(array('id_' => 'lvl', 'type' => 'radio', 'value' => 'Gold', 'id_ob' => 'g1'), array('id_' => 'lvl', 'type' => 'radio', 'value' => 'Silver'), array('id_' => 'org', 'value' => 'ACME')), 5);
$by = array(); foreach ($items as $it) $by[$it['id_']][] = $it;
t('R17: several rows of a locked field become one row with the list\'s value (the browser\'s option id goes)', array(count($by['lvl']), $by['lvl'][0]['value'], isset($by['lvl'][0]['id_ob']), count($by['org'])), array(1, 'Basic', false, 1));
G::$now = null;

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
