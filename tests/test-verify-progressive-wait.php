<?php
/**
 * QA round 6 (G2-3): waits a visitor can read, and a gentle lock for a session that tries several addresses.
 *
 *  - Verification::duration(): "4 min", "22 h 39 min" (the minutes rounded up, never "come back too early"), through
 *    the phrases vrfMin / vrfHMin, in the page's digits (Persian, Arabic-Indic); no "H:MM:SS";
 *  - R11 V1 (owner): with the default per-session limits a session gets up to 6 codes a day, to the same address
 *    or to others, and at most 3 different addresses a day (as in 4.3.1); the 4th new address says a new address
 *    cannot be used today while an address already sent a code still can; the 7th code says "try again tomorrow";
 *    both reset the next day; on the test clock;
 *  - a limit the owner set (another number, or the efb_verify_limit filter) keeps its old meaning: that many per day;
 *  - the stored settings are not rewritten;
 *  - a destination locked for wrong codes says the time left in the day window, not a flat 24 hours.
 *
 * Run: php tests/test-verify-progressive-wait.php
 */
require __DIR__ . '/verify-test-lib.php';
require_once __DIR__ . '/../includes/class-Emsfb-form-gate.php';
use Emsfb\Verification as V;

vt('duration 59 s → "1 min" (rounded up)', V::duration(59), '1 min');
vt('duration 245 s → "5 min"', V::duration(245), '5 min');
vt('duration 22:38:24 → "22 h 39 min"', V::duration(22 * 3600 + 38 * 60 + 24), '22 h 39 min');
vt('duration in Persian digits (fa_IR)', V::duration(22 * 3600 + 38 * 60 + 24, 'fa_IR'), '۲۲ h ۳۹ min');
vt('duration in Arabic-Indic digits (ar)', V::duration(245, 'ar'), '٥ min');
vt('the phrases have translator comments in functions.php', array_map(function ($k) { return (bool) preg_match('#/\* translators: [^\n]*\*/\s*\n\s*"' . $k . '" =>#', file_get_contents(__DIR__ . '/../includes/functions.php')); }, array('vrfMin', 'vrfHMin', 'vrfLimitNewAddr', 'vrfLimitDay')), array(true, true, true, true));
vt('… and reach the visitor\'s page (public_keys)', array_values(array_intersect(array('vrfMin', 'vrfHMin', 'vrfLimitNewAddr', 'vrfLimitDay'), V::public_keys())), array('vrfMin', 'vrfHMin', 'vrfLimitNewAddr', 'vrfLimitDay'));
vt('… with the same English text in functions.php and the class fallback', array_map(function ($k) { $t = (new ReflectionClass('Emsfb\\Verification'))->getConstant('TEXTS'); return strpos(file_get_contents(__DIR__ . '/../includes/functions.php'), "esc_html__('" . $t[$k] . "'") !== false; }, array('vrfLimitNewAddr', 'vrfLimitDay')), array(true, true));

/** One send of a new address from a new IP in session $sid; [status, code, retry_after, message]. */
function g23_send($fid, $sid, $n) {
	$GLOBALS['vt_ip'] = '198.51.100.' . ($n % 250);
	list($st, $d) = vt_send($fid, 'eml1', "g23-{$sid}-{$n}@example.com", $sid);
	return array($st, $st === 200 ? 200 : $d['code'], $st === 200 ? 0 : (int) ($d['data']['retry_after'] ?? -1), $st === 200 ? '' : (string) $d['m']);
}
$day0 = 1800000000 - (1800000000 % 86400) + 86400 + 5;

/** One send to the fixed address $addr of session $sid (a new IP each time); [status, code, retry_after, message, limit]. */
function r11_send($fid, $sid, $addr, $n) {
	$GLOBALS['vt_ip'] = '192.0.2.' . ($n % 250);
	list($st, $d) = vt_send($fid, 'eml1', $addr, $sid);
	return array($st, $st === 200 ? 200 : $d['code'], $st === 200 ? 0 : (int) ($d['data']['retry_after'] ?? -1), $st === 200 ? '' : (string) $d['m'], $st === 200 ? '' : (string) ($d['data']['limit'] ?? ''));
}
$codes = function ($rows) { return array_map(function ($a) { return $a[1]; }, $rows); };

