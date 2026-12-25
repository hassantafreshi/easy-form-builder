<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/*
 * Human Shield, balanced and strict: a visitor whose address changes between the check, the file and the send (an
 * office with several exits, Wi-Fi to mobile data, IPv4 / IPv6) is accepted like anybody else, and the event log notes
 * the change. What a check is tied to is still enforced: one use, its form, route, session and browser; and every
 * address keeps its own limits and lists.
 *
 * Run: php tests/test-human-shield-network-change.php   (needs a WordPress test site, see tests/wp-env.php)
 */
define('WP_USE_THEMES', false);
define('EFB_HUMAN_SHIELD_RUNTIME', true);
require_once __DIR__ . '/wp-env.php';
$wp_load = efb_test_wp_load_or_skip();
require $wp_load;
global $wpdb;
efb_test_require_addon_dir('human-shield');
foreach (array('', '-rate-limiter', '-detector', '-rest', '-notification-gate') as $f) require_once dirname(__DIR__) . '/vendor/human-shield/class-Emsfb-human-shield' . $f . '.php';

$pass = $fail = 0;
function t($n, $got, $want) { global $pass, $fail; if ($got === $want) { $pass++; echo "[PASS] $n\n"; return; } $fail++; echo "[FAIL] $n\n  got:  " . wp_json_encode($got) . "\n  want: " . wp_json_encode($want) . "\n"; }

$_SERVER['REMOTE_ADDR'] = '198.51.100.77';
$_SERVER['HTTP_USER_AGENT'] = $UA = 'EFB-Network-Test/1.0';
$shield = Emsfb\Emsfb_Human_Shield::instance();
$shield->maybe_create_tables(); // the add-on may never have run on this site
$before = get_option('emsfb_human_shield_settings', null);
$stts = $wpdb->prefix . 'emsfb_stts_';
$SID = wp_date('ymdHis') . 'NetTst' . wp_rand(100, 999);
$SID2 = $SID . 'b';
$since = (int) $wpdb->get_var('SELECT MAX(id) FROM ' . $shield->table_name('events'));
register_shutdown_function(static function () use ($before, $wpdb, $stts, $SID, $SID2) {
	foreach (array($SID, $SID2) as $s) $wpdb->delete($stts, array('sid' => $s));
	if ($before === null) delete_option('emsfb_human_shield_settings'); else update_option('emsfb_human_shield_settings', $before);
});
$p = new ReflectionProperty($shield, 'rest');
$p->setAccessible(true);
$rest = $p->getValue($shield);
if (!$rest) { echo "SKIP: Human Shield runtime is off.\n"; exit(0); }
$FID = 990000 + wp_rand(1, 9000);
foreach (array($SID, $SID2) as $s) $wpdb->insert($stts, array('sid' => $s, 'fid' => $FID, 'type_' => 0, 'status' => 'visit', 'ip' => '', 'os' => '', 'browser' => '', 'uid' => 0, 'tc' => '', 'active' => 1, 'date' => wp_date('Y-m-d H:i:s'), 'read_date' => wp_date('Y-m-d H:i:s', time() + 3600)));
$req = function ($route, $body, $token = '') { $r = new WP_REST_Request('POST', $route); $r->set_header('Content-Type', 'application/json'); $r->set_body(wp_json_encode($body)); if ($token !== '') $r->set_header('x_efb_human_token', $token); return $r; };
$human = array('durationMs' => 40000, 'firstInteractionDelayMs' => 900, 'focusCount' => 4, 'inputCount' => 30, 'keyCount' => 30, 'pointerMoveCount' => 40, 'pointerDistance' => 900, 'clickCount' => 4, 'scrollCount' => 2, 'fieldsTouched' => 3, 'fieldCount' => 3, 'formFieldCount' => 3);
$SEND = '/Emsfb/v1/forms/message/add';
$FILE = '/Emsfb/v1/forms/file/upload';
// One address per step: the check's two requests, then the send. $n keeps every case in networks of its own, out of the minute limits.
$n = 0;
$nets = function () use (&$n) { $n++; return array("198.51.100.$n", "203.0.113.$n", sprintf('2001:db8:%x::9', $n)); };
$from = function ($ip) { $_SERVER['REMOTE_ADDR'] = $ip; };
$mint = function ($route, $a, $b) use ($rest, $req, $human, $from, $FID, $SID) {
	$from($a);
	$c = $rest->challenge($req('/EmsfbShield/v1/challenge', array('formId' => $FID, 'route' => $route, 'sid' => $SID)))->get_data();
	$from($b);
	$t = $rest->attest($req('/EmsfbShield/v1/attest', array('challengeId' => $c['challengeId'] ?? '', 'formId' => $FID, 'route' => $route, 'sid' => $SID, 'metrics' => $human)))->get_data();
	return isset($t['token']) ? $t['token'] : 'no token: ' . ($t['code'] ?? '?');
};
$send = function ($route, $token, $ip, $more = array()) use ($rest, $req, $from, $FID, $SID) {
	$from($ip);
	$g = $rest->guard_efb_rest(null, rest_get_server(), $req($route, $more + array('fid' => $FID, 'id' => $route === '/Emsfb/v1/forms/file/upload' ? 'abc1' : $FID, 'sid' => $SID), $token));
	return $g === null ? 'accepted' : ($g->get_data()['data']['code'] ?? 'refused');
};
$last = function () use ($wpdb, $shield) { return (string) $wpdb->get_var('SELECT reason_codes FROM ' . $shield->table_name('events') . ' ORDER BY id DESC LIMIT 1'); };

