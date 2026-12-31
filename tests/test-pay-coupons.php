<?php
/**
 * PAY00 phase 2 §8.7 (coupons) and §12.2 (receipt), on the SQLite test db with the mock gateway:
 *  - admin input sanitized (code, percent, amounts per currency, dates, limits, forms); a taken code refused;
 *  - check(): off on the form / below Pro, unknown = inactive = other form (one answer), not started, expired,
 *    used up, currency, minimum, per e-mail;
 *  - create: priced with the code, one use held before the row exists, the row and the entry carry the code and
 *    the breakdown; paid → used + 1 once (duplicate webhooks), held - 1; failed start → released; refunded → given
 *    back; a code with one use left cannot be taken twice (race: the atomic hold);
 *  - Try again: the hold moves to the new attempt;
 *  - payments/coupon: the summary's coupon, the same answer for unknown and not-for-this-form, rate limited;
 *  - receipt: once per payment, to the confirmation recipient, tags filled, amounts table, signed RTL page.
 *
 * Run: php tests/test-pay-coupons.php
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
require __DIR__ . '/pay-test-db.php';
$db = efb_pay_env();
use Emsfb\Payments\Coupons;
use Emsfb\Payments\Receipt;
use Emsfb\Payments\Service;
use Emsfb\Payments\Store;
use Emsfb\Payments\Pricing;
use Emsfb\Payments\Mock_Provider;
$t = 'efb_pay_t';
$GLOBALS['opts']['emsfb_pro'] = 1; // Pro (coupons)
Coupons::register();
Receipt::register();
if (!function_exists('get_efbFunction')) {
	class EfbCpnFn { public function is_efb_pro($x) { return 1; } public function send_email_state_new($to, $sub, $cont, $pro, $state, $link, $st) { $GLOBALS['efb_sent'][] = compact('to', 'sub', 'cont', 'state'); return true; } }
	function get_efbFunction() { return new EfbCpnFn(); }
}
$GLOBALS['opts']['date_format'] = 'Y-m-d';
$GLOBALS['opts']['time_format'] = 'H:i';
if (!function_exists('wp_strip_all_tags')) { function wp_strip_all_tags($s) { return strip_tags((string) $s); } }

function cp_form($extra = array()) {
	$f = efb_pay_form();
	$f[0] = array_merge($f[0], array('pay_coupon' => '1', 'pay_receipt' => '1'), $extra);
	return $f;
}
function cp_create($db, $code, $form = null, $email = 'payer@example.test', $form_id = null) {
	$form = $form ?: cp_form();
	$fid = $form_id ?: $db->add_form($form, 'payment');
	$rows = array(array('id_' => 'em', 'type' => 'email', 'value' => $email), array('id_' => 'rad', 'id_ob' => 'ro1', 'type' => 'payRadio', 'value' => 'Adult'), array('type' => 'w_link', 'value' => 'https://site.example/p/', 'amount' => -1));
	$attempt = sprintf('%08x-%04x-4%03x-8%03x-%012x', mt_rand(), mt_rand(0, 65535), mt_rand(0, 4095), mt_rand(0, 4095), mt_rand());
	return Service::create(array('form_id' => $fid, 'form' => $form, 'rows' => $rows, 'field_id' => 'pf', 'attempt_key' => $attempt, 'method' => 'ideal', 'coupon_code' => $code,
		'expected_minor' => null, 'page_url' => 'https://site.example/p/', 'locale' => 'en_US', 'ip' => '203.0.113.9', 'payer_email' => $email,
		'store_entry' => function ($rows) use ($db, $fid) {
			$id = $db->add_entry($fid, $rows, gmdate('Y-m-d H:i:s'), array('read_' => 2, 'track' => 'TRK' . mt_rand(10000, 99999)));
			return array('track' => $db->get_var('SELECT track FROM wp_emsfb_msg_ WHERE msg_id = ' . (int) $id), 'msg_id' => $id);
		}));
}
function cp_c($code) { return Coupons::find($code); }
function cp_pay($p) { Mock_Provider::set_status($p['gateway_ref'], 'paid'); Service::refresh($p, 'cron'); return Store::get($p['id']); }

/* ---- admin input ---------------------------------------------------------- */
$s = Coupons::sanitize(array('code' => ' spring-۱۰ ', 'kind' => 'percent', 'percent' => '12.5', 'starts' => '2026-01-01', 'ends' => '2026-12-31', 'max_uses' => '5', 'per_email' => '1', 'forms' => '3, 3,x,7', 'active' => '1', 'note' => "<b>Spring</b>\nsale"));
$t('sanitize: code upper case with Latin digits, 12.5% = 1250, forms list, note as plain text', array($s['code'], $s['value'], $s['forms'], $s['note'], $s['max_uses'], $s['per_email']), array('SPRING-10', 1250, '3,7', 'b Spring /b sale', 5, 1));
$t('sanitize: a percent over 100, a bad code, a bad date, ends before starts are refused', array(Coupons::sanitize(array('code' => 'A', 'percent' => '100.01'))['error'] ?? '', Coupons::sanitize(array('code' => 'a b'))['error'] ?? '', Coupons::sanitize(array('code' => 'A', 'percent' => '5', 'ends' => '2026-02-30'))['error'] ?? '', Coupons::sanitize(array('code' => 'A', 'percent' => '5', 'starts' => '2026-03-01', 'ends' => '2026-02-01'))['error'] ?? ''), array('percent', 'code', 'ends', 'ends'));
$f = Coupons::sanitize(array('code' => 'TEN', 'kind' => 'fixed', 'amounts' => array('eur' => '10', 'JPY' => '1500', 'KWD' => '3.5', 'USD' => '')));
$t('sanitize: fixed amounts per currency in minor units (an empty box is none)', json_decode($f['amounts'], true), array('EUR' => 1000, 'JPY' => 1500, 'KWD' => 3500));
$t('sanitize: a bad currency or a negative amount is said, not dropped', array(Coupons::sanitize(array('code' => 'TEN', 'kind' => 'fixed', 'amounts' => array('EUR' => '10', 'XX' => '4'))), Coupons::sanitize(array('code' => 'TEN', 'kind' => 'fixed', 'amounts' => array('EUR' => '10', 'USD' => '-1')))), array(array('error' => 'amount', 'at' => 'amounts:'), array('error' => 'amount', 'at' => 'amounts:USD')));
$t('save: a new coupon, then the same code again is "exists"', array(Coupons::save(array('code' => 'SAVE10', 'percent' => '10', 'active' => '1'))['ok'], Coupons::save(array('code' => 'save10', 'percent' => '5', 'active' => '1'))['error']), array(true, 'exists'));
Coupons::save(array('code' => 'FIVEOFF', 'kind' => 'fixed', 'amounts' => array('EUR' => '5'), 'active' => '1'));
Coupons::save(array('code' => 'OFF', 'percent' => '10', 'active' => '0'));
Coupons::save(array('code' => 'OLD', 'percent' => '10', 'active' => '1', 'ends' => '2020-01-01'));
Coupons::save(array('code' => 'LATER', 'percent' => '10', 'active' => '1', 'starts' => '2099-01-01'));
Coupons::save(array('code' => 'YEN', 'kind' => 'fixed', 'amounts' => array('JPY' => '500'), 'active' => '1'));
Coupons::save(array('code' => 'MIN50', 'percent' => '10', 'active' => '1', 'min_amounts' => array('EUR' => '50')));
Coupons::save(array('code' => 'ONCE', 'percent' => '10', 'active' => '1', 'max_uses' => '1'));
Coupons::save(array('code' => 'ONEPER', 'percent' => '10', 'active' => '1', 'per_email' => '1'));
Coupons::save(array('code' => 'FORM99', 'percent' => '10', 'active' => '1', 'forms' => '99'));
Coupons::save(array('code' => 'ALL', 'percent' => '100', 'active' => '1'));

