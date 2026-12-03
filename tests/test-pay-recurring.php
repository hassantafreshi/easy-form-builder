<?php
/**
 * P2-PAY-B (PAY00 §26): recurring payments, on the SQLite test db with the mock gateway (native subscriptions):
 *  - row-0 keys sanitized; recurring_of(); the gateway fit (misfit) and the builder warnings (plan, unsupported);
 *  - quote: today vs every renewal (trial, setup fee, coupon first / every payment, tax every payment, fee first only);
 *  - create: kind subscription, the provider gets the plan, Pro needed, a gateway that cannot do it refuses (never
 *    charged one-time), trial = a first payment of 0;
 *  - lifecycle: first payment paid → active with the next date; renewal paid (row, receipt once); duplicate webhook;
 *    out of order (a late "failed" after "paid", a pending charge paid later); renewal failed (past_due, e-mails once);
 *    cancel from the provider, from the admin, from the payer's signed page (at the end of the period);
 *    a number of payments (count) ends as completed; the daily check; the entry's payment row and the e-mail tags.
 *
 * Run: php tests/test-pay-recurring.php
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
require __DIR__ . '/pay-test-db.php';
$db = efb_pay_env();
use Emsfb\Payments\Coupons;
use Emsfb\Payments\Field;
use Emsfb\Payments\Mock_Provider;
use Emsfb\Payments\Pricing;
use Emsfb\Payments\Receipt;
use Emsfb\Payments\Registry;
use Emsfb\Payments\Service;
use Emsfb\Payments\Store;
use Emsfb\Payments\Subscriptions;
$t = 'efb_pay_t';
$GLOBALS['opts']['emsfb_pro'] = 1; // Pro
Coupons::register();
Receipt::register();
Subscriptions::register();
if (!function_exists('get_efbFunction')) {
	class EfbRecFn { public function is_efb_pro($x) { return 1; } public function send_email_state_new($to, $sub, $cont, $pro, $state, $link, $st) { $GLOBALS['efb_sent'][] = compact('to', 'sub', 'cont', 'state'); return true; } }
	function get_efbFunction() { return new EfbRecFn(); }
}
$GLOBALS['opts']['date_format'] = 'Y-m-d';
$GLOBALS['opts']['time_format'] = 'H:i';
$GLOBALS['efb_sent'] = array();
if (!function_exists('wp_strip_all_tags')) { function wp_strip_all_tags($s) { return strip_tags((string) $s); } }
Coupons::save(array('code' => 'TEN', 'percent' => '10', 'active' => '1'));

function rc_form($extra = array()) {
	$f = efb_pay_form();
	$f[0] = array_merge($f[0], array('paymentmethod' => 'month', 'pay_receipt' => '1', 'pay_coupon' => '1', 'formName' => 'Gym'), $extra);
	return $f;
}
function rc_create($db, $form = null, $code = '') {
	$form = $form ?: rc_form();
	$fid = $db->add_form($form, 'payment');
	$rows = array(array('id_' => 'em', 'type' => 'email', 'value' => 'payer@example.test'), array('id_' => 'rad', 'id_ob' => 'ro1', 'type' => 'payRadio', 'value' => 'Adult'), array('type' => 'w_link', 'value' => 'https://site.example/p/', 'amount' => -1));
	$attempt = sprintf('%08x-%04x-4%03x-8%03x-%012x', mt_rand(), mt_rand(0, 65535), mt_rand(0, 4095), mt_rand(0, 4095), mt_rand());
	return Service::create(array('form_id' => $fid, 'form' => $form, 'rows' => $rows, 'field_id' => 'pf', 'attempt_key' => $attempt, 'method' => 'card', 'coupon_code' => $code,
		'expected_minor' => null, 'page_url' => 'https://site.example/p/', 'locale' => 'en_US', 'ip' => '203.0.113.9', 'payer_email' => 'payer@example.test',
		'store_entry' => function ($rows) use ($db, $fid) {
			$id = $db->add_entry($fid, $rows, gmdate('Y-m-d H:i:s'), array('read_' => 2, 'track' => 'TRK' . mt_rand(10000, 99999)));
			return array('track' => $db->get_var('SELECT track FROM wp_emsfb_msg_ WHERE msg_id = ' . (int) $id), 'msg_id' => $id);
		}));
}
function rc_pay_first($r) {
	$p = Store::find_by_uid($r['pay']['uid']);
	Mock_Provider::set_status($p['gateway_ref'], 'paid');
	Service::refresh($p, 'return');
	return Store::get($p['id']);
}
function rc_hook($sp, $charge, $event) { return Service::handle_webhook(Mock_Provider::sub_webhook($sp['gateway_sub_ref'], $charge, $event)); }
function rc_d($sp) { return Subscriptions::data(Store::get($sp['id'])); }
function rc_entry($db, $sp) {
	$c = $db->get_var('SELECT content FROM wp_emsfb_msg_ WHERE msg_id = ' . (int) $sp['msg_id']);
	foreach (Service::decode_content($c) as $r) if (($r['type'] ?? '') === 'payment') return $r;
	return null;
}
$sent_to = function ($state) { return count(array_filter($GLOBALS['efb_sent'], function ($m) use ($state) { return $m['state'] === $state; })); };

/* ---- keys ----------------------------------------------------------------- */
$t('sanitize: count 0 / 1 → "" (until canceled), 2..100 kept, 101 → ""', array(Field::sanitize_key('pay_recur_count', '0'), Field::sanitize_key('pay_recur_count', '1'), Field::sanitize_key('pay_recur_count', '12'), Field::sanitize_key('pay_recur_count', '101')), array('', '', '12', ''));
$t('sanitize: trial days 1..365, setup fee decimal > 0, coupon mode all | ""', array(Field::sanitize_key('pay_trial_days', '14'), Field::sanitize_key('pay_trial_days', '400'), Field::sanitize_key('pay_setup_fee', '9.90'), Field::sanitize_key('pay_setup_fee', '-1'), Field::sanitize_key('pay_recur_coupon', 'all'), Field::sanitize_key('pay_recur_coupon', 'x')), array('14', '', '9.90', '', 'all', ''));
$t('recurring_of: charge / unknown = one-time (null); month with its settings', array(Field::recurring_of(array('paymentmethod' => 'charge')), Field::recurring_of(array('paymentmethod' => 'fortnight')), Field::recurring_of(array('paymentmethod' => 'month', 'pay_recur_count' => '6', 'pay_trial_days' => '7', 'pay_setup_fee' => '5', 'pay_recur_coupon' => 'all'))),
	array(null, null, array('interval' => 'month', 'count' => 6, 'trial_days' => 7, 'setup_fee' => '5', 'coupon' => 'all')));
