<?php
/**
 * P2 review 2 (recurring payments and the gateway add-ons), findings S0–S12: each check fails on the code before the
 * fix. Core's real Service, Store (SQLite), Subscriptions and Coupons, the mock gateway and the fake Stripe, PayPal
 * and Mollie providers (no network, no real key).
 *
 *  S0  a cancel undone at the provider clears "ending"; the count stop works again; the owner can cancel at once
 *  S1  the paid count comes from EFB's own renewal rows, not Stripe's 24-invoice page (count 30)
 *  S2  the daily check is not starved by 100+ closed subscriptions
 *  S4  forms from before 4.4.0 with a leftover repeat setting keep charging once (backup, idempotent, notice, one-click restore)
 *  U2  going back to a version before 4.4.0 (no recurring payments) warns about the subscription forms, 4.3.1.1 included
 *  S3  a code used on a subscription's first payment is counted and its hold given back
 *  S5/S10 a temporary error while starting the subscription is tried again (backoff), the owner sees it; fails only at the end
 *  S6/S7 PayPal: after a free trial the first real charge is a renewal (row, count)
 *  S8  Stripe: ISK / UGX ×100, MGA ÷100 on the wire, both ways; MGA with a fraction refused before anything is stored
 *  S9  Stripe ends by itself (cancel_at = the end of the count-th period); set again when removed; no charge after it;
 *      a gateway that cannot end by itself is not offered a count (builder warning, create refused)
 *  S11 the renewal amount is checked too (PayPal HUF with a fraction, trial + setup fee): refused before storing
 *  S12 Mollie: a recurring form lists only the methods that can start a subscription
 *
 * Run: php tests/test-p2-review2-payments.php
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
// add_option with its autoload flag (S4: the backup is not autoloaded).
function add_option($k, $v = '', $d = '', $a = 'yes') { if (array_key_exists($k, $GLOBALS['opts'])) return false; $GLOBALS['opts'][$k] = $v; $GLOBALS['efb_autoload'][$k] = $a; return true; }
require_once __DIR__ . '/pay-test-db.php';
require_once __DIR__ . '/payout-fake-providers.php';
require_once __DIR__ . '/mollie-fake-provider.php';
if (!function_exists('get_transient')) { function get_transient($k) { return isset($GLOBALS['efb_transients'][$k]) ? $GLOBALS['efb_transients'][$k] : false; } }
if (!function_exists('set_transient')) { function set_transient($k, $v, $t = 0) { $GLOBALS['efb_transients'][$k] = $v; return true; } }
if (!function_exists('delete_transient')) { function delete_transient($k) { unset($GLOBALS['efb_transients'][$k]); return true; } }
if (!function_exists('get_bloginfo')) { function get_bloginfo($k = '') { return 'Site'; } }
if (!function_exists('wp_strip_all_tags')) { function wp_strip_all_tags($s) { return trim(strip_tags((string) $s)); } }
if (!function_exists('esc_html__')) { function esc_html__($s, $d = null) { return $s; } }
foreach (array('current_user_can' => 'return true;', 'wp_nonce_field' => 'return "<input type=hidden name=_wpnonce value=n>";', 'number_format_i18n' => 'return (string) $a[0];', 'admin_url' => 'return "https://site.example/wp-admin/" . (isset($a[0]) ? $a[0] : "");', 'esc_url' => 'return (string) $a[0];', 'esc_attr__' => 'return $a[0];', 'get_user_locale' => 'return "en_US";', '_n' => 'return $a[2] == 1 ? $a[0] : $a[1];') as $fn => $body) { if (!function_exists($fn)) eval('function ' . $fn . '(...$a) { ' . $body . ' }'); }
if (!defined('HOUR_IN_SECONDS')) define('HOUR_IN_SECONDS', 3600);
if (!function_exists('get_efbFunction')) {
	class EfbR2Fn { public function is_efb_pro($x) { return 1; } public function send_email_state_new($to, $sub, $cont, $pro, $state, $link, $st) { $GLOBALS['efb_sent'][] = compact('to', 'sub', 'state'); return true; } }
	function get_efbFunction() { return new EfbR2Fn(); }
}
require_once __DIR__ . '/../includes/payments/class-Emsfb-payment-admin.php';
use Emsfb\Payments\Coupons;
use Emsfb\Payments\Field;
use Emsfb\Payments\Mock_Provider;
use Emsfb\Payments\Receipt;
use Emsfb\Payments\Registry;
use Emsfb\Payments\Service;
use Emsfb\Payments\Settings;
use Emsfb\Payments\Store;
use Emsfb\Payments\Subscriptions;
$t = 'efb_pay_t';
$F = 'Efb_Test_Payout_Fake';
$M = 'Efb_Test_Mollie_Fake';
$addons = getenv('EFB_ADDONS_REPO') ?: dirname((string) @readlink(__DIR__ . '/../vendor/stripe'));
if (!is_readable($addons . '/stripe/routes-efb.php')) { fwrite(STDERR, "Add-ons not found (EFB_ADDONS_REPO or vendor/stripe)\n"); exit(2); }

$db = efb_pay_env();
$GLOBALS['opts']['emsfb_pro'] = 1;
$GLOBALS['opts']['date_format'] = 'Y-m-d';
$GLOBALS['opts']['time_format'] = 'H:i';
$GLOBALS['efb_sent'] = array();
$GLOBALS['efb_mails'] = array();
$F::reset();
$M::reset();
add_filter('pre_http_request', array($F, 'http'), 10, 3);
add_filter('pre_http_request', array($M, 'http'), 10, 3);
foreach (array('stripe', 'paypal', 'mollie') as $a) require $addons . '/' . $a . '/routes-efb.php';
Registry::boot();
Coupons::register();
Receipt::register();
Subscriptions::register();
$KEYS = array(
	'stripecheckout' => array('secret_key__test' => $F::stripe_key('test')),
	'paypalcheckout' => array('client_id__test' => $F::paypal_id(), 'secret__test' => $F::paypal_secret()),
	'mollie'         => array('test_api_key' => 'test_' . str_repeat('EfbFake', 4)),
);
foreach ($KEYS as $slug => $k) Settings::load($slug)->apply(Registry::get($slug)->settings_schema(), $k, 'test');

function r2_form($slug, array $extra = array(), $cur = 'eur', $prices = array('25', '12.5')) {
	return array(
		array_merge(array('type' => 'payment', 'getway' => $slug, 'currency' => $cur, 'trackingCode' => '1', 'email' => 'owner@example.test', 'email_to' => 'em', 'formName' => 'Gym',
			'paymentmethod' => 'month', 'pay_receipt' => '1', 'pay_coupon' => '1'), $extra),
		array('type' => 'step', 'id_' => '1', 'step' => 1),
		array('id_' => 'em', 'type' => 'email', 'name' => 'Email', 'step' => 1),
		array('id_' => 'rad', 'type' => 'payRadio', 'name' => 'Plan', 'step' => 1),
		array('id_' => 'ro1', 'parent' => 'rad', 'type' => 'option', 'value' => 'Adult', 'price' => $prices[0]),
		array('id_' => 'ro2', 'parent' => 'rad', 'type' => 'option', 'value' => 'Child', 'price' => $prices[1]),
		array('id_' => 'pf', 'type' => $slug, 'name' => 'Pay', 'step' => 1),
	);
}
function r2_create($db, $form, $code = '', $method = '') {
	$fid = $db->add_form($form, 'payment');
	$rows = array(array('id_' => 'em', 'type' => 'email', 'value' => 'payer@example.test'), array('id_' => 'rad', 'id_ob' => 'ro1', 'type' => 'payRadio', 'value' => 'Adult'));
	$attempt = sprintf('%08x-%04x-4%03x-8%03x-%012x', mt_rand(), mt_rand(0, 65535), mt_rand(0, 4095), mt_rand(0, 4095), mt_rand());
	r2_unlimit();
	$r = Service::create(array('form_id' => $fid, 'form' => $form, 'rows' => $rows, 'field_id' => 'pf', 'attempt_key' => $attempt, 'method' => $method, 'coupon_code' => $code,
		'expected_minor' => null, 'page_url' => 'https://site.example/p/', 'locale' => 'en_US', 'ip' => '203.0.113.9', 'payer_email' => 'payer@example.test', 'description' => '',
		'store_entry' => function ($rows) use ($db, $fid) {
			$id = $db->add_entry($fid, $rows, gmdate('Y-m-d H:i:s'), array('read_' => 2, 'track' => 'TRK' . mt_rand(10000, 99999)));
			return array('track' => $db->get_var('SELECT track FROM wp_emsfb_msg_ WHERE msg_id = ' . (int) $id), 'msg_id' => $id);
		}));
	return !empty($r['success']) ? Store::find_by_uid($r['pay']['uid']) : $r;
}
function r2_unlimit() { $GLOBALS['efb_transients'] = array_filter((array) ($GLOBALS['efb_transients'] ?? array()), function ($k) { return strpos($k, 'efb_pmt_rl_') !== 0; }, ARRAY_FILTER_USE_KEY); }
function r2_pay($p) {
	if ($p['gateway'] === 'stripecheckout') Efb_Test_Payout_Fake::stripe_pay($p['gateway_ref']);
	elseif ($p['gateway'] === 'paypalcheckout') Efb_Test_Payout_Fake::paypal_sub_pay($p['gateway_ref']);
	elseif ($p['gateway'] === 'mollie') Efb_Test_Mollie_Fake::update($p['gateway_ref'], array('status' => 'paid', 'method' => 'creditcard'));
	else Mock_Provider::set_status($p['gateway_ref'], 'paid');
	Service::refresh($p, 'return');
	return Store::get($p['id']);
}
function r2_d($sp) { return Subscriptions::data(Store::get($sp['id'])); }
function r2_hook($slug, $body) {
	r2_unlimit();
	$r = new WP_REST_Request('POST');
	$r->set_param('gateway', $slug);
	$r->set_body($body);
	return Service::handle_webhook($r)->get_status();
}
function r2_stripe_renew($sp) {
	$ref = Efb_Test_Payout_Fake::stripe_renew($sp['gateway_sub_ref'], 'paid');
	if ($ref === '') return '';
	r2_hook('stripecheckout', json_encode(array('id' => 'evt_' . substr(md5($ref), 0, 16), 'object' => 'event', 'type' => 'invoice.paid', 'livemode' => false,
		'data' => array('object' => array('id' => $ref, 'object' => 'invoice', 'subscription' => $sp['gateway_sub_ref'])))));
	return $ref;
}
function r2_stripe_sub($sp) { return Efb_Test_Payout_Fake::state()['stripe_sub'][$sp['gateway_sub_ref']] ?? null; }
function r2_mock_hook($sp, $charge, $event) { return Service::handle_webhook(Mock_Provider::sub_webhook($sp['gateway_sub_ref'], $charge, $event)); }
function r2_events($sp, $type) { return count(array_filter(Store::events($sp['id']), function ($e) use ($type) { return $e['type'] === $type; })); }

/* ---- S0 ------------------------------------------------------------------- */
$sp = r2_pay(r2_create($db, r2_form('efbmock', array('pay_recur_count' => '3'))));
Subscriptions::cancel(Store::get($sp['id']), 'payer');
$t('S0 setup: the payer\'s cancel at the end of the period (ending cancel)', array(r2_d($sp)['ending'], Mock_Provider::subs()[$sp['gateway_sub_ref']]['cancel_at_period_end']), array('cancel', true));
Mock_Provider::set_sub($sp['gateway_sub_ref'], array('cancel_at_period_end' => false)); // Renew in the provider's portal
r2_mock_hook($sp, '', 'ev_s0_resume');
$d = r2_d($sp);
$t('S0 the provider no longer ends it: ending cleared, the next date back, a log line', array($d['ending'], $d['next_at'] > Store::time(), r2_events($sp, 'subscription_resumed')), array('', true, 1));
$a = Mock_Provider::renew($sp['gateway_sub_ref'], 'paid'); r2_mock_hook($sp, $a, 'ev_s0_a');
$b = Mock_Provider::renew($sp['gateway_sub_ref'], 'paid'); r2_mock_hook($sp, $b, 'ev_s0_b');
$t('S0 …so after the 3rd payment the count stop runs again (cancel at the period\'s end, ending count)', array(Mock_Provider::subs()[$sp['gateway_sub_ref']]['cancel_at_period_end'], r2_d($sp)['ending']), array(true, 'count'));
$sp2 = r2_pay(r2_create($db, r2_form('efbmock')));
Subscriptions::cancel(Store::get($sp2['id']), 'payer');
$r = Subscriptions::admin_cancel(Store::get($sp2['id']), 1);
$t('S0 the owner can still cancel at once a subscription that ends at the period\'s end', array($r['ok'], r2_d($sp2)['status'], Mock_Provider::subs()[$sp2['gateway_sub_ref']]['status']), array(true, 'canceled', 'canceled'));
$t('S0 the payer cannot cancel twice (already ending)', Subscriptions::cancel(Store::get(r2_pay(r2_create($db, r2_form('efbmock')))['id']), 'payer')['ok'] && Subscriptions::cancel(Store::get(Store::find_by_uid(Store::get($sp2['id'])['uid'])['id']), 'payer')['error'] === 'not_active', true);

