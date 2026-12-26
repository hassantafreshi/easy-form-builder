<?php
/**
 * F11 phase 2 (A1-A10) and the P24 access_gate contract, standalone (stubs; counters on the SQLite stand-in).
 * Spec: docs/feature-gaps/F11-form-limits-resume.fa.md ("فاز ۲ — اجرا"), F22-access-list.fa.md.
 *
 *  1. A1 weekly hours: parse / encode (Persian digits, bad rows dropped), open at a time (a window past
 *     midnight, the site time zone), the next opening, Form_Gate::state() "hours" with its message.
 *  2. A2 ledger: the per-person places of an entry are given back on a permanent delete (once), the total is
 *     rebuilt as before, a payment whose place was already given back is skipped.
 *  3. A3 guest drafts: seal / unseal with the token (sodium, then the OpenSSL path), a wrong token fails.
 *  4. Form_Access::sanitize_key(): every phase-2 key; acc_pw leaves the form at the save (normalize).
 *  5. P24: the chain (age, then the lock), a missing provider keeps the form locked, the session's claims,
 *     the password provider (right, wrong, the lockout after 10 failures), reserve() at the submit, a fill-scope
 *     provider, the time limit (2 minutes of grace).
 *  6. A5 age: whole years in site time, impossible dates.
 *  7. A8 endings: sanitize and the first matching rule (is / not / has / gt / lt / empty, a choice list).
 *  8. The calendar routes and the form schema follow the page's own rule (Calendar_Rest::access()).
 *
 * Run: php tests/test-form-access-unit.php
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

/* ------------------------------------------------------------ 1. A1 weekly hours */
t('weekly: parse and encode, Persian digits, days sorted and unique', G::weekly_encode(G::weekly_parse('۵۱۲۱@۰۹:۰۰-۱۷:۳۰;6@22:00-02:00')), '125@09:00-17:30;6@22:00-02:00');
t('weekly: bad rows dropped (minutes 60, same start and end, day 7, junk)', G::weekly_encode(G::weekly_parse('1@09:60-10:00;2@10:00-10:00;7@09:00-10:00;<b>;3@08:00-24:00')), '3@08:00-24:00');
t('weekly: at most 14 windows', count(G::weekly_parse(implode(';', array_fill(0, 20, '1@09:00-10:00')))), 14);
t('weekly: sanitize_key round trip, \'\' when nothing valid', array(G::sanitize_key('sched_weekly', '135@08:00-12:00'), G::sanitize_key('sched_weekly', 'x')), array('135@08:00-12:00', ''));
$w = G::weekly_parse('12345@09:00-17:00;6@22:00-02:00');
// 2026-12-07 is a Monday; 2026-12-12 a Saturday.
t('weekly: open Monday 09:00 (start included), closed 17:00 (end excluded) and 08:59', array(G::weekly_open($w, $ts('2026-12-07 09:00')), G::weekly_open($w, $ts('2026-12-07 17:00')), G::weekly_open($w, $ts('2026-12-07 08:59'))), array(true, false, false));
t('weekly: a Saturday window past midnight is open Sat 23:00 and Sun 01:59, not Sun 02:00', array(G::weekly_open($w, $ts('2026-12-12 23:00')), G::weekly_open($w, $ts('2026-12-13 01:59')), G::weekly_open($w, $ts('2026-12-13 02:00'))), array(true, true, false));
t('weekly: next opening after Friday 18:00 is Saturday 22:00', G::weekly_next($w, $ts('2026-12-11 18:00')), $ts('2026-12-12 22:00'));
t('weekly: next opening after Sunday 03:00 is Monday 09:00', G::weekly_next($w, $ts('2026-12-13 03:00')), $ts('2026-12-14 09:00'));
t('weekly: in the site time zone (UTC 05:30 Monday = 09:00 Tehran)', G::weekly_open($w, (new DateTimeImmutable('2026-12-07 05:30', new DateTimeZone('UTC')))->getTimestamp()), true);
$s0 = array('sched_weekly' => '1@09:00-17:00');
$st = G::state($s0, G::context(7, array('now' => $ts('2026-12-08 10:00'), 'ip_key' => 'k', 'access' => false)));
t('state: outside the hours → hours / efb_form_outside_hours, opens_at = next Monday 09:00', array($st['state'], $st['code'], $st['opens_at']), array('hours', 'efb_form_outside_hours', $ts('2026-12-14 09:00')));
t('message: the next opening in the sentence', (bool) preg_match('/It opens again on .*2026-12-14 09:00/u', G::message($st, G::cfg($s0))), true);
t('message: the owner\'s text with %s', G::message($st, G::cfg(array('sched_weekly' => '1@09:00-17:00', 'sched_weekly_msg' => 'Back at %s'))), "Back at \u{2068}2026-12-14 09:00\u{2069}");
t('error(): reopen_at for the visitor', G::error($st, G::cfg($s0))->get_error_data()['reopen_at'], $ts('2026-12-14 09:00'));
$st2 = G::state($s0, G::context(7, array('now' => $ts('2026-12-14 10:00'), 'ip_key' => 'k', 'access' => false)));
t('state: inside the hours → open', $st2['state'], 'open');
$st3 = G::state($s0 + array('sched_grace' => '10'), G::context(7, array('now' => $ts('2026-12-14 17:05'), 't0' => $ts('2026-12-14 16:50'), 'ip_key' => 'k', 'access' => false)));
t('state: sched_grace keeps a session that started inside the window', $st3['state'], 'open');
t('has_rules: weekly alone counts; an old form has none', array(G::has_rules(G::cfg($s0)), G::has_rules(G::cfg(array('formName' => 'x')))), array(true, false));

