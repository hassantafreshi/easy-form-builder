<?php
/**
 * QA round 6 (G2-3): waits a visitor can read, and a gentle lock for a session that tries several addresses.
 *
 *  - Verification::duration(): "4 min", "22 h 39 min" (the minutes rounded up, never "come back too early"), through
 *    the phrases vrfMin / vrfHMin, in the page's digits (Persian, Arabic-Indic); no "H:MM:SS";
 *  - with the default per-session limits (3 new addresses, 6 sends) a session that tries more addresses waits a
 *    little, then longer, and only a whole day after 10 new addresses: 3 per 10 minutes, 6 per hour, 10 per day;
 *    sends per session 6 per hour, 15 per day; on the test clock;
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
vt('the phrases have translator comments in functions.php', array_map(function ($k) { return (bool) preg_match('#/\* translators: [^\n]*\*/\s*\n\s*"' . $k . '" =>#', file_get_contents(__DIR__ . '/../includes/functions.php')); }, array('vrfMin', 'vrfHMin')), array(true, true));
vt('… and reach the visitor\'s page (public_keys)', array_values(array_intersect(array('vrfMin', 'vrfHMin'), V::public_keys())), array('vrfMin', 'vrfHMin'));

/** One send of a new address from a new IP in session $sid; [status, code, retry_after, message]. */
function g23_send($fid, $sid, $n) {
	$GLOBALS['vt_ip'] = '198.51.100.' . ($n % 250);
	list($st, $d) = vt_send($fid, 'eml1', "g23-{$sid}-{$n}@example.com", $sid);
	return array($st, $st === 200 ? 200 : $d['code'], $st === 200 ? 0 : (int) ($d['data']['retry_after'] ?? -1), $st === 200 ? '' : (string) $d['m']);
}
$day0 = 1800000000 - (1800000000 % 86400) + 86400 + 5;

vt_env();
$fid = vt_form(array(vt_email('eml1', 'otp')));
$before = V::settings();
V::$now = $day0;
$r = array();
for ($i = 1; $i <= 3; $i++) $r[] = g23_send($fid, 's1', $i)[1];
vt('default limits: the first 3 addresses of a session are sent', $r, array(200, 200, 200));
$x = g23_send($fid, 's1', 4);
vt('the 4th address within 10 minutes waits at most 10 minutes, not a day', array($x[1], $x[2] > 0 && $x[2] <= 600), array('efb_verify_limit', true));
vt('… and the visitor reads it in minutes, not H:MM:SS', array((bool) preg_match('/ in \d+ min\.$/', $x[3]), (bool) preg_match('/\d+:\d\d/', $x[3])), array(true, false));
V::$now = $day0 + 600;
$r = array();
for ($i = 4; $i <= 6; $i++) $r[] = g23_send($fid, 's1', $i)[1];
vt('after 10 minutes 3 more addresses are sent (6 in all)', $r, array(200, 200, 200));
V::$now = $day0 + 1200;
$x = g23_send($fid, 's1', 7);
vt('the 7th address in the same hour waits for the hour (at most 1 h)', array($x[1], $x[2] > 600 && $x[2] <= 3600), array('efb_verify_limit', true));
$r = array();
foreach (array(3600, 3600, 3600, 4200) as $k => $t) { V::$now = $day0 + $t; $r[] = g23_send($fid, 's1', 7 + $k)[1]; }
vt('the next hour: 3 more, then 1 after another 10 minutes (10 in all)', $r, array(200, 200, 200, 200));
V::$now = $day0 + 7200 + 600;
$x = g23_send($fid, 's1', 11);
vt('only after 10 addresses the session waits for the day', array($x[1], $x[2] > 3600 && $x[2] <= 86400), array('efb_verify_limit', true));
vt('… said in hours and minutes', (bool) preg_match('/ in \d+ h \d+ min\.$/', $x[3]), true);
vt('the stored settings are not rewritten', V::settings(), $before);

vt_env();
$fid = vt_form(array(vt_email('eml1', 'otp')));
V::save_settings(array('limits' => array('sid_destinations' => 5)));
V::$now = $day0 + 3 * 3600;
$r = array();
for ($i = 1; $i <= 6; $i++) $r[] = g23_send($fid, 's2', $i);
vt('an owner-set limit (5 addresses) keeps its meaning: 5 a day, then the rest of the day', array(array_map(function ($a) { return $a[1]; }, $r), $r[5][2] > 3600), array(array(200, 200, 200, 200, 200, 'efb_verify_limit'), true));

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
