<?php
/**
 * QA round 6 G1-3: a "once per e-mail" code is checked when it is applied, with the payer e-mail the page already
 * has, instead of only at payment time.
 *  - payments/coupon {form_id, code, email}: an address that already used the code gets coupon_email_used with the
 *    existing sentence; another address gets the code; no address yet: the code is accepted with the existing note
 *    "Please enter your e-mail address to use this code." and per_email true (the page re-checks when the e-mail
 *    changes); a malformed address counts as none;
 *  - the rate limit (10 a minute) is kept, so the route cannot be used to probe many addresses;
 *  - payments/create still checks the code again (the authority);
 *  - the page sends the payer e-mail with the code, and re-checks an applied code when the e-mail field changes.
 *
 * Run: php tests/test-pay-coupon-email.php
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
require __DIR__ . '/pay-test-db.php';
$db = efb_pay_env();
use Emsfb\Payments\Coupons;
use Emsfb\Payments\Service;
use Emsfb\Payments\Store;
use Emsfb\Payments\Mock_Provider;
$t = 'efb_pay_t';
$GLOBALS['opts']['emsfb_pro'] = 1;
Coupons::register();
if (!function_exists('get_efbFunction')) {
	class EfbCpeFn { public function is_efb_pro($x) { return 1; } public function send_email_state_new() { return true; } }
	function get_efbFunction() { return new EfbCpeFn(); }
}
$form = efb_pay_form();
$form[0]['pay_coupon'] = '1';
$fid = $db->add_form($form, 'payment');
Coupons::save(array('code' => 'ONEPER', 'percent' => '10', 'active' => '1', 'per_email' => '1'));
Coupons::save(array('code' => 'SAVE10', 'percent' => '10', 'active' => '1'));

// One paid payment of used@example.test with ONEPER.
$rows = array(array('id_' => 'em', 'type' => 'email', 'value' => 'used@example.test'), array('id_' => 'rad', 'id_ob' => 'ro1', 'type' => 'payRadio', 'value' => 'Adult'), array('type' => 'w_link', 'value' => 'https://site.example/p/', 'amount' => -1));
$r = Service::create(array('form_id' => $fid, 'form' => $form, 'rows' => $rows, 'field_id' => 'pf', 'attempt_key' => '11111111-1111-4111-8111-111111111111', 'method' => 'ideal', 'coupon_code' => 'ONEPER',
	'expected_minor' => null, 'page_url' => 'https://site.example/p/', 'locale' => 'en_US', 'ip' => '203.0.113.9', 'payer_email' => 'used@example.test',
	'store_entry' => function ($rows) use ($db, $fid) { $id = $db->add_entry($fid, $rows, gmdate('Y-m-d H:i:s'), array('read_' => 2, 'track' => 'TRK1')); return array('track' => 'TRK1', 'msg_id' => $id); }));
$p = Store::find_by_uid($r['pay']['uid']);
Mock_Provider::set_status($p['gateway_ref'], 'paid'); Service::refresh($p, 'cron');
$t('set-up: the first payment with ONEPER is paid', Store::get($p['id'])['status'], 'paid');

$req = function ($body) { $GLOBALS['efb_transients'] = array(); $r = new WP_REST_Request('POST'); $r->set_body(json_encode($body)); return Coupons::rest($r); };
$a = $req(array('form_id' => $fid, 'code' => 'ONEPER', 'email' => 'Used@Example.test'))->get_data();
$t('the address that used it: coupon_email_used with the existing sentence, at Apply', array($a['ok'], $a['code'] ?? '', $a['m'] ?? ''), array(false, 'coupon_email_used', 'This code has already been used with your e-mail address.'));
$b = $req(array('form_id' => $fid, 'code' => 'ONEPER', 'email' => 'new@example.test'))->get_data();
$t('another address: the code applies, no note, per_email true', array($b['ok'], isset($b['note']), $b['per_email'] ?? null, $b['coupon']['pct'] ?? null), array(true, false, true, 1000));
$c = $req(array('form_id' => $fid, 'code' => 'ONEPER'))->get_data();
$t('no address yet: the code applies with the note that it is checked against the e-mail', array($c['ok'], $c['note'] ?? '', $c['per_email'] ?? null), array(true, 'Please enter your e-mail address to use this code.', true));
$d = $req(array('form_id' => $fid, 'code' => 'ONEPER', 'email' => 'not an address'))->get_data();
$t('a malformed address counts as none (note, not a refusal)', array($d['ok'], isset($d['note'])), array(true, true));
$e = $req(array('form_id' => $fid, 'code' => 'SAVE10', 'email' => 'used@example.test'))->get_data();
$t('a code without the rule: no note, per_email false', array($e['ok'], isset($e['note']), $e['per_email'] ?? null), array(true, false, false));
$GLOBALS['efb_transients'] = array();
$last = null;
for ($i = 0; $i < 12; $i++) { $rq = new WP_REST_Request('POST'); $rq->set_body(json_encode(array('form_id' => $fid, 'code' => 'ONEPER', 'email' => 'probe' . $i . '@example.test'))); $last = Coupons::rest($rq); }
$t('the rate limit is kept (10 a minute): probing many addresses gets 429', $last->get_status(), 429);

$rt = (string) file_get_contents(__DIR__ . '/../public/assets/js/payment-runtime-efb.js');
$t('the page sends the payer e-mail with the code', (bool) preg_match("/post\\('coupon', \\{ form_id: [^}]*email: payerEmail\\(el\\)/", $rt), true);
$t('the page re-checks an applied code when the e-mail changes', strpos($rt, 'per_email') !== false && strpos($rt, "addEventListener('change', recheck)") !== false, true);
echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