/* ------------------------------------------------------------ 2. A2 ledger */
$b1 = Rate_Limit::bucket('lu:9', '42', '0');
$b2 = Rate_Limit::bucket('li:9', 'ipk', '0');
Rate_Limit::reserve_bucket($b1, 'lu:9', Rate_Limit::NEVER, 1, 0);
Rate_Limit::reserve_bucket($b2, 'li:9', Rate_Limit::NEVER, 5, 0);
G::ledger_save(101, array(array('b' => G::total_bucket(9), 's' => 'lt:9', 'e' => Rate_Limit::NEVER, 'l' => 3), array('b' => $b1, 's' => 'lu:9'), array('b' => $b2, 's' => 'li:9')));
t('ledger: the per-person claims are written, not the total', (int) $db->get_var("SELECT COUNT(*) FROM {$db->prefix}emsfb_gclaim_ WHERE msg_id = 101"), 2);
G::on_entries_purged(array(101), 'delete', array(), array(9));
t('ledger: a permanent delete gives the places back', array(Rate_Limit::peek_bucket($b1), Rate_Limit::peek_bucket($b2)), array(0, 0));
t('ledger: … and forgets the entry (a second purge gives nothing)', array((int) $db->get_var("SELECT COUNT(*) FROM {$db->prefix}emsfb_gclaim_ WHERE msg_id = 101"), G::ledger_release(array(101))), array(0, 0));
Rate_Limit::reserve_bucket($b1, 'lu:9', Rate_Limit::NEVER, 1, 0);
G::ledger_save(102, array(array('b' => $b1, 's' => 'lu:9')));
G::hold_save(102, 9, array(array('b' => $b1, 's' => 'lu:9', 'e' => Rate_Limit::NEVER, 'l' => 1)));
G::on_payment_status(array('msg_id' => 102, 'id' => 1, 'form_id' => 9), 'pending', 'failed');
t('ledger: a failed payment gave the place back once', Rate_Limit::peek_bucket($b1), 0);
Rate_Limit::reserve_bucket($b1, 'lu:9', Rate_Limit::NEVER, 1, 0);
G::on_entries_purged(array(102), 'delete', array(), array(9));
t('ledger: deleting that entry does not give it back twice (another person holds it now)', Rate_Limit::peek_bucket($b1), 1);

/* ------------------------------------------------------------ 3. A3 sealed drafts */
$tok = str_repeat('ab', 32);
$plain = '[{\"id_\":\"x\",\"value\":\"secret answer\"}]';
$sealed = Drafts::seal($plain, $tok);
t('seal: efbenc1 (sodium), the answer is not readable', array(substr($sealed, 0, 8), strpos($sealed, 'secret') === false), array('efbenc1:', true));
t('unseal: the token opens it; another token does not', array(Drafts::unseal($sealed, $tok), Drafts::unseal($sealed, str_repeat('cd', 32))), array($plain, null));
t('unseal: plain content passes (an old draft)', Drafts::unseal($plain, $tok), $plain);
$key = Drafts::content_key($tok);
$iv = random_bytes(12); $tag = '';
$c = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, 'efb-draft');
t('unseal: the OpenSSL fallback (efbenc2)', Drafts::unseal('efbenc2:' . base64_encode($iv . $tag . $c), $tok), $plain);
t('unseal: a tampered box fails', Drafts::unseal(substr($sealed, 0, -4) . 'AAAA', $tok), null);
t('is_sealed', array(Drafts::is_sealed($sealed), Drafts::is_sealed($plain)), array(true, false));

