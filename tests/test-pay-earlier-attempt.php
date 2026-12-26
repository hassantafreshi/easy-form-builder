<?php
/**
 * One form fill, one payment: before another attempt starts ("Try again", a new QR code, the form sent again) the
 * provider is asked what became of the earlier one.
 *  1 it was paid, or its money is under way: that result comes back, no new attempt;
 *  2 open and closed by the provider: a new attempt; open and it cannot be closed, or no answer: "wait", and only
 *    the visitor's second, deliberate step (sure) starts another one, the old one stays open and is still taken;
 *  3 payments/retry {close: 1}: "I have not paid, start again" without starting a payment yet;
 *  4 the form sent again (payments/create with pay.prev);
 *  5 back through the provider's cancel link: "left before paying" only when the provider has just said so;
 *  6 a return to an attempt that was closed here asks the provider too; an entry paid by another attempt says paid;
 *  7 a payment of another amount never reads "not charged".
 *
 * Run: php tests/test-pay-earlier-attempt.php
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
require __DIR__ . '/pay-test-db.php';
$db = efb_pay_env();
use Emsfb\Payments\Service;
use Emsfb\Payments\Store;
use Emsfb\Payments\Mock_Provider;
$t = 'efb_pay_t';
$n = 0;
function ea_new($db) { $r = efb_pay_create($db); return Store::find_by_uid($r['pay']['uid']); }
function ea_key() { global $n; return sprintf('55555555-3333-4444-8555-%012d', ++$n); }
function ea_ref($p) { return array('uid' => $p['uid'], 'sig' => Service::sign($p['uid'], 'efbmock')); }
function ea_retry($p, $more = array()) { return Service::retry(ea_ref($p) + array('attempt_key' => ea_key()) + $more); }
function ea_post($body) { $GLOBALS['efb_transients'] = array(); $r = new WP_REST_Request('POST'); $r->set_body(json_encode($body)); return Service::handle_retry($r)->data['data']; }
function ea_close($p, $sure = 0) { return ea_post(ea_ref($p) + array('close' => 1, 'sure' => $sure)); }
function ea_return($p, $c = '') { $r = new WP_REST_Request('GET'); foreach (array('p' => $p['uid'], 's' => Service::sign($p['uid'], 'efbmock'), 'gateway' => 'efbmock') + ($c ? array('c' => '1') : array()) as $k => $v) $r->set_param($k, $v); $h = Service::handle_return($r); return is_array($h->headers) && isset($h->headers['Location']) ? $h->headers['Location'] : ''; }
function ea_status($p) { return Service::status_answer(Store::get($p['id']), 'status'); }
function ea_st($p) { return Store::get($p['id'])['status']; }
$down = function ($on) { update_option('efb_mock_provider_down', $on); };
$stuck = function ($on) { update_option('efb_mock_no_cancel', $on); };

/* ---- 1. paid or under way ---- */
$p = ea_new($db);
Service::refresh($p, 'status'); // the stored answer is fresh and says open
Mock_Provider::set_status($p['gateway_ref'], 'paid');
$r = ea_retry($p);
$t('1: paid in the meantime: Try again brings the result, no second payment', array(!empty($r['success']), $r['code'] ?? '', $r['state']['state'] ?? '', Store::count_by_msg($p['msg_id'])), array(false, 'pay_paid', 'paid', 1));
$t('1: ...the entry is complete', array(ea_st($p), !empty(Store::get($p['id'])['finalized_at'])), array('paid', true));
$r = ea_retry($p, array('sure' => 1));
$t('1: ...asked again, also with "sure": the same result', array($r['code'], $r['state']['state']), array('pay_paid', 'paid'));
foreach (array('processing', 'authorized') as $how) {
	$p = ea_new($db);
	Mock_Provider::set_status($p['gateway_ref'], $how);
	$r = ea_retry($p); $r2 = ea_retry($p, array('sure' => 1));
	$t("1: $how at the provider: wait, no way to start another one", array($r['code'], !empty($r['sure']), $r2['code'], !empty($r2['sure']), Store::count_by_msg($p['msg_id']), in_array(ea_st($p), array('pending', 'authorized'), true)), array('pay_wait', false, 'pay_wait', false, 1, true));
	$t("1: $how: the words never say \"not charged\"", array($r['m'] !== '', (bool) preg_match('/not (been )?charged|try again/i', $r['m'])), array(true, false));
}