$t('FORM_KEYS has the four recurring keys', count(array_intersect(array('pay_recur_count', 'pay_trial_days', 'pay_setup_fee', 'pay_recur_coupon'), Field::form_keys())), 4);

/* ---- quote ---------------------------------------------------------------- */
$sup = array_merge((new \Emsfb\Payments\Gateway_Defaults())->supports(), (new \Emsfb\Payments\Mock_Gateway())->supports());
$rows = array(array('id_' => 'rad', 'id_ob' => 'ro1', 'type' => 'payRadio', 'value' => 'Adult'));
$q = Pricing::quote(rc_form(), $rows, array('field_id' => 'pf', 'gateway' => 'efbmock', 'supports' => $sup, 'server_prices' => false));
$t('monthly 25 + 2: today 27.00, every month 27.00', array($q['total_minor'], $q['recurring']['renewal_minor'], $q['recurring']['interval']), array(2700, 2700, 'month'));
$q = Pricing::quote(rc_form(array('pay_trial_days' => '14')), $rows, array('field_id' => 'pf', 'gateway' => 'efbmock', 'supports' => $sup, 'server_prices' => false));
$t('trial without setup fee: today 0 (no items), renewal 27.00', array($q['ok'], $q['total_minor'], count($q['items']), $q['recurring']['renewal_minor'], $q['recurring']['first_period_minor']), array(true, 0, 0, 2700, 0));
$f = rc_form(array('pay_trial_days' => '14', 'pay_setup_fee' => '10', 'pay_tax_rate' => '10', 'pay_fee_fixed' => '1'));
$q = Pricing::quote($f, $rows, array('field_id' => 'pf', 'gateway' => 'efbmock', 'supports' => $sup, 'server_prices' => false));
// today: setup 10 + 10 % tax = 11 + fee 1 = 12; renewal: 27 + 2.70 tax = 29.70 (no fee).
$t('trial + setup fee 10 + 10 % tax + fee 1: today 12.00 (setup, tax, fee), renewal 29.70 (tax, never the fee)', array($q['total_minor'], $q['tax_minor'], $q['fee_minor'], $q['recurring']['renewal_minor'], $q['recurring']['renewal_tax_minor']), array(1200, 100, 100, 2970, 270));
$cp = Coupons::check('TEN', rc_form(), 0);
$q = Pricing::quote(rc_form(array('pay_setup_fee' => '10')), $rows, array('field_id' => 'pf', 'gateway' => 'efbmock', 'supports' => $sup, 'coupon' => $cp['coupon'], 'server_prices' => false));
$t('coupon on the first payment only (default): today (27 + 10) − 10 % = 33.30, renewal 27.00', array($q['total_minor'], $q['discount_minor'], $q['recurring']['renewal_minor'], $q['recurring']['coupon_mode']), array(3330, 370, 2700, 'first'));
$q = Pricing::quote(rc_form(array('pay_setup_fee' => '10', 'pay_recur_coupon' => 'all')), $rows, array('field_id' => 'pf', 'gateway' => 'efbmock', 'supports' => $sup, 'coupon' => $cp['coupon'], 'server_prices' => false));
$t('coupon on every payment: the period is 10 % off (2.70), the setup fee is not: today 34.30, renewal 24.30', array($q['total_minor'], $q['discount_minor'], $q['recurring']['renewal_minor'], $q['recurring']['renewal_discount_minor']), array(3430, 270, 2430, 270));
$q = Pricing::quote(rc_form(array('pay_trial_days' => '7')), $rows, array('field_id' => 'pf', 'gateway' => 'efbmock', 'supports' => $sup, 'coupon' => $cp['coupon'], 'server_prices' => false));
$t('a first-payment coupon with a free trial and no setup fee has nothing to reduce: coupon_trial', $q['error'] ?? '', 'coupon_trial');
$q = Pricing::quote(rc_form(), $rows, array('field_id' => 'pf', 'gateway' => 'efbmock', 'supports' => array('recurring' => false) + $sup, 'server_prices' => false));
$t('a gateway without recurring: recurring_unsupported (never a one-time quote)', $q['error'] ?? '', 'recurring_unsupported');
$q = Pricing::quote(rc_form(array('pay_trial_days' => '7')), array(array('id_' => 'rad', 'id_ob' => 'ro2', 'type' => 'payRadio', 'value' => 'Child')), array('field_id' => 'pf', 'gateway' => 'efbmock', 'supports' => array('min_minor' => array('EUR' => 1500)) + $sup, 'server_prices' => false));
$t('limits: a trial (0 today) is not "below minimum", the renewal (14.50) is', $q['error'] ?? '', 'below_min');