/* ------------------------------------------------------------ 4. sanitize */
t('acc_lock: an id or \'\'', array(A::sanitize_key('acc_lock', 'password'), A::sanitize_key('acc_lock', 'acl'), A::sanitize_key('acc_lock', 'Bad Id'), A::sanitize_key('acc_lock', '<x>')), array('password', 'acl', '', ''));
t('acc_scope, age_mode, time_mode: allow-lists', array(A::sanitize_key('acc_scope', 'fill'), A::sanitize_key('acc_scope', 'x'), A::sanitize_key('age_mode', 'dob'), A::sanitize_key('time_mode', 'nope')), array('fill', 'view_fill', 'dob', 'submit'));
t('numbers in range with Persian digits', array(A::sanitize_key('age_min', '۱۸'), A::sanitize_key('age_min', '0'), A::sanitize_key('rdrct_delay', '31'), A::sanitize_key('rdrct_delay', '0'), A::sanitize_key('time_limit', '241'), A::sanitize_key('kiosk_reset', '1'), A::sanitize_key('kiosk_idle', '0')), array('18', '', '', '0', '', '', '0'));
t('texts: tags out, lengths', array(A::sanitize_key('land_title', '<b>Hi</b>'), mb_strlen(A::sanitize_key('land_btn', str_repeat('x', 99)))), array('Hi', 60));
t('unknown key: null', A::sanitize_key('formName', 'x'), null);
$rows = A::normalize(array(array('acc_lock' => 'password', 'acc_pw' => 'open-sesame')), null);
t('normalize: acc_pw leaves the form, acc_pw_set = 1', array(isset($rows[0]['acc_pw']), $rows[0]['acc_pw_set']), array(false, '1'));
A::on_form_saved(5);
t('on_form_saved: the hash is written for the form, never the password', array(password_verify('open-sesame', A::secret(5)), strpos(json_encode($GLOBALS['opts']), 'open-sesame')), array(true, false));
$rows2 = A::normalize(array(array('acc_lock' => 'password')), array(array('acc_pw_set' => '1')));
t('normalize: an empty password keeps the old one', array($rows2[0]['acc_pw_set'], A::secret(5) !== ''), array('1', true));

