<?php
/**
 * PayPal add-on, older checkout: a subscription counts as paid when PayPal says so.
 *
 *  1. subscription/activate: the subscription is read from PayPal; one of this order's own plan that is active makes the
 *     payments row and the waiting entry active; another plan, a changed plan, an unknown or a stopped one is refused;
 *  2. PayPal cannot be asked: the id is kept, nothing reads active, and the final submit asks again;
 *  3. final submit: an active row is paid; without one PayPal is asked; no subscription at all is unpaid; an older core
 *     that cannot pass the submitted rows keeps the entry as unverified; never "paid" on the browser's word;
 *  4. the browser asks again when the network fails and shows the reason when the subscription is refused.
 *
 * Run: php tests/test-addon-paypal-subscription-state.php
 */
namespace {
require __DIR__ . '/paypal-legacy-lib.php';
$db = $GLOBALS['wpdb'];
$PLAN = 'P-PLANONE0001';
$SUB = 'I-SUBONE0001';
$fresh = function () use ($db, $PLAN) {
	$GLOBALS['pp_down'] = false; $GLOBALS['pp_sleeps'] = 0;
	$db->pay = array(pp_row(array('payment_type' => 'subscription', 'plan_id' => $PLAN)));
	$db->msg = array(pp_msg('EFBTEST1', array('paymentmethod' => 'subscription', 'paymentIntent' => $PLAN, 'plan_id' => $PLAN, 'status' => 'pending', 'name' => 'Zahlung für "Ä"')));
};
$sub = function ($status, $plan, $more = array()) use ($SUB) { $GLOBALS['pp_routes'] = array("GET v1/billing/subscriptions/{$SUB}" => array('code' => 200, 'body' => json_encode(array('id' => $SUB, 'status' => $status, 'plan_id' => $plan) + $more))); };
$activate = function ($id = null, $track = 'EFBTEST1') use ($SUB) { return pp_call('handle_subscription_activate', array('subscriptionID' => $id === null ? $SUB : $id, 'trackid' => $track)); };
$saved = array('paymentmethod' => 'subscription', 'paymentIntent' => $PLAN, 'plan_id' => $PLAN);
$sent = array(array('type' => 'payment', 'subscription_id' => $SUB, 'paymentIntent' => $SUB));

/* 1. */
$fresh(); $sub('ACTIVE', $PLAN, array('plan_overridden' => false));
$r = $activate();
t('activate: an active subscription of the order\'s plan is accepted', array($r['success'] ?? null, $r['pending'] ?? null, $r['subscriptionID'] ?? null), array(true, false, $SUB));
t('activate: the payments row is active with its id', array($db->row(1)['status'], $db->row(1)['subscription_id']), array('active', $SUB));
$p = pp_msg_pay();
t('activate: the waiting entry reads active with the id, its other values are kept', array($p['status'], $p['subscription_id'], $p['plan_id'], $p['name']), array('active', $SUB, $PLAN, 'Zahlung für "Ä"'));
$r = $activate();
t('activate: asked again, the same answer without PayPal', array($r['success'] ?? null, $r['subscriptionID'] ?? null, pp_api()), array(true, $SUB, array()));
$no = function ($name, $r) use ($db) {
	t("activate: {$name} is refused, nothing reads active", array($r['success'] ?? null, $db->row(1)['status'], pp_msg_pay()['status']), array(false, 'pending', 'pending'));
};
foreach (array('SUSPENDED', 'CANCELLED', 'EXPIRED') as $st) { $fresh(); $sub($st, $PLAN); $r = $activate(); $no("a subscription that is {$st}", $r); }
t('activate: the refusal has a code and a sentence', array($r['code'] ?? null, strlen($r['m'] ?? '') > 20), array('pay_not_verified', true));
t('activate: … and is final: the page does not ask again', $r['again'] ?? null, false);
$fresh(); $sub('ACTIVE', 'P-PLANTWO0002'); $no('a subscription of another plan', $activate());
$fresh(); $sub('ACTIVE', $PLAN, array('plan_overridden' => true)); $no('a subscription with a changed plan', $activate());
$fresh(); $GLOBALS['pp_routes'] = array(); $no('a subscription PayPal does not know', $activate());
t('activate: … asked twice, and the page may ask once more', array($GLOBALS['pp_sleeps'], count(pp_api())), array(1, 2));
$fresh(); $GLOBALS['pp_routes'] = array(); $r = $activate();
t('activate: an unknown subscription is not kept on the order', array($r['again'] ?? null, $db->row(1)['subscription_id']), array(true, ''));
foreach (array(400, 422) as $c) { $fresh(); $GLOBALS['pp_routes'] = array("GET v1/billing/subscriptions/{$SUB}" => array('code' => $c, 'body' => '{"name":"INVALID_REQUEST"}')); $no("an id PayPal answers with {$c}", $activate()); }
foreach (array(401, 403, 408, 429, 500, 503) as $c) { $fresh(); $GLOBALS['pp_routes'] = array("GET v1/billing/subscriptions/{$SUB}" => array('code' => $c, 'body' => '{}')); $r = $activate(); t("activate: PayPal answers {$c}: the order is kept as pending", array($r['success'] ?? null, $r['pending'] ?? null, $db->row(1)['status'], $db->row(1)['subscription_id']), array(true, true, 'pending', $SUB)); }
$fresh(); $GLOBALS['pp_routes'] = array(); $GLOBALS['pp_wait'] = function () use ($sub, $PLAN) { $sub('ACTIVE', $PLAN); };
$r = $activate(); $GLOBALS['pp_wait'] = null;
t('activate: PayPal shows it a moment later: accepted', array($r['success'] ?? null, $r['pending'] ?? null, $db->row(1)['status']), array(true, false, 'active'));
$fresh(); $sub('APPROVAL_PENDING', $PLAN); $r = $activate();
t('activate: approved in the page, PayPal still says it waits: kept as pending with its id', array($r['success'] ?? null, $r['pending'] ?? null, $db->row(1)['status'], $db->row(1)['subscription_id'], pp_msg_pay()['status']), array(true, true, 'pending', $SUB, 'pending'));
t('… the final submit keeps the entry as unverified, never paid', pp_state($saved, $sent), 'unverified');
$fresh(); $sub('APPROVAL_PENDING', 'P-PLANTWO0002'); $no('a waiting subscription of another plan', $activate());
$fresh(); $sub('ACTIVE', $PLAN); $no('another reference', $activate(null, 'EFBTEST2'));
foreach (array('../../v1/x', 'I-' . str_repeat('A', 49), 'P-PLANONE0001', 'ORDER1AAAA', array('I-SUBONE0001')) as $bad) { $fresh(); $r = $activate($bad); $no(json_encode($bad), $r); t('activate: PayPal is not asked for ' . json_encode($bad), $GLOBALS['pp_calls'], array()); }

if (!class_exists('\\Emsfb\\Payments\\Service')) {
	eval('namespace Emsfb\\Payments; class Service { public static $n = 1000000; public static function rate_ok($b, $l) { return self::$n-- > 0; } }');
	$got = array();
	foreach (array('EFBTEST1', 'EFBTEST2') as $ref) {
		$fresh(); \Emsfb\Payments\Service::$n = 1;
		$no('a refused subscription', $activate('I-SUBTWO0002', $ref));
		$got[] = $activate('I-SUBTWO0002', $ref);
	}
	t('activate: the minute limit counts and answers alike for a waiting order and an unknown reference', array($got[0]['code'] ?? null, $got[0]), array('efb_rate_limited', $got[1]));
	\Emsfb\Payments\Service::$n = 1000000;
}

/* 2. */
$fresh(); $GLOBALS['pp_down'] = true;
$r = $activate();
t('PayPal cannot be asked: the id is kept, still pending', array($r['success'] ?? null, $r['pending'] ?? null, $db->row(1)['status'], $db->row(1)['subscription_id'], pp_msg_pay()['status']), array(true, true, 'pending', $SUB, 'pending'));
t('… the final submit keeps the entry as unverified', pp_state($saved, $sent), 'unverified');
$GLOBALS['pp_down'] = false; $sub('ACTIVE', $PLAN);
t('… and once PayPal answers it is paid, also without the browser\'s id', array(pp_state($saved, array()), $db->row(1)['status']), array('paid', 'active'));

/* 3. */
$fresh(); $sub('ACTIVE', $PLAN);
t('final submit without a subscription: unpaid', pp_state($saved, array()), 'unpaid');
t('final submit from an older core, no id known: unverified', pp_state($saved, null), 'unverified');
t('final submit with the id of a refused subscription: unpaid', (function () use ($sub, $PLAN, $saved, $sent) { $sub('SUSPENDED', $PLAN); return pp_state($saved, $sent); })(), 'unpaid');
$sub('ACTIVE', $PLAN);
t('final submit, the activation never arrived: PayPal is asked for the id sent, paid', array(pp_state($saved, $sent), $db->row(1)['subscription_id']), array('paid', $SUB));
$fresh(); $sub('APPROVED', $PLAN);
t('final submit of an approved subscription PayPal has not started: unverified', pp_state($saved, $sent), 'unverified');
foreach (array('cancelled', 'suspended', 'refunded') as $st) {
	$fresh(); $sub('ACTIVE', $PLAN); $db->pay[0]['status'] = $st;
	t("final submit of a {$st} subscription: unpaid", pp_state($saved, $sent), 'unpaid');
}
$fresh(); $db->pay = array(); $sub('ACTIVE', $PLAN);
t('without a payments row PayPal decides', array(pp_state($saved, $sent), pp_state($saved, array())), array('paid', 'unpaid'));

/* 4. */
$js = file_get_contents($dir . '/assets/js/paypal_efb.js');
$a = strpos($js, 'fun_paypal_btn_subscription_efb = async');
$part = substr($js, $a, strpos($js, 'async function activate_subscription_efb') - $a);
t('page: a subscription PayPal does not show yet is asked about again', (bool) preg_match('/d\.again && i < 2/', $part), true);
t('page: the refusal is read before the payment is added', array(strpos($part, "'pay_not_verified'") !== false, strpos($part, "'pay_not_verified'") < strpos($part, 'fun_add_payout_efb(')), array(true, true));

$core = file_get_contents(dirname(__DIR__) . '/includes/class-Emsfb-public.php');
t('core: the final submit passes the submitted rows to the add-on', (bool) preg_match("/legacy_payment_state_efb\\(\\\$saved_payment_content, (?:'paypal'|\\\$payment_gateway), \\(array\\) \\\$submitted_values\\)/", $core), true);
t_end();
}