/* ---- check ---------------------------------------------------------------- */
$form = cp_form();
$chk = function ($code, $form = null, $fid = 1, $email = '') { $c = Coupons::check($code, $form ?: cp_form(), $fid, $email); return $c['ok'] ? 'ok' : $c['error']; };
$t('check: unknown, switched off and "another form" give one answer (coupon_invalid)', array($chk('NOPE'), $chk('OFF'), $chk('FORM99')), array('coupon_invalid', 'coupon_invalid', 'coupon_invalid'));
$t('check: expired, not started, other currency', array($chk('OLD'), $chk('LATER'), $chk('YEN')), array('coupon_expired', 'coupon_not_started', 'coupon_currency'));
$t('check: the form switch off → coupon_off; and below Pro (Free Plus) → coupon_off', array($chk('SAVE10', cp_form(array('pay_coupon' => ''))), (function () use ($chk) { $GLOBALS['opts']['emsfb_pro'] = 3; $r = $chk('SAVE10'); $GLOBALS['opts']['emsfb_pro'] = 1; return $r; })()), array('coupon_off', 'coupon_off'));
$ok = Coupons::check('save10', cp_form(), 1);
$t('check: a valid code gives what Pricing needs (lower case typed)', array($ok['coupon']['code'], $ok['coupon']['kind'], $ok['coupon']['pct']), array('SAVE10', 'percent', 1000));