/* ---- S1 ------------------------------------------------------------------- */
$sp = r2_pay(r2_create($db, r2_form('stripecheckout', array('paymentmethod' => 'week', 'pay_recur_count' => '30'))));
Efb_Test_Payout_Fake::stripe_set('sub', $sp['gateway_sub_ref'], array('cancel_at' => null)); // S1 on its own: no provider end
for ($i = 0; $i < 28; $i++) { r2_stripe_renew(Store::get($sp['id'])); Efb_Test_Payout_Fake::stripe_set('sub', $sp['gateway_sub_ref'], array('cancel_at' => null)); }
$d = r2_d($sp);
$t('S1 29 of 30 weekly payments taken (Stripe lists 24 invoices): EFB counts 28 renewals, nothing asked yet', array(count(Subscriptions::renewals($sp['id'])), $d['paid'], $d['ending']), array(28, 28, ''));
r2_stripe_renew(Store::get($sp['id']));
$d = r2_d($sp);
$t('S1 the 30th: EFB asks Stripe to stop at the period\'s end (paid 29, ending count)', array($d['paid'], $d['ending'], r2_stripe_sub($sp)['cancel_at_period_end']), array(29, 'count', true));

/* ---- S2 ------------------------------------------------------------------- */
for ($i = 0; $i < 105; $i++) {
	Store::insert(array('form_id' => 999, 'field_id' => 'pf', 'msg_id' => 0, 'track' => 'X' . $i, 'gateway' => 'efbmock', 'mode' => 'test', 'kind' => 'subscription', 'amount_minor' => 100, 'currency' => 'EUR',
		'quote' => '{}', 'attempt_key' => sprintf('00000000-0000-4000-8000-%012d', $i), 'gateway_ref' => 'mck_closed' . $i, 'gateway_sub_ref' => 'msub_closed' . $i));
}
$GLOBALS['wpdb']->query("UPDATE wp_emsfb_pmt_ SET status = 'paid', last_checked_at = '2020-01-01 00:00:00', next_json = '{\"sub\":{\"status\":\"canceled\"}}' WHERE gateway_sub_ref LIKE 'msub_closed%'");
$open = r2_pay(r2_create($db, r2_form('efbmock')));
Store::$now = time() + 21 * 3600;
$due = array_map(function ($x) { return (int) $x['id']; }, Subscriptions::due(25));
$t('S2 105 closed subscriptions checked long ago: the open one is still due', in_array((int) $open['id'], $due, true), true);
$t('S2 …and the closed ones are marked, so the next query leaves them out', (int) $GLOBALS['wpdb']->get_var("SELECT COUNT(*) FROM wp_emsfb_pmt_ WHERE gateway_sub_ref LIKE 'msub_closed%' AND next_json LIKE '%\"sub_closed\":1%'"), 105);
$t('S2 the subscription data of a marked row is unchanged (status canceled)', Subscriptions::data(Store::find_by_attempt(999, sprintf('00000000-0000-4000-8000-%012d', 3)))['status'], 'canceled');
Store::$now = null;