/* ---- 2. open ---- */
$p = ea_new($db);
$r = ea_retry($p);
$t('2: open and closed by the provider: a new attempt at once', array($r['success'], ea_st($p), Mock_Provider::all()[$p['gateway_ref']]['status']), array(true, 'canceled', 'canceled'));
$stuck(1);
$p = ea_new($db);
$r = ea_retry($p);
$t('2: open and it cannot be closed: wait, the second step is offered, nothing changed', array($r['success'], $r['code'], $r['sure'], ea_st($p), Store::count_by_msg($p['msg_id'])), array(false, 'pay_wait', true, 'pending', 1));
$t('2: ...the words: do not pay again if you have paid', (bool) preg_match('/do not pay again/', $r['m']), true);
$r = ea_retry($p, array('sure' => 1));
$new = Store::find_by_uid($r['pay']['uid'] ?? '');
$t('2: the second step: a new attempt for the same entry; the old one is not called cancelled', array($r['success'], $new['msg_id'] ?? 0, ea_st($p)), array(true, $p['msg_id'], 'pending'));
Mock_Provider::set_status($p['gateway_ref'], 'paid');
$t('2: ...the old one is paid after all: its return takes it', array((bool) preg_match('/efb_pay=' . $p['uid'] . '/', ea_return($p)), ea_st($p), !empty(Store::get($p['id'])['finalized_at'])), array(true, 'paid', true));
$st = ea_status($new);
$t('2: ...and the page that waits for the newer one says paid', $st['state'], 'paid');
$r = ea_retry($new, array('sure' => 1));
$t('2: ...Try again there: the result, not "send the form again"', array($r['code'], $r['state']['state']), array('pay_paid', 'paid'));
$stuck(0);
$p = ea_new($db);
$down(1);
$r = ea_retry($p);
$t('2: the provider does not answer: wait, the second step is offered', array($r['code'], $r['sure'], ea_st($p)), array('pay_wait', true, 'pending'));
$r = ea_retry($p, array('sure' => 1));
$down(0);
$t('2: ...the second step lets the visitor go on (here the new attempt cannot start either); the old one stays open', array($r['code'] !== 'pay_wait', ea_st($p)), array(true, 'pending'));
$stuck(1);
$a = ea_new($db); $b = Store::find_by_uid(ea_retry($a, array('sure' => 1))['pay']['uid']);
Mock_Provider::set_status($a['gateway_ref'], 'paid');
$r = ea_retry($b, array('sure' => 1));
$t('2: every open attempt of the entry is asked, not only the last', array($r['code'], $r['state']['state'], ea_st($a)), array('pay_paid', 'paid', 'paid'));
$stuck(0);
$a = ea_new($db); $stuck(1); $b = Store::find_by_uid(ea_retry($a, array('sure' => 1))['pay']['uid']); $stuck(0);
Mock_Provider::set_status($b['gateway_ref'], 'paid'); Service::refresh($b, 'webhook');
$t('2: one is paid: the other open attempt of the entry is closed at the provider', array(ea_st($a), Mock_Provider::all()[$a['gateway_ref']]['status']), array('canceled', 'canceled'));

/* ---- 3. "I have not paid, start again" ---- */
$p = ea_new($db);
$r = ea_close($p);
$t('3: open: closed at the provider, no new attempt yet', array($r['success'], $r['closed'], $r['state']['state'], $r['state']['can_retry'], Store::count_by_msg($p['msg_id']), ea_st($p)), array(true, true, 'failed', true, 1, 'canceled'));
$t('3: ...then Try again works', ea_retry($p)['success'], true);
$p = ea_new($db); Service::refresh($p, 'status'); Mock_Provider::set_status($p['gateway_ref'], 'paid');
$r = ea_close($p);
$t('3: he had paid: the result', array($r['code'], $r['state']['state']), array('pay_paid', 'paid'));
$stuck(1);
$p = ea_new($db);
$r = ea_close($p); $r2 = ea_close($p, 1);
$t('3: cannot be closed: a second press; then the form is free and nobody says "not charged"', array($r['code'], $r['sure'], $r2['success'], $r2['closed'], $r2['state']['state'], ea_st($p)), array('pay_wait', true, true, false, 'pending', 'pending'));
$stuck(0);
$t('3: a wrong signature', ea_post(array('uid' => $p['uid'], 'sig' => str_repeat('0', 32), 'close' => 1))['code'], 'retry_unavailable');

