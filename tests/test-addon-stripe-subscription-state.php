<?php
/**
 * Stripe add-on, older checkout: a subscription is saved as paid only when Stripe says its first payment was made.
 *
 *  1. card/add asks Stripe for an error when the first payment does not go through, and accepts only a subscription that
 *     is active (or in a trial); any other one is ended and nothing is stored; the visitor can try again;
 *  2. final submit: a saved subscription is paid unless its payments row says it was ended or refunded.
 *
 * Run: php tests/test-addon-stripe-subscription-state.php
 */
namespace {
require __DIR__ . '/stripe-legacy-lib.php';

/* 1. */
foreach (array('active', 'trialing') as $st) {
	list($a, $pub, $h) = sl_add(sl_form(), array(sl_ticket()), $st);
	t("card/add: {$st} is accepted", array($a['success'] ?? null, $a['transStat']->paymentIntent ?? null, $a['transStat']->status ?? null, $a['id'] ?? null), array(true, 'sub_1', 'active', 'TRACK1'));
	t("card/add: {$st}: the entry and the payments row are stored", array(count($pub->stubs), \Emsfb\StripePayment::$rows[0]['status'] ?? null, \Emsfb\StripePayment::$rows[0]['subscription_id'] ?? null), array(1, 'active', 'sub_1'));
}
t('card/add: Stripe is told to refuse a first payment that does not go through', $h->params['POST /v1/subscriptions']['payment_behavior'] ?? null, 'error_if_incomplete');
foreach (array('card_error', 'incomplete', 'incomplete_expired', 'past_due', 'unpaid', 'canceled', 'paused', '') as $st) {
	list($a, $pub, $h) = sl_add(sl_form(), array(sl_ticket()), $st);
	t('card/add: ' . json_encode($st) . ' is refused, nothing is stored, the visitor can try again', array($a['success'] ?? null, $a['payment_uncertain'] ?? null, strlen($a['m'] ?? '') > 20, $pub->stubs, \Emsfb\StripePayment::$rows), array(false, false, true, array(), array()));
	if ($st !== 'card_error') t('card/add: ' . json_encode($st) . ': the subscription is ended', in_array('DELETE /v1/subscriptions/sub_1', $h->calls, true), true);
}
// The visitor reads what it means: about the card, in core's words, when core has them; an unclear answer is never "try again".
eval('namespace Emsfb\\Payments; class Service { public static $say = ""; public static function message($c) { return self::$say ?: "why: " . $c; } } class Reasons { public static function from_text($t) { return strpos($t, "authentication") !== false ? "auth_failed" : ""; } }');
foreach (array('card_error' => 'why: declined', 'card_error_3ds' => 'why: auth_failed', 'incomplete' => 'why: declined') as $st => $say) {
	list($a) = sl_add(sl_form(), array(sl_ticket()), $st);
	t("card/add: {$st}: the reason and whether it is unclear", array($a['m'] ?? null, $a['payment_uncertain'] ?? null), array($say, false));
}
$GLOBALS['sl_texts'] = array('The payment could not be started and nothing was charged. Please try again.' => 'Nichts abgebucht.');
$said = function () { list($a) = sl_add(sl_form(), array(sl_ticket()), 'card_error'); return $a['m'] ?? null; };
$own = $said(); \Emsfb\Payments\Service::$say = 'Declined. You have not been charged.'; $had = $said();
unset($GLOBALS['sl_texts']); $en = $said(); \Emsfb\Payments\Service::$say = '';
t('card/add: a language without that sentence reads the one it has', array($own, $had, $en), array('why: declined', 'Nichts abgebucht.', 'Declined. You have not been charged.'));
foreach (array('lost', 'http_500') as $st) {
	list($a) = sl_add(sl_form(), array(sl_ticket()), $st);
	t("card/add: a subscription whose answer is unclear ({$st}) is reported as such", array($a['success'] ?? null, $a['payment_uncertain'] ?? null), array(false, true));
}
list($a) = sl_add(sl_form('charge'), array(sl_ticket()), 'lost');
t('card/add: a one-time payment that did not start was not charged', array($a['success'] ?? null, $a['payment_uncertain'] ?? null), array(false, false));
list($a) = sl_add(sl_form('charge'), array(sl_ticket()));
t('card/add: a one-time payment is unchanged', array($a['success'] ?? null, $a['client_secret'] ?? null, $a['transStat']->paymentAmount ?? null), array(true, 'pi_1_secret', 25));

/* 2. */
$state = function ($pay, $row = null) { $GLOBALS['wpdb']->row = $row; return \Emsfb\Stripe_Legacy_Efb::payment_state(null, array($pay + array('type' => 'payment', 'paymentGateway' => 'stripe')), 'stripe'); };
$sub = array('paymentmethod' => 'month', 'paymentIntent' => 'sub_1', 'status' => 'active');
t('final submit: a saved active subscription is paid', array($state($sub), $state($sub, array('id' => 1, 'status' => 'active'))), array('paid', 'paid'));
foreach (array('cancelled', 'refunded', 'failed') as $st) t("final submit: a {$st} subscription is unpaid", $state($sub, array('id' => 1, 'status' => $st)), 'unpaid');
t('final submit: a saved row without a started subscription is unpaid', array($state(array('status' => 'pending') + $sub), $state(array('paymentIntent' => '') + $sub)), array('unpaid', 'unpaid'));
t_end();
}