foreach (array('soft_block', 'strict') as $mode) {
	$shield->update_settings(array('mode' => $mode, 'enabled' => 1, 'ip_allowlist' => '', 'ip_blocklist' => '') + $shield->get_settings());
	foreach (array('a form' => $SEND, 'a file' => $FILE) as $what => $route) {
		list($a, $b, $c) = $nets();
		t("[$mode] $what, one address: accepted", $send($route, $mint($route, $a, $a), $a), 'accepted');
		t('... nothing noted', strpos($last(), 'network_changed'), false);
		list($a, $b, $c) = $nets();
		t("[$mode] $what, the network changes before the send: accepted", $send($route, $mint($route, $a, $a), $b), 'accepted');
		t('... and noted in the log', strpos($last(), 'network_changed') !== false, true);
		list($a, $b, $c) = $nets();
		t("[$mode] $what, another network on every request (IPv4, IPv4, IPv6): accepted", $send($route, $mint($route, $a, $b), $c), 'accepted');
	}
	list($a, $b, $c) = $nets();
	$tok = $mint($SEND, $a, $a);
	t("[$mode] the check of a send is not one for a file", $send($FILE, $tok, $a), 'efb_human_shield_blocked');
	t("[$mode] ... nor for another form", $send($SEND, $tok, $a, array('id' => $FID + 1)), 'efb_human_shield_blocked');
	t("[$mode] ... nor for another session", $send($SEND, $tok, $a, array('sid' => $SID2)), 'efb_human_shield_blocked');
	$_SERVER['HTTP_USER_AGENT'] = 'Another browser/2';
	t("[$mode] ... nor for another browser", $send($SEND, $tok, $a), 'efb_human_shield_blocked');
	$_SERVER['HTTP_USER_AGENT'] = $UA;
	list($a, $b, $c) = $nets();
	$tok = $mint($SEND, $a, $a);
	t("[$mode] a check is good for one send", array($send($SEND, $tok, $a), $send($SEND, $tok, $b)), array('accepted', 'efb_human_shield_blocked'));
	list($a, $b, $c) = $nets();
	$tok = $mint($SEND, $a, $a);
	$shield->update_settings(array('ip_blocklist' => $b) + $shield->get_settings());
	t("[$mode] a blocked address is refused with a good check too", $send($SEND, $tok, $b), 'efb_human_shield_blocked');
	$shield->update_settings(array('ip_blocklist' => '', 'submit_ip_per_minute' => 2) + $shield->get_settings());
	$got = array();
	list($a, $b, $c) = $nets();
	for ($i = 1; $i <= 3; $i++) $got[] = $send($SEND, $mint($SEND, $a, "203.0.113." . (100 + $i + ($mode === 'strict' ? 10 : 0))), $c);
	t("[$mode] the limit of an address counts whatever address the checks came from", $got, array('accepted', 'accepted', 'efb_human_shield_blocked'));
	$shield->update_settings(array('submit_ip_per_minute' => 5) + $shield->get_settings());
}
$wpdb->query($wpdb->prepare('DELETE FROM ' . $shield->table_name('events') . ' WHERE id > %d AND form_id IN (%d, %d)', $since, $FID, $FID + 1));

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