/* ---- create: price, hold, use --------------------------------------------- */
$r = cp_create($db, 'SAVE10');
$p = Store::find_by_uid($r['pay']['uid']);
$q = json_decode($p['quote'], true);
$t('create: 25 + 2 fixed = 27.00 less 10% = 24.30 charged, the row keeps the code', array($r['pay']['total_minor'], $q['discount_minor'], $p['coupon_code']), array(2430, 270, 'SAVE10'));
$t('create: one use held, none counted yet', array(cp_c('SAVE10')['held'], cp_c('SAVE10')['used']), array(1, 0));
$entry = $db->row('wp_emsfb_msg_', 'msg_id = ' . (int) $p['msg_id']);
$pr = null; foreach (Service::decode_content($entry['content']) as $x) if (($x['type'] ?? '') === 'payment') $pr = $x;
$t('create: the entry\'s payment row has the subtotal, code and discount', array($pr['pay_subtotal'] ?? '', $pr['pay_coupon'] ?? '', $pr['pay_discount'] ?? '', $pr['paymentAmount']), array('27.00', 'SAVE10', '2.70', '24.30'));
$p = cp_pay($p);
$t('paid: used 1, held 0', array($p['status'], cp_c('SAVE10')['used'], cp_c('SAVE10')['held']), array('paid', 1, 0));
do_action('efb_payment_status_changed', $p, 'pending', 'paid', 'webhook');
$t('paid again (duplicate delivery): still used 1, held 0', array(cp_c('SAVE10')['used'], cp_c('SAVE10')['held']), array(1, 0));
Service::record_external_refund($p, 2430, 'test', 1);
$t('refunded: the use is given back (used 0)', array(Store::get($p['id'])['status'], cp_c('SAVE10')['used'], cp_c('SAVE10')['held']), array('refunded', 0, 0));

/* ---- fixed, minimum, covers all ------------------------------------------- */
$r = cp_create($db, 'FIVEOFF');
$t('fixed 5.00 off 27.00 = 22.00', $r['pay']['total_minor'], 2200);
$r = cp_create($db, 'MIN50');
$t('below the code\'s minimum: refused with the amount in the message', array($r['code'], strpos($r['m'], '50') !== false), array('coupon_min_total', true));
$r = cp_create($db, 'ALL');
$t('100% off: coupon_covers_all (nothing a gateway can charge), no use held', array($r['code'], cp_c('ALL')['held']), array('coupon_covers_all', 0));

/* ---- race: one use left --------------------------------------------------- */
$r1 = cp_create($db, 'ONCE');
$r2 = cp_create($db, 'ONCE', null, 'other@example.test');
$t('max 1 use: the first takes the hold, the second is refused (used + held = limit)', array($r1['success'], $r2['code'] ?? '', cp_c('ONCE')['held']), array(true, 'coupon_used_up', 1));
global $wpdb;
$n = $wpdb->query("UPDATE wp_emsfb_coupon_ SET held = 0 WHERE code = 'ONCE'");
$t('the atomic hold itself: with used + held at the limit the UPDATE changes no row', array(Coupons::hold(cp_c('ONCE')['id']), Coupons::hold(cp_c('ONCE')['id'])), array(true, false));
$wpdb->query("UPDATE wp_emsfb_coupon_ SET held = 1 WHERE code = 'ONCE'");