// R11 V1 (owner): the SAME address may get up to 6 codes a session a day; DIFFERENT addresses at most 3 a day (4.3.1).
vt_env();
$fid = vt_form(array(vt_email('eml1', 'otp')));
$before = V::settings();
$r = array();
// The resend waits (1, 2, 5, 10 min) and 3 an hour per address are kept: 3 sends in the first hour, 3 in the second.
foreach (array(0, 700, 1400, 3600, 4300, 5000) as $i => $at) { V::$now = $day0 + $at; $r[] = r11_send($fid, 's1', 'same@example.com', $i); }
vt('6 codes to the same address in a day are sent', $codes($r), array(200, 200, 200, 200, 200, 200));
V::$now = $day0 + 7200 + 700;
$x = r11_send($fid, 's1', 'same@example.com', 7);
vt('the 7th code to the same address is refused for the rest of the day', array($x[1], $x[2] > 3600 && $x[2] <= 86400, $x[4]), array('efb_verify_limit', true, 'day'));
vt('… the visitor reads "try again tomorrow", with the time left in hours and minutes', array((bool) preg_match('/tomorrow/i', $x[3]), (bool) preg_match('/ in \d+ h \d+ min\.$/', $x[3])), array(true, true));
$x = r11_send($fid, 's1', 'other@example.com', 8);
vt('… and a new address is refused too, with the same "tomorrow" sentence (the session had its 6 codes)', array($x[1], $x[4]), array('efb_verify_limit', 'day'));
V::$now = $day0 + 86400 + 700;
vt('the next day the same address gets a code again', r11_send($fid, 's1', 'same@example.com', 9)[1], 200);
vt('the stored settings are not rewritten', V::settings(), $before);

vt_env();
$fid = vt_form(array(vt_email('eml1', 'otp')));
V::$now = $day0 + 2 * 3600;
$r = array();
for ($i = 1; $i <= 3; $i++) $r[] = r11_send($fid, 's2', "a{$i}@example.com", $i);
vt('3 different addresses of a session are sent', $codes($r), array(200, 200, 200));
$x = r11_send($fid, 's2', 'a4@example.com', 4);
vt('the 4th new address is refused for the day (not a 10-minute wait)', array($x[1], $x[2] > 3600 && $x[2] <= 86400, $x[4]), array('efb_verify_limit', true, 'new_address'));
vt('… the visitor reads that a new address cannot be used today and an address already sent a code still can', array((bool) preg_match('/new .*today/i', $x[3]), (bool) preg_match('/already/i', $x[3]), (bool) preg_match('/\d+:\d\d/', $x[3])), array(true, true, false));
V::$now = $day0 + 2 * 3600 + 600;
vt('… still refused 10 minutes later', r11_send($fid, 's2', 'a5@example.com', 5)[4], 'new_address');
vt('… while a code to the 1st address is still sent', r11_send($fid, 's2', 'a1@example.com', 6)[1], 200);
$r = array();
foreach (array(1200, 1900) as $i => $at) { V::$now = $day0 + 2 * 3600 + $at; $r[] = r11_send($fid, 's2', 'a2@example.com', 7 + $i); }
vt('… and the session keeps its 6 codes a day (2 more to the 2nd address)', $codes($r), array(200, 200));
V::$now = $day0 + 2 * 3600 + 2600;
vt('… the 7th code of the session is refused, "tomorrow"', r11_send($fid, 's2', 'a3@example.com', 9)[4], 'day');
vt('another session is not affected', r11_send($fid, 's3', 'a4@example.com', 10)[1], 200);
V::$now = $day0 + 86400 + 2 * 3600;
$r = array();
for ($i = 4; $i <= 6; $i++) $r[] = r11_send($fid, 's2', "a{$i}@example.com", 10 + $i);
vt('the next day the session can use 3 new addresses again', $codes($r), array(200, 200, 200));