/* ---- fit, warnings, plan --------------------------------------------------- */
$gw = Registry::get('efbmock');
$t('misfit: the mock can do month + trial + setup + every-payment coupon', Subscriptions::misfit($gw, Field::recurring_of(rc_form(array('pay_trial_days' => '3', 'pay_setup_fee' => '1', 'pay_recur_coupon' => 'all'))[0])), '');
update_option('efb_mock_recur_opts', array('intervals' => array('month', 'year'), 'trial' => false, 'coupon_every' => false));
$t('misfit: day interval / trial / every-payment coupon the gateway cannot do', array(Subscriptions::misfit($gw, Field::recurring_of(rc_form(array('paymentmethod' => 'day'))[0])), Subscriptions::misfit($gw, Field::recurring_of(rc_form(array('pay_trial_days' => '3'))[0])), Subscriptions::misfit($gw, Field::recurring_of(rc_form(array('pay_recur_coupon' => 'all'))[0]))),
	array('recurring_interval', 'recurring_trial', 'recurring_coupon_every'));
$w = Registry::form_warnings(rc_form(array('paymentmethod' => 'week')));
$codes = array_column($w, 'code');
$t('builder warning: pay_recurring_unsupported (error) with the reason in words', array(in_array('pay_recurring_unsupported', $codes, true), $w[array_search('pay_recurring_unsupported', $codes, true)]['level'], strpos($w[array_search('pay_recurring_unsupported', $codes, true)]['m'], 'interval') !== false), array(true, 'error', true));
$r = rc_create($db, rc_form(array('paymentmethod' => 'week')));
$t('create on a form the gateway cannot run: refused before anything is stored (pay_not_ready), never charged one-time', array($r['success'] ?? false, $r['code'] ?? $r['error'] ?? ''), array(false, 'pay_not_ready'));
delete_option('efb_mock_recur_opts');
$GLOBALS['opts']['emsfb_pro'] = 3; // Free Plus
$codes = array_column(Registry::form_warnings(rc_form()), 'code');
$r = rc_create($db);
$t('Free Plus: pay_recurring_plan in the builder, and create is refused', array(in_array('pay_recurring_plan', $codes, true), $r['success'] ?? false), array(true, false));
$GLOBALS['opts']['emsfb_pro'] = 1;