/* ------------------------------------------------------------ 5. P24 */
A::$cookies = array();
$f5 = array('acc_lock' => 'password', 'acc_pw_set' => '1');
t('chain: password', array_map(function ($l) { return $l[0]; }, A::chain($f5)), array('password'));
t('chain: age first, then the lock', array_map(function ($l) { return $l[0]; }, A::chain($f5 + array('age_min' => '18'))), array('age', 'password'));
t('locked: a visitor without a session', A::locked($f5, 5), true);
$st = G::state($f5, G::context(5, array('ip_key' => 'k')));
t('state: locked / efb_access_required', array($st['state'], $st['code']), array('locked', 'efb_access_required'));
t('state: AutoPilot\'s status context ignores the lock', G::state($f5, G::context(5, array('ip_key' => 'k', 'access' => false)))['state'], 'open');
t('missing provider: locked (fail closed)', A::locked(array('acc_lock' => 'gone'), 6), true);
$p = A::providers()['password'];
// The failures are counted per 15-minute window of the clock: the clock stands still here, in the middle of a window,
// so a run that crosses xx:00, xx:15 … does not split the tries over two windows (QA r20).
Rate_Limit::$now = 1800000000 + 450;
$bad = $p->unlock($f5, 5, array('password' => 'nope'), 'password', array());
t('password: wrong → efb_access_denied', array($bad['ok'], $bad['code']), array(false, 'efb_access_denied'));
$good = $p->unlock($f5, 5, array('password' => 'open-sesame'), 'password', array());
t('password: right → claims (a version of the hash, not the password)', array($good['ok'], strlen($good['claims']['v'])), array(true, 12));
for ($i = 0; $i < 10; $i++) $p->unlock($f5, 5, array('password' => 'x' . $i), 'password', array());
$lock = $p->unlock($f5, 5, array('password' => 'open-sesame'), 'password', array());
t('password: after 10 failures even the right one waits (efb_access_locked, minutes in the text)', array($lock['ok'], $lock['code'], (bool) preg_match('/try again in \d+ minutes/', $lock['message'])), array(false, 'efb_access_locked', true));
Rate_Limit::$now = 1800000000 + 900;
t('password: … and the next window lets the right one in', $p->unlock($f5, 5, array('password' => 'open-sesame'), 'password', array())['ok'], true);
Rate_Limit::$now = null;
$m = new ReflectionMethod(A::class, 'session_put'); $m->setAccessible(true);
$m->invoke(null, 5, array('p' => array('password' => $good['claims']), 'q' => array()));
t('session: the cookie holds a random id; the claims stay on the server', array((bool) preg_match('/^[a-f0-9]{32}$/', A::$cookies['efb_acc_5']), strpos(json_encode(A::$cookies), 'v') === false, A::locked($f5, 5)), array(true, true, false));
t('reserve: unlocked → no error, no claims', A::reserve($f5, 5), array());
update_option('emsfb_form_secret_5', array('pw' => wp_hash_password('changed')));
$r = A::reserve($f5, 5);
t('reserve: the password changed meanwhile → efb_access_required at the submit', is_wp_error($r) ? $r->get_error_code() : $r, 'efb_access_required');
A::session_end(5);
t('session_end: locked again', A::locked($f5, 5), true);
// A provider of an add-on with scope "fill" and a once-per-row claim.
class Test_Fill_Provider extends \Emsfb\Access_Provider {
	public function scope(array $s0, $fid) { return 'fill'; }
	public function screen(array $s0, $fid, array $q) { return array('title' => 'T', 'fields' => array(), 'step' => 'x'); }
	public function unlock(array $s0, $fid, array $in, $step, array $q) { return array('ok' => true, 'claims' => array('id' => 'M-1')); }
	public function reserve(array $s0, $fid, array $c) {
		$b = Rate_Limit::bucket('la:' . $fid, $c['id'], '0');
		if (!Rate_Limit::reserve_bucket($b, 'la:' . $fid, Rate_Limit::NEVER, 1, 0)) return new WP_Error('efb_access_used', 'used', array('status' => 403));
		return array(array('b' => $b, 's' => 'la:' . $fid, 'e' => Rate_Limit::NEVER, 'l' => 1));
	}
	public function entry_rows(array $s0, $fid, array $c) { return array(array('id_' => 'access_id', 'name' => 'Access ID', 'value' => $c['id'])); }
}
$GLOBALS['filters']['efb_access_providers'] = function ($l) { $l['tfill'] = new Test_Fill_Provider(); return $l; };
$f8 = array('acc_lock' => 'tfill');
t('fill scope: not locked for viewing', A::locked($f8, 8), false);
t('fill scope: the submit refuses without the unlock', A::reserve($f8, 8)->get_error_code(), 'efb_access_required');
$m->invoke(null, 8, array('p' => array('tfill' => array('id' => 'M-1')), 'q' => array()));
$c1 = A::reserve($f8, 8);
t('fill scope: unlocked → the once-per-row claim', array(count($c1), $c1[0]['s']), array(1, 'la:8'));
t('once per row: the second submit is refused', A::reserve($f8, 8)->get_error_code(), 'efb_access_used');
$res = G::reserve_for_submit($f8, array(), 8, G::context(8, array('ip_key' => 'k')));
t('Form_Gate::reserve_for_submit passes the provider\'s refusal on', is_wp_error($res) ? $res->get_error_code() : 'none', 'efb_access_used');
$items = A::entry_rows(array(array('id_' => 'a', 'value' => 'x')), 8);
t('entry_rows: needs the form rows (Payments\\Service absent here) — the access_id row is still added', end($items)['id_'] ?? '', 'access_id');
// Time limit.
G::$now = $ts('2026-12-07 10:00');
$sig = new ReflectionMethod(A::class, 'tl_sign'); $sig->setAccessible(true);
$started = G::$now - 12 * 60;
A::$cookies['efb_tl_9'] = $started . '.' . $sig->invoke(null, 9, $started);
$f9 = array('time_limit' => '10');
t('time limit: 12 min after the start of a 10-min limit is inside the 2-min grace', A::reserve($f9, 9), array());
G::$now += 61;
t('time limit: after the grace → efb_time_up', A::reserve($f9, 9)->get_error_code(), 'efb_time_up');
A::$cookies['efb_tl_9'] = $started . '.' . str_repeat('0', 24);
t('time limit: a forged start is ignored (no start known)', A::started(9), null);
G::$now = null;