// R11 V1: the portal sign-in code follows the same rule (a resend to the same address is not a new address). The
// resend is known from a counter, not from the challenges (those exist only for an identity with entries: no oracle).
require_once __DIR__ . '/../includes/class-Emsfb-owner-index.php';
require_once __DIR__ . '/../includes/class-Emsfb-portal-core.php';
vt_env();
$GLOBALS['wpdb']->exec_mysql_ddl(\Emsfb\Owner_Index::ddl($GLOBALS['wpdb']->prefix, ''));
$rp = new ReflectionProperty('Emsfb\\Owner_Index', 'ready'); $rp->setAccessible(true); $rp->setValue(null, null);
add_filter('efb_portal_active', function () { return true; });
$psend = function ($addr, $n) { $GLOBALS['vt_ip'] = '192.0.2.' . (100 + $n); $r = \Emsfb\Portal_Core::send_code('email', $addr, array('psid' => 'r11-portal-session-01')); return is_wp_error($r) ? array($r->get_error_code(), (string) (($r->get_error_data())['limit'] ?? '')) : array('ok', ''); };
$r = array();
foreach (array(0, 700, 1400, 3600, 4300, 5000) as $i => $at) { V::$now = $day0 + $at; $r[] = $psend('p1@example.com', $i)[0]; }
vt('portal sign-in: 6 codes to the same address in a day', $r, array('ok', 'ok', 'ok', 'ok', 'ok', 'ok'));
V::$now = $day0 + 7200 + 700;
vt('… the 7th is refused, "tomorrow"', $psend('p1@example.com', 7), array('efb_verify_limit', 'day'));
vt_env();
$GLOBALS['wpdb']->exec_mysql_ddl(\Emsfb\Owner_Index::ddl($GLOBALS['wpdb']->prefix, ''));
add_filter('efb_portal_active', function () { return true; });
V::$now = $day0 + 3 * 3600;
$r = array();
foreach (array('p1', 'p2', 'p3', 'p4') as $i => $a) $r[] = $psend("{$a}@example.com", $i);
V::$now = $day0 + 3 * 3600 + 120;
$r[] = $psend('p1@example.com', 5);
vt('portal sign-in: 3 new addresses, the 4th refused ("new address"), the 1st still gets a code', $r, array(array('ok', ''), array('ok', ''), array('ok', ''), array('efb_verify_limit', 'new_address'), array('ok', '')));

vt_env();
$fid = vt_form(array(vt_email('eml1', 'otp')));
V::save_settings(array('limits' => array('sid_destinations' => 5)));
V::$now = $day0 + 3 * 3600;
$r = array();
for ($i = 1; $i <= 6; $i++) $r[] = g23_send($fid, 's2', $i);
vt('an owner-set limit (5 addresses) keeps its meaning: 5 a day, then the rest of the day', array(array_map(function ($a) { return $a[1]; }, $r), $r[5][2] > 3600), array(array(200, 200, 200, 200, 200, 'efb_verify_limit'), true));
vt('… its refusal says a new address cannot be used today', (bool) preg_match('/already/i', $r[5][3]), true);

vt_env();
$fid = vt_form(array(vt_email('eml1', 'otp')));
add_filter('efb_verify_limit', function ($v, $name) { return $name === 'sid_destinations' ? 2 : $v; });
V::$now = $day0 + 5 * 3600;
$r = array();
for ($i = 1; $i <= 3; $i++) $r[] = g23_send($fid, 's3', $i);
vt('a limit set with the efb_verify_limit filter (2) keeps its meaning too', array(array_map(function ($a) { return $a[1]; }, $r), $r[2][2] > 3600), array(array(200, 200, 'efb_verify_limit'), true));

vt_env();
$s = V::settings();
V::$now = $day0 + 20 * 3600;
for ($i = 0; $i < 10; $i++) V::record_failure('email', 'dest-hash-1', '');
$w = V::locked_out('email', 'dest-hash-1', '', $s);
vt('a destination locked for wrong codes waits for the end of its day window (4 h here), not a flat 24 h', array($w > 0, $w <= 4 * 3600), array(true, true));

vt_done();