/* ---- create, first payment ------------------------------------------------ */
$r = rc_create($db);
$sp = Store::find_by_uid($r['pay']['uid']);
$ctx = \Emsfb\Payments\Mock_Gateway::$last_ctx;
$subs = Mock_Provider::subs();
$msub = $subs[$sp['gateway_sub_ref']] ?? array();
$t('create: kind subscription, the provider has the plan (month, first 27.00, renewal 27.00, label = form name)', array($sp['kind'], $sp['amount_minor'], $ctx->recurring['interval'], $msub['renewal']['value'] ?? '', $msub['first']['value'] ?? '', $ctx->recurring['label']), array('subscription', 2700, 'month', '27.00', '27.00', 'Gym'));
$sp = rc_pay_first($r);
$d = rc_d($sp);
$t('first payment paid: finalized, the subscription read: active, next date in a month, 0 renewals', array($sp['status'], !empty($sp['finalized_at']), $d['status'], $d['next_at'] > Store::time() + 25 * 86400, $d['paid']), array('paid', true, 'active', true, 0));
$t('receipt of the first payment once, with "Then every month 27.00" and the manage link', array($sent_to('payReceipt'), strpos(end($GLOBALS['efb_sent'])['cont'], 'Then every month') !== false, strpos(end($GLOBALS['efb_sent'])['cont'], 'payments/subscription') !== false), array(1, true, true));
$e = rc_entry($db, $sp);
$t('the entry\'s payment row: sub_status active, sub_next, sub_interval month, sub_renewal 27.00', array($e['sub_status'], $e['sub_interval'], $e['sub_renewal'], (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $e['sub_next'])), array('active', 'month', '27.00', true));
$t('e-mail tags {subscription_status} {next_payment_date}', array(Subscriptions::tags_of(Store::get($sp['id']))['subscription_status'], Subscriptions::tags_of(Store::get($sp['id']))['next_payment_date'] !== ''), array('Active', true));

