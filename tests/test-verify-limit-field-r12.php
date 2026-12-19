<?php
/**
 * QA r12 V3 (critic r11, low): every refusal for a wait or a limit says which kind it is (`limit`: wait, day or
 * new_address) in its error data and in the page's answer (Verification::envelope()), so verify-efb.js can tell a short
 * wait from "no more codes today" the same way for each (the cooldown said nothing before). The owner's two
 * per-visit limits (Settings › Verification) say they count per day.
 *
 * Run: php tests/test-verify-limit-field-r12.php
 */
require __DIR__ . '/verify-test-lib.php';
use Emsfb\Verification as V;

/* 1. the cooldown (a resend too soon) */
vt_env();
$fid = vt_form(array(vt_mobile('mob1')));
vt_provider();
vt_send($fid, 'mob1', '+989121234567');
$r = V::rest_send(vt_req(array('form_id' => $fid, 'field_id' => 'mob1', 'destination' => '+989121234567', 'runtime_token' => vt_token($fid))));
$d = $r instanceof WP_Error ? $r->get_error_data() : array();
vt('the cooldown: efb_verify_cooldown with retry_after', array($r instanceof WP_Error ? $r->get_error_code() : '', isset($d['retry_after'])), array('efb_verify_cooldown', true));
vt('the cooldown: its error data says the kind (limit: wait)', $d['limit'] ?? null, 'wait');
$e = V::envelope($r);
$e = is_object($e) && method_exists($e, 'get_data') ? $e->get_data() : $e;
vt('the cooldown: the page\'s answer carries limit too', array($e['code'] ?? '', $e['limit'] ?? null, $e['retry_after'] ?? null), array('efb_verify_cooldown', 'wait', 60));

/* 2. the daily limit of the address, and the hourly one: the kind as before */
vt_env();
$fid = vt_form(array(vt_mobile('mob1')));
vt_provider();
V::save_settings(array('sms' => array('provider' => 'fake', 'allowed_countries' => array('ir'), 'max_sends_dest_hour' => 1, 'max_sends_dest_day' => 50)));
vt_send($fid, 'mob1', '+989121234567');
V::$now += 61;
list($st, $d) = vt_send($fid, 'mob1', '+989121234567');
vt('the hourly limit: efb_verify_limit, limit wait', array($st, $d['code'], $d['data']['limit'] ?? null), array(429, 'efb_verify_limit', 'wait'));
vt_env();
$fid = vt_form(array(vt_mobile('mob1')));
vt_provider();
V::save_settings(array('sms' => array('provider' => 'fake', 'allowed_countries' => array('ir'), 'max_sends_dest_hour' => 20, 'max_sends_dest_day' => 1)));
vt_send($fid, 'mob1', '+989121234567');
V::$now += 61;
list($st, $d) = vt_send($fid, 'mob1', '+989121234567');
vt('the daily limit: efb_verify_limit, limit day', array($st, $d['code'], $d['data']['limit'] ?? null), array(429, 'efb_verify_limit', 'day'));

/* 3. every cooldown / limit refusal in the code names its kind (the client portal's sign-in code too) */
$bad = array();
foreach (array('class-Emsfb-verification.php', 'class-Emsfb-portal-core.php') as $f) {
	foreach (file(dirname(__DIR__) . '/includes/' . $f) as $i => $line) {
		if (preg_match("/'efb_verify_(cooldown|limit)'/", $line) && preg_match('/WP_Error|self::err\(/', $line) && strpos($line, "'limit'") === false) $bad[] = $f . ':' . ($i + 1);
	}
}
vt('every efb_verify_cooldown / efb_verify_limit error names its kind (limit)', $bad, array());

/* 4. the two per-visit limits say "per day" (Settings › Verification), in the phrase and in the script's fallback */
$fn = file_get_contents(dirname(__DIR__) . '/includes/functions.php');
$js = file_get_contents(dirname(__DIR__) . '/includes/admin/assets/js/verify-settings-efb.js');
foreach (array('vrfLimSidDest', 'vrfLimSidSends') as $k) {
	preg_match("/'" . $k . "' => __\\('([^']*)'/", $fn, $m);
	preg_match("/" . $k . "', '([^']*)'/", $js, $n);
	vt("$k: the phrase says per day", isset($m[1]) && stripos($m[1], 'per day') !== false, true);
	vt("$k: the settings script's fallback is the same sentence", ($n[1] ?? null), ($m[1] ?? ''));
}

vt_done();