/* ---- 4. the form sent again ---- */
$send = function ($p, $sure = 0) use ($db) {
	Service::$request_prev = ea_ref($p) + array('sure' => $sure); // Routes::pay_extras() takes it from the request
	$r = efb_pay_create($db, null, array('attempt_key' => ea_key(), 'form_id' => $p['form_id']));
	Service::$request_prev = null;
	return $r;
};
$p = ea_new($db); $entries = $db->count('wp_emsfb_msg_'); Service::refresh($p, 'status'); Mock_Provider::set_status($p['gateway_ref'], 'paid');
$r = $send($p);
$t('4: the earlier one was paid: its result, no entry and no payment is added', array($r['code'] ?? '', $r['state']['state'] ?? '', $db->count('wp_emsfb_msg_')), array('pay_paid', 'paid', $entries));
$stuck(1);
$p = ea_new($db); $entries = $db->count('wp_emsfb_msg_');
$r = $send($p); $r2 = $send($p, 1);
$t('4: still open: wait; with the second step the form is taken', array($r['code'] ?? '', $r['sure'] ?? null, $r2['success'], $db->count('wp_emsfb_msg_')), array('pay_wait', true, true, $entries + 1));
$stuck(0);
$p = ea_new($db);
$r = $send($p);
$t('4: open and closed by the provider: the form is taken', array($r['success'], ea_st($p)), array(true, 'canceled'));

/* ---- 5. the cancel link ---- */
$p = ea_new($db);
$t('5: the provider says open: "left before paying"', (bool) preg_match('/efb_pc=1/', ea_return($p, 1)), true);
$down(1);
$t('5: the provider cannot be asked: not', (bool) preg_match('/efb_pc=1/', ea_return($p, 1)), false);
$down(0);
Mock_Provider::set_status($p['gateway_ref'], 'processing');
$t('5: the money is under way: not', (bool) preg_match('/efb_pc=1/', ea_return($p, 1)), false);

/* ---- 6. an attempt that was closed here ---- */
$p = ea_new($db);
ea_close($p);
Mock_Provider::set_status($p['gateway_ref'], 'paid');
ea_return($p);
$t('6: a return to it asks the provider: paid', ea_st($p), 'paid');
$p = ea_new($db); ea_close($p);
$all = Mock_Provider::all(); $all[$p['gateway_ref']]['status'] = 'open'; Mock_Provider::save($all);
ea_return($p);
$t('6: ...open there: it stays closed here', ea_st($p), 'canceled');

/* ---- 7. another amount ---- */
$p = ea_new($db);
Mock_Provider::set_status($p['gateway_ref'], 'paid', '1.00');
Service::refresh($p, 'webhook');
$st = ea_status($p);
$t('7: the provider took another amount: not "not charged", no way to pay again', array((bool) preg_match('/not (been )?charged/i', $st['message']), (bool) preg_match('/do not pay again/i', $st['message']), $st['can_retry'], ea_retry($p)['code']), array(false, true, false, 'pay_wait'));

/* ---- 8. a subscription stays one ---- */
$db->query("UPDATE wp_emsfb_pmt_ SET kind = 'subscription' WHERE id = " . (int) ea_new($db)['id']);
$p = Store::get((int) $db->get_var('SELECT MAX(id) FROM wp_emsfb_pmt_'));
$q = json_decode($p['quote'], true);
$q['recurring'] = array('interval' => 'month', 'count' => 0, 'trial_days' => 0, 'setup_fee_minor' => 0, 'renewal_minor' => (int) $p['amount_minor'], 'coupon_mode' => 'first', 'label' => 'Monthly');
Store::update($p['id'], array('quote' => json_encode($q)));
$r = ea_retry($p);
$new = Store::find_by_uid($r['pay']['uid']);
$t('8: Try again on the first payment of a subscription starts the subscription, not one single payment', array($new['kind'], $new['gateway_sub_ref'] !== ''), array('subscription', true));

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