/* ---- renewals --------------------------------------------------------------- */
$c1 = Mock_Provider::renew($sp['gateway_sub_ref'], 'paid');
$res = rc_hook($sp, $c1, 'ev_r1');
$ren = Subscriptions::renewals($sp['id']);
$t('renewal paid (webhook): one renewal row, paid, 27.00, parent = the subscription, its own receipt', array($res->status, count($ren), $ren[0]['status'], $ren[0]['amount_minor'], (int) $ren[0]['parent_id'], $ren[0]['gateway_ref'], $sent_to('payReceipt')), array(200, 1, 'paid', 2700, (int) $sp['id'], $c1, 2));
rc_hook($sp, $c1, 'ev_r1');
rc_hook($sp, $c1, 'ev_r1_again');
$t('duplicate deliveries (same event, and another event about the same charge): still one row, one receipt', array(count(Subscriptions::renewals($sp['id'])), $sent_to('payReceipt')), array(1, 2));
// Out of order: a "payment failed" event that arrives after the provider already shows the charge paid.
Service::handle_webhook(Mock_Provider::sub_webhook($sp['gateway_sub_ref'], $c1, 'ev_late_failed', 'charge.failed'));
$t('a late "failed" event after paid: the provider\'s truth (paid) stays', array(Subscriptions::renewals($sp['id'])[0]['status'], rc_d($sp)['status']), array('paid', 'active'));
$c2 = Mock_Provider::renew($sp['gateway_sub_ref'], 'pending');
rc_hook($sp, $c2, 'ev_r2_pending');
$t('a pending charge is not recorded yet', count(Subscriptions::renewals($sp['id'])), 1);
Mock_Provider::set_charge($sp['gateway_sub_ref'], $c2, 'paid');
rc_hook($sp, $c2, 'ev_r2_paid');
$t('…and recorded once paid (2 renewals, 2 paid in the subscription data)', array(count(Subscriptions::renewals($sp['id'])), rc_d($sp)['paid']), array(2, 2));
$c3 = Mock_Provider::renew($sp['gateway_sub_ref'], 'failed');
$admin_mails = count($GLOBALS['efb_mails']);
rc_hook($sp, $c3, 'ev_r3_failed');
rc_hook($sp, $c3, 'ev_r3_failed_again');
$fr = Subscriptions::renewals($sp['id'])[0];
$t('renewal failed: a failed row, the subscription past_due, the payer told once (and the owner)', array($fr['status'], rc_d($sp)['status'], $sent_to('paySubscription'), count($GLOBALS['efb_mails']) - $admin_mails), array('failed', 'past_due', 1, 1));
Mock_Provider::set_charge($sp['gateway_sub_ref'], $c3, 'paid');
Mock_Provider::set_sub($sp['gateway_sub_ref'], array('status' => 'active'));
rc_hook($sp, $c3, 'ev_r3_retry_paid');
$t('the provider retried and the charge was paid: the row moves failed → paid, active again', array(Subscriptions::renewals($sp['id'])[0]['status'], rc_d($sp)['status']), array('paid', 'active'));
Mock_Provider::set_sub($sp['gateway_sub_ref'], array('status' => 'canceled', 'canceled_at' => Store::time(), 'next_at' => null));
rc_hook($sp, '', 'ev_cancel_provider');
$d = rc_d($sp);
$t('canceled at the provider (dashboard): canceled, by provider, no next date; the payer told once', array($d['status'], $d['by'], $d['next_at'], $sent_to('paySubscription')), array('canceled', 'provider', null, 2));
$t('the entry row follows (sub_status canceled)', rc_entry($db, $sp)['sub_status'], 'canceled');
$t('cancel again: refused (not active)', Subscriptions::cancel(Store::get($sp['id']), 'admin', 1)['error'], 'not_active');

/* ---- cancel from the admin ---------------------------------------------- */
$sp2 = rc_pay_first(rc_create($db));
$r = Subscriptions::cancel($sp2, 'admin', 7);
$subs = Mock_Provider::subs();
$t('admin cancel: the provider canceled it now, EFB status canceled by admin', array($r['ok'], $subs[$sp2['gateway_sub_ref']]['status'], rc_d($sp2)['status'], rc_d($sp2)['by']), array(true, 'canceled', 'canceled', 'admin'));
$t('…and a renewal row cannot be refunded through EFB here (no such row), the subscription keeps its first payment', Store::get($sp2['id'])['status'], 'paid');

/* ---- the payer's page --------------------------------------------------- */
$sp3 = rc_pay_first(rc_create($db));
Subscriptions::$emit = function ($html, $code, $loc = '') { return array($code, $html, $loc); };
$req = new WP_REST_Request('GET');
$req->set_param('p', $sp3['uid']); $req->set_param('s', 'bad');
$t('payer page with a wrong signature: 404 "not available"', Subscriptions::rest($req)[0], 404);
$req->set_param('s', Subscriptions::sig($sp3));
list($code, $html) = Subscriptions::rest($req);
$t('payer page: 200, status Active, the amount every month, the payments table, a Cancel form (two steps)', array($code, strpos($html, 'Active') !== false, strpos($html, 'every month') !== false, strpos($html, '<details>') !== false, strpos($html, 'name="confirm"') !== false), array(200, true, true, true, true));
$post = new WP_REST_Request('POST');
$post->set_param('p', $sp3['uid']); $post->set_param('s', Subscriptions::sig($sp3)); $post->set_param('confirm', '1');
list($code, $html) = Subscriptions::rest($post);
$subs = Mock_Provider::subs();
$t('payer cancel: at the end of the paid period at the provider; the page says so; no Cancel form any more', array($code, $subs[$sp3['gateway_sub_ref']]['cancel_at_period_end'], rc_d($sp3)['ending'], strpos($html, 'end of the paid period') !== false, strpos($html, 'name="confirm"') === false), array(200, true, 'cancel', true, true));
Mock_Provider::set_sub($sp3['gateway_sub_ref'], array('status' => 'canceled', 'canceled_at' => Store::time()));
rc_hook($sp3, '', 'ev_sp3_end');
$t('…the period ends: canceled, by the payer', array(rc_d($sp3)['status'], rc_d($sp3)['by']), array('canceled', 'payer'));