/* ---- S3 ------------------------------------------------------------------- */
Coupons::save(array('code' => 'SUB10', 'percent' => '10', 'active' => '1', 'max_uses' => '2'));
$c0 = Coupons::find('SUB10');
$p = r2_create($db, r2_form('efbmock'), 'SUB10');
$t('S3 a subscription created with a code holds one use', array((int) Coupons::find('SUB10')['held'], (int) Coupons::find('SUB10')['used']), array(1, 0));
r2_pay($p);
$t('S3 the first payment paid: the hold becomes a use', array((int) Coupons::find('SUB10')['held'], (int) Coupons::find('SUB10')['used']), array(0, 1));
$p = r2_create($db, r2_form('efbmock'), 'SUB10');
Mock_Provider::set_status($p['gateway_ref'], 'failed');
Service::refresh($p, 'return');
$t('S3 an abandoned (failed) subscription checkout gives its hold back; the code is not used up', array((int) Coupons::find('SUB10')['held'], (int) Coupons::find('SUB10')['used'], Coupons::check('SUB10', r2_form('efbmock'), 0)['ok'] ?? false), array(0, 1, true));

/* ---- S5/S10 --------------------------------------------------------------- */
$GLOBALS['efb_sent'] = array(); $GLOBALS['efb_cron'] = array();
$M::set('fail_subs', 2);
$sp = r2_pay(r2_create($db, r2_form('mollie')));
$d = r2_d($sp);
$t('S10 Mollie answers 503 while starting: still "Starting", a planned try (5 minutes), no "could not start" e-mail', array($sp['status'], $d['status'], $d['start_tries'], $d['start_retry_at'] >= time() + 290, count(array_filter($GLOBALS['efb_sent'], function ($m) { return $m['state'] === 'paySubscription'; })), $sp['gateway_sub_ref']),
	array('paid', 'pending', 1, true, 0, ''));