/* ------------------------------------------------------------ 6. age */
$now = $ts('2026-12-07 12:00');
t('age: birthday today counts, tomorrow not yet', array(\Emsfb\Access_Age::age('2008-12-07', $now), \Emsfb\Access_Age::age('2008-12-08', $now)), array(18, 17));
t('age: Persian digits; impossible or future dates → null', array(\Emsfb\Access_Age::age('۲۰۰۰-۰۱-۰۱', $now), \Emsfb\Access_Age::age('2001-02-30', $now), \Emsfb\Access_Age::age('2030-01-01', $now)), array(26, null, null));
$age = A::providers()['age'];
$cf = array('age_min' => '18', 'age_mode' => 'confirm');
t('age confirm: yes → ok, no → denied for the session (final)', array($age->unlock($cf, 1, array('answer' => 'yes'), '', array())['ok'], $age->unlock($cf, 1, array('answer' => 'no'), '', array())['final']), array(true, true));

/* ------------------------------------------------------------ 7. endings */
$enc = A::sanitize_end_rules(array(array('f' => 'plan', 'op' => 'is', 'v' => 'Gold', 't' => 'Welcome, gold member', 'm' => "Line 1\n<b>x</b>"), array('f' => 'bad id!', 't' => 'x'), array('f' => 'age', 'op' => 'gt', 'v' => '60', 'u' => 'javascript:alert(1)', 't' => 'Senior'), array('f' => 'n', 'op' => 'zzz', 't' => 'T')));
$dec = A::end_rules_decode($enc);
t('end_rules: bad ids dropped, unknown op → is, javascript: URL dropped, tags out', array(count($dec), $dec[1]['u'], $dec[2]['op'], $dec[0]['m']), array(3, '', 'is', "Line 1\nx"));
$form = array(array('end_rules' => $enc));
$r = A::confirmation(null, $form, array(array('id_' => 'plan', 'value' => 'gold')));
t('confirmation: case-insensitive is → message with the ending\'s title, text escaped with <br>', array($r['action'], $r['done'], $r['message']), array('message', 'Welcome, gold member', "Line 1<br />\nx"));
t('confirmation: gt with Persian digits', A::confirmation(null, $form, array(array('id_' => 'age', 'value' => '۶۵')))['done'], 'Senior');
t('confirmation: no rule matches → null (the usual thank-you)', A::confirmation(null, $form, array(array('id_' => 'plan', 'value' => 'Silver'))), null);
t('confirmation: the logic add-on\'s answer wins', A::confirmation(array('action' => 'redirect'), $form, array()), array('action' => 'redirect'));
t('end_match: a choice list (comma), has, not, empty', array(A::end_match(array('op' => 'is', 'v' => 'b'), array('a, b')), A::end_match(array('op' => 'has', 'v' => 'ol'), array('Gold')), A::end_match(array('op' => 'not', 'v' => 'x'), array('y')), A::end_match(array('op' => 'empty'), array(''))), array(true, true, true, true));
$redir = A::confirmation(null, array(array('end_rules' => A::sanitize_end_rules(array(array('f' => 'q', 'op' => 'is', 'v' => '1', 'u' => 'https://example.test/a?b=1'))))), array(array('id_' => 'q', 'value' => '1')));
t('confirmation: an ending with an address redirects', array($redir['action'], $redir['url']), array('redirect', 'https://example.test/a?b=1'));

/* ------------------------------------------------------------ 8. calendar routes and schema: the page's rule */
if (!function_exists('__')) { function __($s, $d = '') { return $s; } }
if (!function_exists('is_user_logged_in')) { function is_user_logged_in() { return false; } }
require_once __DIR__ . '/../includes/class-Emsfb-calendar-rest.php';
$ago = function ($m) use ($tz) { return (new DateTimeImmutable('@' . (G::now() - 60 * $m)))->setTimezone($tz)->format('Y-m-d\TH:i'); };
$say = function ($s0, $filling = false) { $r = \Emsfb\Calendar_Rest::access(array($s0), 77, $filling); return $r === true ? 'ok' : $r->get_error_code(); };
t('schema: an old form, a "fill" lock: open; a lock, an age, before and after the schedule: the page\'s code', array($say(array('formName' => 'x')), $say(array('acc_lock' => 'password', 'acc_scope' => 'fill')),
	$say(array('acc_lock' => 'password')), $say(array('age_min' => '18')), $say(array('sched_open' => $ago(-60))), $say(array('sched_close' => $ago(60)))),
	array('ok', 'ok', 'efb_access_required', 'efb_access_required', 'efb_form_pending', 'efb_form_closed'));
t('calendar routes: sched_grace for a page opened before the close, no longer', array($say(array('sched_close' => $ago(5), 'sched_grace' => '30'), true), $say(array('sched_close' => $ago(5), 'sched_grace' => '30')), $say(array('sched_close' => $ago(45), 'sched_grace' => '30'), true)),
	array('ok', 'efb_form_closed', 'efb_form_closed'));

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