/* ---- per e-mail ----------------------------------------------------------- */
$a = cp_create($db, 'ONEPER', null, 'Same@Example.test');
$b = cp_create($db, 'ONEPER', null, 'same@example.test');
$t('per e-mail 1: a second payment of the same address (any case) is refused', array($a['success'], $b['code'] ?? ''), array(true, 'coupon_email_used'));

/* ---- failure at start: released ------------------------------------------- */
update_option('efb_mock_provider_down', 1);
$before = cp_c('SAVE10')['held'];
$r = cp_create($db, 'SAVE10');
update_option('efb_mock_provider_down', 0);
$t('the provider refused the start: the payment failed and its hold is released', array($r['success'], cp_c('SAVE10')['held']), array(false, $before));

/* ---- expiry / cancel / Try again ------------------------------------------ */
$r = cp_create($db, 'SAVE10');
$p = Store::find_by_uid($r['pay']['uid']);
$t('hold before Try again', cp_c('SAVE10')['held'], $before + 1);
$re = Service::retry(array('uid' => $p['uid'], 'sig' => Service::sign($p['uid'], $p['gateway']), 'attempt_key' => '11111111-2222-4333-8444-555555555555', 'method' => 'ideal', 'locale' => 'en_US'));
$p2 = Store::find_by_uid($re['pay']['uid']);
$t('Try again: the new attempt keeps the code and amount; the old one is canceled; still one hold', array($p2['coupon_code'], (int) $p2['amount_minor'], Store::get($p['id'])['status'], cp_c('SAVE10')['held']), array('SAVE10', 2430, 'canceled', $before + 1));
Mock_Provider::set_status($p2['gateway_ref'], 'expired'); Service::refresh($p2, 'cron');
$t('the new attempt expires: the hold is released', cp_c('SAVE10')['held'], $before);
$re2 = Service::retry(array('uid' => $p2['uid'], 'sig' => Service::sign($p2['uid'], $p2['gateway']), 'attempt_key' => '11111111-2222-4333-8444-555555555556', 'method' => 'ideal', 'locale' => 'en_US'));
$t('Try again after it expired: a new hold is taken', array($re2['success'], cp_c('SAVE10')['held']), array(true, $before + 1));
$p3 = Store::find_by_uid($re2['pay']['uid']);
// Another request starts one while this one is on its way (it slept for longer than the entry's lock is good for).
$sleeps = null;
add_filter('efb_payment_retry_gate', function ($g) use (&$sleeps) { if ($sleeps) { $f = $sleeps; $sleeps = null; if (class_exists('Emsfb\Rate_Limit')) { Emsfb\Rate_Limit::$now = time() + 121; } $f(); if (class_exists('Emsfb\Rate_Limit')) Emsfb\Rate_Limit::$now = null; } return $g; });
$one = $p3; $n = 0;
foreach (array('still open', 'failed') as $how) {
	$again = function () use (&$one, &$n) { return Service::retry(array('uid' => $one['uid'], 'sig' => Service::sign($one['uid'], $one['gateway']), 'attempt_key' => sprintf('11111111-2222-4333-8444-6666666666%02d', ++$n), 'method' => 'ideal', 'locale' => 'en_US')); };
	if ($how === 'failed') { Mock_Provider::set_status($one['gateway_ref'], 'failed'); Service::refresh($one, 'cron'); }
	$new = null; $sleeps = function () use ($again, &$new) { $new = $again(); };
	$r = $again();
	$t("two starts, the earlier payment $how: the one that comes late starts nothing, one hold is left", array($new['success'], $r['success'], $r['code'] ?? '', cp_c('SAVE10')['held']), array(true, false, 'pay_wait', $before + 1));
	$one = Store::find_by_uid($new['pay']['uid']);
}
$p3 = $one;
$wpdb->query("UPDATE wp_emsfb_coupon_ SET max_uses = 1, used = 1, held = 0 WHERE code = 'SAVE10'");
Mock_Provider::set_status($p3['gateway_ref'], 'failed'); Service::refresh($p3, 'cron');
$re3 = Service::retry(array('uid' => $p3['uid'], 'sig' => Service::sign($p3['uid'], $p3['gateway']), 'attempt_key' => '11111111-2222-4333-8444-555555555557', 'method' => 'ideal', 'locale' => 'en_US'));
$t('Try again when the code ran out meanwhile: refused (coupon_used_up), nothing held', array($re3['code'] ?? '', cp_c('SAVE10')['held']), array('coupon_used_up', 0));
$wpdb->query("UPDATE wp_emsfb_coupon_ SET max_uses = 0, used = 0, held = 0 WHERE code = 'SAVE10'");