$t('S10 the retry is scheduled (emsfb_pmt_subs_start) and the owner sees it on the payment', array((isset($GLOBALS['efb_cron']['emsfb_pmt_subs_start']) || in_array('emsfb_pmt_subs_start', array_column($GLOBALS['efb_cron'], 1), true)), strpos(Subscriptions::admin_box(Store::get($sp['id'])), 'could not be reached') !== false, strpos(Subscriptions::admin_cell(Store::get($sp['id'])), 'trying again') !== false), array(true, true, true));
$t('S10 not due yet: nothing tried', Subscriptions::retry_starts(), 0);
Store::$now = time() + 301;
Subscriptions::retry_starts();
$t('S10 the 2nd try fails too (503): try 2 planned in an hour', array(r2_d($sp)['start_tries'], r2_d($sp)['start_retry_at'] >= Store::time() + 3590), array(2, true));
Store::$now = time() + 3 * 3600;
Subscriptions::daily();
$sp = Store::get($sp['id']);
$t('S10 the daily check tries again and Mollie answers: started (sub ref), active, nothing pending', array((bool) preg_match('/^cst_\w+:sub_\w+$/', $sp['gateway_sub_ref']), r2_d($sp)['status'], r2_d($sp)['start_retry_at']), array(true, 'active', null));
Store::$now = null;
$M::set('fail_subs', 99);
$GLOBALS['efb_sent'] = array();
$sp = r2_pay(r2_create($db, r2_form('mollie')));
for ($i = 1; $i <= 6; $i++) { Store::$now = time() + $i * 4 * 86400; Subscriptions::retry_starts(); }
Store::$now = null;
$t('S10 every try failed (6): "Not started", the payer and the owner told once', array(r2_d($sp)['status'], count(array_filter($GLOBALS['efb_sent'], function ($m) { return $m['state'] === 'paySubscription'; }))), array('failed', 1));
$M::set('fail_subs', 0);

/* ---- S6/S7 ---------------------------------------------------------------- */
$sp = r2_pay(r2_create($db, r2_form('paypalcheckout', array('pay_trial_days' => '14'))));
$t('S7 PayPal free trial, no setup fee: paid 0, trialing', array((int) $sp['amount_minor'], $sp['status'], r2_d($sp)['status']), array(0, 'paid', 'trialing'));
$tx1 = Efb_Test_Payout_Fake::paypal_renew($sp['gateway_sub_ref'], 'paid');
Subscriptions::sync(Store::get($sp['id']), 'cron');
$ren = Subscriptions::renewals($sp['id']);
$t('S6/S7 the first real charge after the trial is a renewal row (paid 25.00) and counts', array(count($ren), $ren[0]['gateway_ref'] ?? '', (int) ($ren[0]['amount_minor'] ?? 0), r2_d($sp)['paid']), array(1, $tx1, 2500, 1));
$sp = r2_pay(r2_create($db, r2_form('paypalcheckout', array('pay_setup_fee' => '5', 'pay_trial_days' => '7'))));
Efb_Test_Payout_Fake::paypal_renew($sp['gateway_sub_ref'], 'paid');
Subscriptions::sync(Store::get($sp['id']), 'cron');
$t('S7 a trial with a setup fee is unchanged: the setup fee is the first payment, the next charge a renewal', array((int) Store::get($sp['id'])['amount_minor'], count(Subscriptions::renewals($sp['id']))), array(500, 1));