/* ---- a number of payments --------------------------------------------- */
$sp4 = rc_pay_first(rc_create($db, rc_form(array('pay_recur_count' => '3'))));
$a = Mock_Provider::renew($sp4['gateway_sub_ref'], 'paid'); rc_hook($sp4, $a, 'ev4a');
$t('count 3: after the 2nd payment nothing is asked yet', Mock_Provider::subs()[$sp4['gateway_sub_ref']]['cancel_at_period_end'], false);
$b = Mock_Provider::renew($sp4['gateway_sub_ref'], 'paid'); rc_hook($sp4, $b, 'ev4b');
$t('count 3: after the 3rd payment EFB asks the provider to stop at the end of the period; no next date', array(Mock_Provider::subs()[$sp4['gateway_sub_ref']]['cancel_at_period_end'], rc_d($sp4)['ending'], rc_d($sp4)['next_at']), array(true, 'count', null));
Mock_Provider::set_sub($sp4['gateway_sub_ref'], array('status' => 'canceled', 'canceled_at' => Store::time()));
rc_hook($sp4, '', 'ev4end');
$t('…and when it ends it is completed (not canceled); the payer told', array(rc_d($sp4)['status'], $sent_to('paySubscription') >= 3), array('completed', true));

/* ---- trial: first payment 0 --------------------------------------------- */
$r = rc_create($db, rc_form(array('pay_trial_days' => '14')));
$sp5 = Store::find_by_uid($r['pay']['uid']);
$t('trial: the first payment is 0.00 (the provider saves the method)', array($r['success'] ?? false, $sp5['amount_minor'], Mock_Provider::subs()[$sp5['gateway_sub_ref']]['trial_days']), array(true, 0, 14));
$sp5 = rc_pay_first($r);
$t('trial: paid 0, the subscription trialing, next charge in 14 days', array($sp5['status'], rc_d($sp5)['status'], abs(rc_d($sp5)['next_at'] - (Store::time() + 14 * 86400)) < 120), array('paid', 'trialing', true));

/* ---- the daily check ---------------------------------------------------- */
$c = Mock_Provider::renew($sp5['gateway_sub_ref'], 'paid');
$t('daily check: a subscription read less than 20 hours ago is not read again', array(Subscriptions::daily(), count(Subscriptions::renewals($sp5['id']))), array(0, 0));
Store::$now = time() + 21 * 3600;
$t('daily check without a webhook: a day later it reads open subscriptions (the renewal recorded), then not again', array(Subscriptions::daily() >= 1, count(Subscriptions::renewals($sp5['id'])), Subscriptions::daily()), array(true, 1, 0));
update_option('efb_mock_provider_down', 1);
$c = Mock_Provider::renew($sp5['gateway_sub_ref'], 'paid');
$res = rc_hook($sp5, $c, 'ev_down');
delete_option('efb_mock_provider_down');
$t('provider unreachable during a webhook: 503 (the provider delivers again), nothing recorded', array($res->status, count(Subscriptions::renewals($sp5['id']))), array(503, 1));
$res = rc_hook($sp5, $c, 'ev_down');
$t('…the same event delivered again: recorded', array($res->status, count(Subscriptions::renewals($sp5['id']))), array(200, 2));
$t('an event for an unknown subscription: 200, nothing done', Service::handle_webhook(Mock_Provider::sub_webhook('msub_000000000000', 'mch_x', 'ev_unknown'))->status, 200);

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