/* ---- quote (review page) and the REST route -------------------------------- */
$fid = $db->add_form(cp_form(), 'payment');
$qq = Service::quote(array('form_id' => $fid, 'form' => cp_form(), 'rows' => array(array('id_' => 'rad', 'id_ob' => 'ro1', 'type' => 'payRadio', 'value' => 'Adult')), 'field_id' => 'pf', 'coupon_code' => 'save10', 'locale' => 'en_US'));
$t('quote: the breakdown with the code', array($qq['quote']['subtotal_minor'], $qq['quote']['discount_minor'], $qq['quote']['total_minor']), array(2700, 270, 2430));
Service::$request_coupon = 'SAVE10';
$qq = Service::quote(array('form_id' => $fid, 'form' => cp_form(), 'rows' => array(array('id_' => 'rad', 'id_ob' => 'ro1', 'type' => 'payRadio', 'value' => 'Adult')), 'field_id' => 'pf', 'locale' => 'en_US'));
Service::$request_coupon = '';
$t('quote: the code read from the request\'s pay object (Frontend::pay_extras)', $qq['quote']['total_minor'], 2430);
$req = function ($body) { $r = new WP_REST_Request('POST'); $r->set_body(json_encode($body)); return Coupons::rest($r); };
$a = $req(array('form_id' => $fid, 'code' => 'SAVE10'))->get_data();
$b = $req(array('form_id' => $fid, 'code' => 'NOPE'))->get_data();
$c = $req(array('form_id' => $fid, 'code' => 'FORM99'))->get_data();
$t('payments/coupon: what the code gives (no id), unknown and other-form give the same text', array($a['ok'], isset($a['coupon']['id']), $a['coupon']['pct'], $b['code'], $b['m'] === $c['m'] && $b['code'] === $c['code']), array(true, false, 1000, 'coupon_invalid', true));
$e = $req(array('form_id' => $fid, 'code' => 'OLD'))->get_data();
$t('payments/coupon: "This code has expired."', $e['m'], 'This code has expired.');
for ($i = 0; $i < 12; $i++) $last = $req(array('form_id' => $fid, 'code' => 'X' . $i));
$t('payments/coupon: rate limited per visitor (429)', $last->get_status(), 429);