/* ---- S8 ------------------------------------------------------------------- */
$G = Registry::get('stripecheckout');
$t('S8 the wire rule: ISK 5000 → 500000, UGX 7 → 700, MGA 500000 (5000.00) → 5000, MGA 500050 → null, EUR 1234 → 1234', array($G::to_wire(5000, 'ISK'), $G::to_wire(7, 'UGX'), $G::to_wire(500000, 'MGA'), $G::to_wire(500050, 'MGA'), $G::to_wire(1234, 'EUR')), array(500000, 700, 5000, null, 1234));
$t('S8 …and back: ISK 500000 → 5000, MGA 5000 → 500000', array($G::from_wire(500000, 'ISK'), $G::from_wire(5000, 'MGA')), array(5000, 500000));
$p = r2_create($db, r2_form('stripecheckout', array('paymentmethod' => 'charge'), 'isk', array('5000', '2500')));
$c = Efb_Test_Payout_Fake::get('stripe', $p['gateway_ref']);
$t('S8 a one-time ISK 5000 form: Stripe is asked for 500000 (5000 ISK), the payment stays 5000', array((int) $p['amount_minor'], (int) $c['amount']), array(5000, 500000));
$p = r2_pay($p);
$t('S8 …paid: Stripe\'s 500000 read back as 5000 (no amount mismatch)', array($p['status'], (int) $p['amount_minor']), array('paid', 5000));
$p = r2_create($db, r2_form('stripecheckout', array('paymentmethod' => 'charge'), 'mga', array('5000', '2500')));
$c = Efb_Test_Payout_Fake::get('stripe', $p['gateway_ref']);
$t('S8 a one-time MGA 5000 form: stored 500000 (2 decimals), Stripe asked for 5000 (zero-decimal)', array((int) $p['amount_minor'], (int) $c['amount'], r2_pay($p)['status']), array(500000, 5000, 'paid'));
$n0 = (int) $GLOBALS['wpdb']->get_var('SELECT COUNT(*) FROM wp_emsfb_pmt_');
$GLOBALS['efb_mails'] = array();
$r = r2_create($db, r2_form('stripecheckout', array('paymentmethod' => 'charge'), 'mga', array('5000.50', '2500')));
$t('S8 an MGA price with a fraction: refused before anything is stored, the owner told', array($r['success'] ?? null, (int) $GLOBALS['wpdb']->get_var('SELECT COUNT(*) FROM wp_emsfb_pmt_') - $n0, count($GLOBALS['efb_mails']) >= 1), array(false, 0, true));
$sp = r2_pay(r2_create($db, r2_form('stripecheckout', array('pay_setup_fee' => '1000'), 'isk', array('5000', '2500'))));
$rq = Efb_Test_Payout_Fake::get('stripe', $sp['gateway_ref'])['request'];
$t('S8 an ISK subscription: the renewal line 500000 and the setup-fee line 100000 at Stripe', array($rq['line_items'][0]['price_data']['unit_amount'], $rq['line_items'][1]['price_data']['unit_amount'], (int) $sp['amount_minor']), array('500000', '100000', 6000));
r2_stripe_renew($sp);
$ren = Subscriptions::renewals($sp['id']);
$t('S8 …its renewal invoice (500000 at Stripe) is a 5000 ISK renewal row', (int) ($ren[0]['amount_minor'] ?? 0), 5000);

/* ---- S9 ------------------------------------------------------------------- */
$t('S9 Stripe\'s billing periods: Jan 31 + 1 month = Feb 28/29, + 3 months = Apr 30, + 1 year = next Jan 31; a week = 7 days',
	array(gmdate('Y-m-d H:i', $G::period_end(gmmktime(10, 30, 0, 1, 31, 2027), 'month', 1)), gmdate('Y-m-d', $G::period_end(gmmktime(10, 30, 0, 1, 31, 2028), 'month', 1)), gmdate('Y-m-d', $G::period_end(gmmktime(10, 30, 0, 1, 31, 2027), 'month', 3)), gmdate('Y-m-d', $G::period_end(gmmktime(0, 0, 0, 1, 31, 2027), 'year', 1)), $G::period_end(1000, 'week', 2) - 1000),
	array('2027-02-28 10:30', '2028-02-29', '2027-04-30', '2028-01-31', 14 * 86400));
