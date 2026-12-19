<?php
/**
 * QA r12 V1 (decisions 22, 23), the server side the page relies on: a refused resend (the short wait, the daily limit
 * of one address, the session's daily cap) leaves the code already sent pending, so the visitor can still type it
 * (verify-efb.js keeps the code box open, tests/test-verify-resend-refused-r12.js). Only a code that was really
 * replaced (a resend that was sent, or one whose delivery failed after the new code was made) stops working.
 *
 * Run: php tests/test-verify-resend-refused-r12.php
 */
require __DIR__ . '/verify-test-lib.php';
use Emsfb\Verification as V;

$status = function ($cid) { return $GLOBALS['wpdb']->get_var("SELECT status FROM wp_emsfb_vrfy_ WHERE challenge_id = '{$cid}'"); };

/* 1. the short wait */
vt_env();
$fid = vt_form(array(vt_mobile('mob1')));
vt_provider();
list($st, $d) = vt_send($fid, 'mob1', '+989121234567');
$code = vt_last_code();
list($st2, $d2) = vt_send($fid, 'mob1', '+989121234567');
vt('set-up: a resend within the wait is refused (429 efb_verify_cooldown)', array($st, $st2, $d2['code']), array(200, 429, 'efb_verify_cooldown'));
vt('the wait: the code already sent is still pending', $status($d['challenge_id']), 'pending');
list($st3, $e) = vt_check($fid, 'mob1', $d['challenge_id'], $code);
vt('the wait: the code already sent still verifies (200, a token)', array($st3, !empty($e['token'])), array(200, true));

/* 2. the address's daily limit */
vt_env();
$fid = vt_form(array(vt_mobile('mob1')));
vt_provider();
V::save_settings(array('sms' => array('provider' => 'fake', 'allowed_countries' => array('ir'), 'max_sends_dest_hour' => 20, 'max_sends_dest_day' => 1)));
list($st, $d) = vt_send($fid, 'mob1', '+989121234567');
$code = vt_last_code();
V::$now += 61; // past the first wait, within the code's lifetime
list($st2, $d2) = vt_send($fid, 'mob1', '+989121234567');
vt('set-up: the second code of the day is refused (429 efb_verify_limit, kind day)', array($st, $st2, $d2['code'], $d2['data']['limit'] ?? null), array(200, 429, 'efb_verify_limit', 'day'));
list($st3, $e) = vt_check($fid, 'mob1', $d['challenge_id'], $code);
vt('the daily limit: the code already sent (still in its lifetime) verifies', array($status($d['challenge_id']) === 'verified' || $st3 === 200, $st3), array(true, 200));

/* 3. the session's daily cap (sid_sends) */
vt_env();
$fid = vt_form(array(vt_email('eml1', 'otp')));
V::save_settings(array('limits' => array('sid_sends' => 1)));
list($st, $d) = vt_send($fid, 'eml1', 'a@example.com');
$code = vt_last_code();
V::$now += 120;
list($st2, $d2) = vt_send($fid, 'eml1', 'a@example.com');
vt('set-up: the session\'s second code is refused (429 efb_verify_limit)', array($st, $st2, $d2['code']), array(200, 429, 'efb_verify_limit'));
list($st3, $e) = vt_check($fid, 'eml1', $d['challenge_id'], $code);
vt('the session cap: the code already sent still verifies', $st3, 200);

/* 4. control: a resend that WAS made replaces the earlier code (the page does not keep it then) */
vt_env();
$fid = vt_form(array(vt_mobile('mob1')));
vt_provider();
list($st, $d) = vt_send($fid, 'mob1', '+989121234567');
V::$now += 61;
$GLOBALS['vt_sms_fail'] = 1;
list($st2, $d2) = vt_send($fid, 'mob1', '+989121234567');
unset($GLOBALS['vt_sms_fail']);
vt('control: a resend whose delivery failed (502 efb_verify_provider) had already replaced the earlier code', array($st2, $d2['code'], $status($d['challenge_id'])), array(502, 'efb_verify_provider', 'superseded'));

vt_done();