/* ---- receipt -------------------------------------------------------------- */
$GLOBALS['efb_sent'] = array();
$form = cp_form(array('pay_receipt_sub' => 'Receipt {payment_id}', 'pay_receipt_msg' => "Hello,\npaid {payment_amount} with {coupon}.\n\n{payment_items}"));
$fid = $db->add_form($form, 'payment');
$r = cp_create($db, 'FIVEOFF', $form, 'buyer@example.test', $fid);
$p = Store::find_by_uid($r['pay']['uid']);
$entry_rows = Service::decode_content($db->row('wp_emsfb_msg_', 'msg_id = ' . (int) $p['msg_id'])['content']);
$p = cp_pay($p);
Receipt::on_paid($p, array('rows' => $entry_rows, 'form' => $form));
Receipt::on_paid($p, array('rows' => $entry_rows, 'form' => $form));
$m = $GLOBALS['efb_sent'];
$t('receipt: one e-mail per payment, to the confirmation recipient, state payReceipt', array(count($m), $m[0]['to'] ?? '', $m[0]['state'] ?? '', $m[0]['sub'] ?? ''), array(1, 'buyer@example.test', 'payReceipt', 'Receipt ' . $p['uid']));
$t('receipt: tags filled, the items table in place, the receipt link', array(strpos($m[0]['cont'], 'paid €22.00 with FIVEOFF') !== false || strpos($m[0]['cont'], 'paid 22.00 EUR with FIVEOFF') !== false, strpos($m[0]['cont'], 'Discount (FIVEOFF)') !== false, strpos($m[0]['cont'], 'payments/receipt') !== false, substr_count($m[0]['cont'], '<table')), array(true, true, true, 1));
$st = Service::status_answer($p, 'status');
$t('thank-you: the status answer links the printable receipt', strpos($st['receipt'] ?? '', 'payments/receipt?p=' . $p['uid'] . '&s=' . Receipt::sig($p)) !== false, true);
$out = null;
Receipt::$emit = function ($html, $code) use (&$out) { $out = array($html, $code); return $out; };
$rq = new WP_REST_Request('GET'); $rq->set_param('p', $p['uid']); $rq->set_param('s', Receipt::sig($p));
Receipt::rest($rq);
$t('page: 200, the amounts and the code, noindex', array($out[1], strpos($out[0], 'FIVEOFF') !== false, strpos($out[0], 'noindex') !== false, strpos($out[0], 'dir="ltr"') !== false), array(200, true, true, true));
$rq->set_param('s', Service::sign($p['uid'], $p['gateway']));
Receipt::rest($rq);
$t('page: the return-page signature is not a receipt signature (404, no amounts)', array($out[1], strpos($out[0], 'FIVEOFF')), array(404, false));
$wpdb->query("UPDATE wp_emsfb_pmt_ SET locale = 'fa_IR' WHERE id = " . (int) $p['id']);
$rq->set_param('s', Receipt::sig($p));
Receipt::rest($rq);
$t('page: a payment made in Persian is right to left', array($out[1], strpos($out[0], 'dir="rtl"') !== false, strpos($out[0], 'lang="fa-IR"') !== false), array(200, true, true));
$off = cp_form(array('pay_receipt' => ''));
$GLOBALS['efb_sent'] = array();
$t('receipt off on the form: no e-mail, no link', array(Receipt::on_paid(array_merge($p, array('id' => $p['id'] + 1000)), array('rows' => $entry_rows, 'form' => $off)), count($GLOBALS['efb_sent'])), array(false, 0));

// BUGS-FOUND 214 with coupons: a gateway that counts IDR without decimals gets the coupon in its own units.
add_filter('efb_currency_exponent', function ($e, $iso = '', $gw = '') { return $iso === 'IDR' && $gw === 'xidr' ? 0 : $e; });
$q0 = array('currency' => 'IDR', 'subtotal_minor' => 150000, 'items' => array());
$fx = array('code' => 'IDR', 'kind' => 'fixed', 'amount_minor' => 1050, 'min_minor' => 10000000);
$a = Pricing::adjust($q0, array(), $fx, 'xidr');
$b = Pricing::adjust(array('currency' => 'IDR', 'subtotal_minor' => 15000000, 'items' => array()), array(), $fx, '');
$t('coupon amounts follow the gateway\'s exponent (IDR 10.50 → 11 units, minimum 100000.00 → 100000 units)', array($a['discount_minor'] ?? $a, $a['total_minor'] ?? null, $b['discount_minor'], $b['total_minor']), array(11, 149989, 1050, 14998950));

// The entries export: the payment row's parts as columns.
if (!class_exists('\Emsfb\Entries')) {
	if (!function_exists('esc_html__')) { function esc_html__($s) { return $s; } }
	require_once __DIR__ . '/../includes/admin/class-Emsfb-entries.php';
}
$prow = array('type' => 'payment', 'id_' => 'payment', 'paymentAmount' => '22.00', 'paymentcurrency' => 'eur', 'pay_coupon' => 'FIVEOFF', 'pay_discount' => '5.00', 'pay_tax' => '2.70', 'pay_fee' => '0.50');
$e = array('read_' => 0);
$cells = array();
foreach (array('_coupon', '_discount', '_tax', '_fee', '_pay') as $k) $cells[] = \Emsfb\Entries::export_cell(array('', 'meta', $k, null), array($prow), $e, array());
$t('entries export: discount code, discount, tax and fee columns', $cells, array('FIVEOFF', '5.00', '2.70', '0.50', '22.00 EUR'));