$sp = r2_pay(r2_create($db, r2_form('stripecheckout', array('paymentmethod' => 'day', 'pay_recur_count' => '3'))));
$fs = r2_stripe_sub($sp);
$t('S9 3 daily payments on Stripe: right after the first payment Stripe has cancel_at = the end of the 3rd day', array($fs['cancel_at'], r2_d($sp)['ends_at'] === null || r2_d($sp)['ends_at'] === $fs['cancel_at'], r2_events($sp, 'subscription_end_set')), array((int) $fs['billing_cycle_anchor'] + 3 * 86400, true, 1));
// No webhook and no daily check from now on: Stripe alone.
Efb_Test_Payout_Fake::stripe_renew($sp['gateway_sub_ref'], 'paid');
Efb_Test_Payout_Fake::stripe_renew($sp['gateway_sub_ref'], 'paid');
$fourth = Efb_Test_Payout_Fake::stripe_renew($sp['gateway_sub_ref'], 'paid');
$t('S9 without any read by EFB, Stripe takes payments 2 and 3, then ends (no 4th charge)', array($fourth, r2_stripe_sub($sp)['status']), array('', 'canceled'));
Subscriptions::sync(Store::get($sp['id']), 'cron');
$t('S9 the late read records 2 renewals; the subscription is canceled at Stripe', array(count(Subscriptions::renewals($sp['id'])), r2_d($sp)['status']), array(2, 'canceled'));
$sp = r2_pay(r2_create($db, r2_form('stripecheckout', array('pay_recur_count' => '6', 'pay_trial_days' => '14'))));
$fs = r2_stripe_sub($sp);
$t('S9 with a 14-day trial the end is 6 months after the trial\'s end', $fs['cancel_at'], $G::period_end((int) $fs['trial_end'], 'month', 6));
Efb_Test_Payout_Fake::stripe_set('sub', $sp['gateway_sub_ref'], array('cancel_at' => null)); // removed in Stripe's dashboard
Subscriptions::sync(Store::get($sp['id']), 'cron');
$t('S9 an end removed at Stripe is set again at the next read', array(r2_stripe_sub($sp)['cancel_at'], r2_events($sp, 'subscription_end_set')), array($G::period_end((int) $fs['trial_end'], 'month', 6), 2));
$sp = r2_pay(r2_create($db, r2_form('stripecheckout')));
$t('S9 a subscription until canceled gets no end date', r2_stripe_sub($sp)['cancel_at'], null);
$st = Efb_Test_Payout_Fake::state(); $st['refuse_cancel_at'] = 1; Efb_Test_Payout_Fake::save($st);
$sp = r2_pay(r2_create($db, r2_form('stripecheckout', array('pay_recur_count' => '4'))));
$st = Efb_Test_Payout_Fake::state(); $st['refuse_cancel_at'] = 0; Efb_Test_Payout_Fake::save($st);
$t('S9 Stripe briefly down when the end is set: logged, set at the next read', array(r2_events($sp, 'subscription_end_failed'), r2_stripe_sub($sp)['cancel_at'] === null), array(1, true));
Subscriptions::sync(Store::get($sp['id']), 'cron');
$t('S9 …set', r2_stripe_sub($sp)['cancel_at'] !== null, true);
// A gateway that cannot end by itself is not offered a count.
update_option('efb_mock_recur_opts', array('count' => 'efb'));
$codes = array_column(Registry::form_warnings(r2_form('efbmock', array('pay_recur_count' => '3'))), 'code');
$r = r2_create($db, r2_form('efbmock', array('pay_recur_count' => '3')));
$w = Registry::recurring_text('Test gateway', array('why' => 'recurring_count_efb'));
$t('S9 count "efb" only: builder error, create refused before anything is stored, the reason in words', array(in_array('pay_recurring_unsupported', $codes, true), $r['success'] ?? false, strpos($w, 'charged once more') !== false),
	array(true, false, true));
$t('S9 …the same gateway still runs a subscription until canceled', isset(r2_create($db, r2_form('efbmock'))['id']), true);
delete_option('efb_mock_recur_opts');

/* ---- S11 ------------------------------------------------------------------ */
$n0 = (int) $GLOBALS['wpdb']->get_var('SELECT COUNT(*) FROM wp_emsfb_pmt_');
$GLOBALS['efb_mails'] = array();
$r = r2_create($db, r2_form('paypalcheckout', array('pay_trial_days' => '7', 'pay_setup_fee' => '500'), 'huf', array('999.50', '500')));
$t('S11 PayPal HUF 999.50 a month, trial + setup fee 500 (today whole): refused before storing, owner told', array($r['success'] ?? null, (int) $GLOBALS['wpdb']->get_var('SELECT COUNT(*) FROM wp_emsfb_pmt_') - $n0, count($GLOBALS['efb_mails']) >= 1), array(false, 0, true));
$t('S11 a whole HUF renewal still works', isset(r2_create($db, r2_form('paypalcheckout', array('pay_trial_days' => '7', 'pay_setup_fee' => '500'), 'huf', array('999', '500')))['id']), true);

/* ---- S4 ------------------------------------------------------------------- */
require_once __DIR__ . '/../includes/payments/class-Emsfb-payment-legacy-migration.php';
if (is_readable(__DIR__ . '/../includes/payments/class-Emsfb-payment-recur-leftover.php')) require_once __DIR__ . '/../includes/payments/class-Emsfb-payment-recur-leftover.php';
$RL = 'Emsfb\Payments\Recur_Leftover';
$GLOBALS['efb_saved'] = array();
add_action('efb_form_saved', function ($id) { $GLOBALS['efb_saved'][] = (int) $id; });
$fx = json_decode(file_get_contents(__DIR__ . '/fixtures/s4-432-payment-forms.json'), true)['cases'];
$ids = array(); $raw = array();
$raw_of = function ($id) { return (string) $GLOBALS['wpdb']->get_var('SELECT form_structer FROM wp_emsfb_form WHERE form_id = ' . (int) $id); };
$row0 = function ($id) { $f = \Emsfb\Payments\Legacy_Migration::read_form($id); return $f['rows'][0]; };
$GLOBALS['wpdb']->query('DELETE FROM wp_emsfb_form'); // only the 4.3.2 fixtures
foreach ($fx as $k => $c) {
	$ids[$k] = $db->add_form($c['rows'], 'payment');
	$GLOBALS['wpdb']->update('wp_emsfb_form', array('form_name' => str_replace('"', '@efb@dq#', $c['name'])), array('form_id' => $ids[$k]));
	$raw[$k] = $raw_of($ids[$k]);
	if (!empty($c['subs'])) Store::insert(array('form_id' => $ids[$k], 'field_id' => 'pf', 'msg_id' => 0, 'track' => 'S4', 'gateway' => 'efbmock', 'mode' => 'test', 'kind' => 'subscription', 'amount_minor' => 2500, 'currency' => 'USD', 'quote' => '{}', 'attempt_key' => '00000000-0000-4000-8000-0000000000s4', 'gateway_ref' => 'mck_s4'));
	if (!empty($c['moved'])) update_option('emsfb_pay_legacy_migration', array('forms' => array($ids[$k] => array('status' => 'migrated', 'from' => 'stripe', 'to' => 'stripecheckout'))));
}
$A = $ids[0]; $I = $ids[8];
$t('S4 before: the leftover "month" of a 4.3.2 one-time form reads as a subscription', \Emsfb\Payments\Field::recurring_of($row0($A))['interval'] ?? null, 'month');
if (class_exists($RL)) $RL::maybe_run();
$got = array();
foreach ($fx as $k => $c) $got[$c['name']] = $raw_of($ids[$k]) === $raw[$k] ? 'same' : ($row0($ids[$k])['paymentmethod'] ?? '?');
$want = array_combine(array_column($fx, 'name'), array_column($fx, 'expect'));
$t('S4 the scan keeps only the leftover forms one-time (A, I); every other 4.3.2 form is untouched byte for byte', $got, $want);
$t('S4 …with the old value kept on the form (pay_recur_was) and Pricing charging once again', array($row0($A)['pay_recur_was'] ?? '', $row0($I)['pay_recur_was'] ?? '', \Emsfb\Payments\Field::recurring_of($row0($A))), array('month', 'day', null));
$bak = get_option('emsfb_pay_recur_bak_' . $A);
$t('S4 the original form text is in a backup that is not autoloaded, with version and date; no backup for untouched forms',
	array(is_array($bak) && $bak['raw'] === $raw[0], is_array($bak) && hash('sha256', $bak['raw']) === $bak['sha'], isset($bak['version'], $bak['at']), $GLOBALS['efb_autoload']['emsfb_pay_recur_bak_' . $A] ?? null, get_option('emsfb_pay_recur_bak_' . $ids[1], null)),
	array(true, true, true, 'no', null));
$t('S4 the form versions hear of the change (efb_form_saved) for A and I only', $GLOBALS['efb_saved'], array($A, $I));
$p = r2_create($db, $c0 = array_values(\Emsfb\Payments\Legacy_Migration::read_form($A)['rows']));
$t('S4 a visitor of form A pays once (one-time payment, 25.00)', array($p['kind'] ?? null, (int) ($p['amount_minor'] ?? 0)), array('one_time', 2500));
$after = array_map($raw_of, $ids); $bak1 = get_option('emsfb_pay_recur_bak_' . $A);
$again = class_exists($RL) ? array($RL::maybe_run(), $RL::run()) : null;
$t('S4 a second run changes nothing (no form, no backup, no event)', array($again[1] ?? 'x', array_map($raw_of, $ids) === $after, get_option('emsfb_pay_recur_bak_' . $A) === $bak1, count($GLOBALS['efb_saved'])), array(array(), true, true, 2));
ob_start(); if (class_exists($RL)) $RL::notice(); $html = ob_get_clean();
$t('S4 the owner sees both forms with a one-click "Make it a subscription" and "Keep one-time payments"',
	array(substr_count($html, 'name="form"'), strpos($html, 'Make it a subscription (every month)') !== false, strpos($html, 'Keep one-time payments') !== false, strpos($html, '<bdi>I Mollie') !== false),
	array(2, true, true, true));
$t('S4 "Make it a subscription" puts the interval back (the form is a subscription again)', array(class_exists($RL) ? $RL::restore($A) : '', $row0($A)['paymentmethod'], array_key_exists('pay_recur_was', $row0($A)), count($RL::pending())), array('ok', 'month', false, 1));
$t('S4 a second click (double click, back button) changes nothing and still says done', array($RL::restore($A), $row0($A)['paymentmethod'], count($GLOBALS['efb_saved'])), array('ok', 'month', 3));
$f = \Emsfb\Payments\Legacy_Migration::read_form($I); $f['rows'][0]['paymentmethod'] = 'charge'; unset($f['rows'][0]['pay_recur_was']);
$GLOBALS['wpdb']->update('wp_emsfb_form', array('form_structer' => str_replace('"', '\\"', json_encode($f['rows'], JSON_UNESCAPED_UNICODE))), array('form_id' => $I));
$edited = $raw_of($I);
$t('S4 a form the owner changed since is left as it is (nothing to restore), and leaves the list', array($RL::restore($I), $raw_of($I) === $edited, $RL::pending()), array('changed', true, array()));