// Payments → Discount codes (the posted form) and the payments CSV (§25.5).
foreach (array('admin_url' => 'return "http://x.test/wp-admin/" . $a;', 'wp_unslash' => 'return $a;', 'absint' => 'return abs((int) $a);', 'get_user_locale' => 'return "en_US";') as $fn => $body) {
	if (!function_exists($fn)) eval("function {$fn}(\$a = '') { {$body} }");
}
if (!function_exists('is_admin')) { function is_admin() { return false; } }
if (!class_exists('\Emsfb\Privacy')) require_once __DIR__ . '/../includes/class-Emsfb-privacy.php';
require_once __DIR__ . '/../includes/payments/class-Emsfb-payment-admin.php';
require_once __DIR__ . '/../includes/payments/class-Emsfb-payment-admin-extra.php';
$in = \Emsfb\Payments\Admin_Coupons::input(array('code' => ' spring-5 ', 'kind' => 'fixed', 'amounts_cur' => array('EUR', '', 'usd', 'EUR'), 'amounts_val' => array('5', '', '6.5', '5'), 'min_amounts_cur' => array(''), 'min_amounts_val' => array(''), 'forms' => array('3', 'x', '4'), 'active' => '1', 'max_uses' => '10'));
$t('coupon screen: the posted rows become {currency: amount} (an empty row and the same one twice left out), forms as ids', array($in['amounts'], $in['forms'], $in['active'], $in['kind']), array(array('EUR' => '5', 'USD' => '6.5'), '3,0,4', 1, 'fixed'));
$t('coupon screen: an amount without a currency, or a second amount in the same one, is asked for', array(\Emsfb\Payments\Admin_Coupons::input(array('min_amounts_cur' => array(''), 'min_amounts_val' => array('50')))['min_amounts'], \Emsfb\Payments\Admin_Coupons::input(array('min_amounts_cur' => array('EUR', 'EUR'), 'min_amounts_val' => array('5', '7')))['min_amounts']), array(array('' => '50'), array('EUR' => '5', '' => '7')));
$sv = Coupons::save($in);
$c = Coupons::find('SPRING-5');
$t('coupon screen: saved through Coupons::save(): upper case, both currencies, forms 3 and 4', array($sv['ok'], $c['amounts'], $c['forms'], $c['max_uses']), array(true, array('EUR' => 500, 'USD' => 650), '3,4', 10));
$t('coupon screen: a refused save names the reason', array(Coupons::save(array_merge($in, array('code' => 'a b')))['error'], \Emsfb\Payments\Admin_Coupons::error_text('exists') !== \Emsfb\Payments\Admin_Coupons::error_text('code')), array('code', true));
$pp = Store::get($p['id']);
$cells = \Emsfb\Payments\Export::cells($pp, array((int) $pp['form_id'] => 'Shop'));
$t('CSV: one payment: form name, status, amount and currency, code, discount, tax, fee, payer, link', array($cells[1], $cells[5], $cells[6], $cells[8], $cells[9], $cells[12], strpos($cells[15], 'page=Emsfb_payments&payment=' . $pp['id']) !== false, count($cells), count(\Emsfb\Payments\Export::header()), $cells[16]), array('Shop (#' . $pp['form_id'] . ')', '22.00', 'EUR', 'FIVEOFF', '5.00', 'buyer@example.test', true, 19, 19, 'one_time'));
$pp['payer_email'] = '=HYPERLINK("http://evil.test")';
$line = \Emsfb\Entries::csv_line(\Emsfb\Payments\Export::cells($pp));
$t('CSV: a payer text that starts a formula is written as text (leading apostrophe), quoted', strpos($line, '"\'=HYPERLINK(""http://evil.test"")"') !== false, true);

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