/* ---- U2 (upgrade audit) ------------------------------------------------------ */
if (!defined('EMSFB_PLUGIN_VERSION')) define('EMSFB_PLUGIN_VERSION', '4.4.0');
$LM = 'Emsfb\Payments\Legacy_Migration';
$pkg = function ($ver, $subs) {
	$d = sys_get_temp_dir() . '/efb-u2-' . getmypid() . '-' . $ver . ($subs ? 's' : '');
	@mkdir($d . '/includes/payments', 0777, true);
	file_put_contents($d . '/emsfb.php', "<?php\n/**\n * Plugin Name:         Easy Form Builder\n * Version:             {$ver}\n */\n");
	if ($subs) file_put_contents($d . '/includes/payments/class-Emsfb-payment-subscriptions.php', "<?php\n");
	return $d;
};
$sub = method_exists($LM, 'subscription_ids') ? $LM::subscription_ids() : null;
$t('U2 the subscription forms: G (moved from the older Stripe field), A, D, E (new fields); not the older-field, one-time or field-less forms', $sub, array('moved' => array($ids[6]), 'other' => array($ids[0], $ids[3], $ids[4])));
$cur = array('Name' => 'Easy Form Builder', 'Version' => '4.4.0');
$h432 = $LM::downgrade_compare('<table></table>', $cur, array('Name' => 'Easy Form Builder', 'Version' => '4.3.2'));
$t('U2 Upload screen, installing 4.3.2 (a test build) over this: the subscription warning, by count, with "Move the forms back first"',
	array(strpos($h432, '1 subscription form would charge its payers only once') !== false, strpos($h432, '3 other subscription forms') !== false, strpos($h432, 'Move the forms back first') !== false), array(true, true, true));
foreach (array('4.3.1', '4.3.1.1') as $v) $t("U2 …{$v}: the same (and the older \"cannot show\" line); this release again and a newer one: nothing",
	array(strpos($LM::downgrade_compare('', $cur, array('Version' => $v)), 'charge its payers only once') !== false, strpos($LM::downgrade_compare('', $cur, array('Version' => $v)), 'versions before 4.4.0 cannot show') !== false, $LM::downgrade_compare('', $cur, array('Version' => '4.4.0')), $LM::downgrade_compare('', $cur, array('Version' => '4.4.1'))),
	array(true, true, '', ''));
$skin = new class { public $said = array(); public function feedback($m) { $this->said[] = $m; } };
$up = new stdClass(); $up->skin = $skin;
$old = $pkg('4.3.2', false); $new = $pkg('4.4.0', true);
$LM::downgrade_feedback($old, '', $up);
$n1 = count($skin->said);
$LM::downgrade_feedback($new, '', $up);
$t('U2 the upload itself: a 4.3.2 package without the recurring contract warns; a package of this release does not', array($n1, count($skin->said), strpos($skin->said[0] ?? '', 'only once') !== false), array(1, 1, true));
// QA round 4: the Upload screen's box and the upload's progress line take their own direction (dir="auto": numbers
// and full stops in place on fa_IR / ar); the sentences say "an older Easy Form Builder without subscription payments"
// (no version number, so it is right for a test build too), and the singular one has no stray colon nor "their".
$t('R4 the Upload screen\'s box: <p dir="auto">', strpos($h432, '<div class="notice notice-warning inline efb-pay-downgrade-warn"><p dir="auto">') !== false, true);
$t('R4 the progress line: <span dir="auto">…</span>', array(strpos($skin->said[0] ?? '', '<span dir="auto">') === 0, substr($skin->said[0] ?? '', -7)), array(true, '</span>'));
$one = $LM::recurring_text(array('moved' => array(1), 'other' => array()));
$two = $LM::recurring_text(array('moved' => array(1, 2), 'other' => array()));
$t('R4 the sentences name no cut-off the owner is on, the singular has no ": their"', array(strpos($one . $two, '4.4.0'), strpos($one, ': their'), strpos($one, 'their'), strpos($one, 'without subscription payments') !== false, strpos($two, 'without subscription payments') !== false), array(false, false, false, true, true));
foreach (array($old, $new) as $d) { @unlink($d . '/includes/payments/class-Emsfb-payment-subscriptions.php'); @unlink($d . '/emsfb.php'); @rmdir($d . '/includes/payments'); @rmdir($d . '/includes'); @rmdir($d); }

/* ---- S12 ------------------------------------------------------------------ */
Registry::get('mollie')->test_connection(Settings::load('mollie'), 'test'); // fills the methods list, as Save does
$ids = function ($info) { return array_map(function ($m) { return $m[0]; }, (array) $info['methods']); };
$all = $ids(Registry::public_info('mollie', array('currency' => 'EUR')));
$rec = $ids(Registry::public_info('mollie', \Emsfb\Payments\Frontend::info_ctx(r2_form('mollie')[0])));
$zero = $ids(Registry::public_info('mollie', \Emsfb\Payments\Frontend::info_ctx(r2_form('mollie', array('pay_trial_days' => '7'))[0])));
$t('S12 a one-time form keeps every method (bank transfer among them)', in_array('banktransfer', $all, true), true);
$t('S12 a recurring form lists only mandate methods (no bank transfer)', array(in_array('banktransfer', $rec, true), count($rec) > 0, array_diff($rec, \Emsfb\Payments\Mollie_Gateway::MANDATE_METHODS)), array(false, true, array()));
$t('S12 a free trial lists only card and PayPal', array_values(array_diff($zero, array('creditcard', 'paypal'))), array());

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
