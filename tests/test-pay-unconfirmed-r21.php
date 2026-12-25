<?php
/**
 * QA r21 (decisions 22, 23): the visitor has paid, but the site's own check of the payment gives no clear answer.
 *
 *  1. core's sentence for it (emsfb_pay_unconfirmed_text_efb()): not confirmed yet, nothing is lost, do not pay again,
 *     what to press. A language pack that lacks it says it with phrases it has; with no pack the English one stays whole;
 *  2. the older Persia Pay field says that sentence (in its own Persian on a Persian page) when ZarinPal cannot be
 *     asked, answers garbled, or gives no reference number, and never "try again" alone; a payment ZarinPal calls not
 *     paid (-51) reads "not completed" in the page's language; every other refusal stays as it was;
 *  3. the older PayPal field: a capture without a clear answer is settled by the order itself. Captured: paid, once.
 *     Unknown: code pay_uncertain with the phrase the older Stripe field has for this moment. Refused: PayPal's words as text.
 *
 * Run: php tests/test-pay-unconfirmed-r21.php   (parts 2 and 3 need vendor/persiapay and vendor/paypal)
 */
namespace Emsfb {
	function curl_init($u = null) { return 'ch'; }
	function curl_setopt($c, $o, $v) { return true; }
	function curl_exec($c) { return $GLOBALS['zp'][0]; }
	function curl_error($c) { return $GLOBALS['zp'][1]; }
	function curl_close($c) {}
}

namespace {
ini_set('error_log', '/dev/null');
$GLOBALS['efb_loc'] = 'en_US'; $GLOBALS['efb_po'] = array();
$AR = array(
	'Your card may have been charged, but the payment status could not be confirmed. Do not pay again. Keep this page open and contact the site administrator.' => 'AR-CHARGED.',
	'What you can do now' => 'AR-NOW', 'Previous' => 'AR-PREV', 'Send' => 'AR-SEND', 'Your payment has not been completed. Please pay before sending the form.' => 'AR-NOTPAID.',
);
function determine_locale() { return $GLOBALS['efb_loc']; }
function __($s, $d = null) { return $GLOBALS['efb_po'][$s] ?? $s; }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function esc_html__($s, $d = null) { return esc_html(__($s, $d)); }
function wp_get_list_item_separator() { return $GLOBALS['efb_loc'] === 'ar' ? '، ' : ', '; }
function emsfb_is_addon_compatible_efb() { return true; }

// the helpers of includes/functions.php, as they are
$src = (string) file_get_contents(__DIR__ . '/../includes/functions.php');
foreach (array('emsfb_phrase_or_existing_efb', 'emsfb_pay_unconfirmed_text_efb') as $f) {
	if (preg_match('/^\tfunction ' . $f . '\(.*?^\t}$/ms', $src, $m)) eval($m[0]);
}
$lib = (string) file_get_contents(__DIR__ . '/paypal-legacy-lib.php');
$lib = preg_replace('/^function (__|esc_html__)\(.*$/m', '', $lib); // this test's own, with a language pack
$tmp = sys_get_temp_dir() . '/efb-unconfirmed-' . getmypid() . '.php';
file_put_contents($tmp, str_replace('__DIR__', var_export(__DIR__, true), $lib));
require $tmp; unlink($tmp);

/* 1. */
$say = function ($loc, $po) { $GLOBALS['efb_loc'] = $loc; $GLOBALS['efb_po'] = $po; return function_exists('emsfb_pay_unconfirmed_text_efb') ? emsfb_pay_unconfirmed_text_efb() : ''; };
$EN = $say('en_US', array());
t('core, English: not confirmed yet, do not pay again, back and send', (bool) preg_match('/not confirmed yet.*nothing is lost.*do not pay again.*go back.*send/is', $EN), true);
t('core, English: no "try again"', stripos($EN, 'try again'), false);
t('core, a pack without the sentence: its own phrases, with what to press', $say('ar', $AR), 'AR-CHARGED. AR-NOW: «AR-PREV»، «AR-SEND».');
t('core, no pack at all: the English sentence whole', $say('ar', array()), $EN);
t('core, a pack that has it: that translation', $say('ar', $AR + array(html_entity_decode($EN, ENT_QUOTES, 'UTF-8') => 'AR-NEW')), 'AR-NEW');
t('core: the sentence is HTML-safe text', strpos($say('ar', array('Previous' => '<b>') + $AR), '<'), false);

/* 2. */
$zp = __DIR__ . '/../vendor/persiapay/zarinpal.php';
if (!is_readable($zp)) echo "[SKIP] vendor/persiapay is not here\n";
else {
	require_once $zp;
	$gate = new \Emsfb\zarinPalEFB();
	$verify = function ($loc, $po, $body, $err = '') use ($gate) { $GLOBALS['efb_loc'] = $loc; $GLOBALS['efb_po'] = $po; $GLOBALS['zp'] = array($body, $err); $r = $gate->validate_payment_zarinPal('{}'); return $r['errors']; };
	foreach (array('no answer' => array(false, 'Could not resolve host', 500), 'a page of HTML' => array('<html>502</html>', '', 500), 'an empty answer' => array('', '', 500), 'paid, without a reference number' => array('{"data":{"code":100,"ref_id":""},"errors":[]}', '', 600)) as $what => $c) {
		$e = $verify('en_US', array(), $c[0], $c[1]);
		t("Persia Pay, English, {$what}: core's sentence, still an error", array(strpos($e['message'], $EN === '' ? '-' : $EN), $e['code']), array(0, $c[2]));
		$e = $verify('ar', $AR, $c[0], $c[1]);
		t("Persia Pay, Arabic, {$what}: the pack's phrases", strpos($e['message'], 'AR-CHARGED. AR-NOW: «AR-PREV»، «AR-SEND».'), 0);
		$m = $verify('fa_IR', array(), $c[0], $c[1])['message'];
		t("Persia Pay, Persian, {$what}: not confirmed yet, do not pay again, send again", array(strpos($m, 'پرداخت شما هنوز تأیید نشده است') === 0, strpos($m, 'دوباره پرداخت نکنید') !== false, strpos($m, 'دوباره ارسال کنید') !== false, (bool) preg_match('/[A-Za-z]/', $m)), array(true, true, true, false));
	}
	$N51 = '{"data":[],"errors":{"code":-51,"message":"Session is not valid, session is not active paid try.","validations":[]}}';
	foreach (array('en_US' => array(array(), 'Your payment has not been completed. Please pay before sending the form.'), 'ar' => array($AR, 'AR-NOTPAID.'), 'fa_IR' => array($AR, 'AR-NOTPAID.')) as $loc => $c) {
		$e = $verify($loc, $c[0], $N51);
		t("Persia Pay, {$loc}, not paid (-51): \"not completed\" in the page's language, still refused", array($e['message'], $e['code']), array($c[1], -51));
	}
	$e = $verify('fa_IR', array(), '{"data":[],"errors":{"code":-50,"message":"Amounts <b>differ</b>"}}');
	t('Persia Pay, another refusal: ZarinPal\'s words as text, as before', $e['message'], 'Amounts &lt;b&gt;differ&lt;/b&gt;');
	t('Persia Pay, paid: no error', isset($verify('en_US', array(), '{"data":{"code":100,"ref_id":123},"errors":[]}')['message']), false);
}

/* 3. */
$GLOBALS['efb_loc'] = 'ar'; $GLOBALS['efb_po'] = $AR;
$db = $GLOBALS['wpdb']; $O = 'ORDER1AAAA'; $CAP = "POST v2/checkout/orders/{$O}/capture"; $GET = "GET v2/checkout/orders/{$O}";
$cap = function ($routes, $down = false) use ($db, $O) {
	$db->pay = array(pp_row(array('transaction_id' => $O))); $GLOBALS['pp_routes'] = $routes; $GLOBALS['pp_down'] = $down;
	$r = pp_call('handle_capture', array('orderID' => $O)); $GLOBALS['pp_down'] = false;
	return $r;
};
$issue = function ($i, $m) { return array('code' => 422, 'body' => json_encode(array('name' => 'UNPROCESSABLE_ENTITY', 'message' => $m, 'details' => array(array('issue' => $i))))); };
foreach (array('the answer is lost' => array('code' => 200, 'body' => ''), 'HTTP 502' => array('code' => 502, 'body' => '<html>502</html>'), 'captured by an earlier try' => $issue('ORDER_ALREADY_CAPTURED', 'x')) as $what => $a) {
	$r = $cap(array($CAP => $a, $GET => pp_order($O, 'COMPLETED', 'CAPTURE1BBBB')));
	t("PayPal, {$what}, but the order is captured: paid, with its capture id", array($r['success'], $r['captureID'] ?? '', $db->row(1)['status'], $db->row(1)['capture_id']), array(true, 'CAPTURE1BBBB', 'completed', 'CAPTURE1BBBB'));
	$r = $cap(array($CAP => $a, $GET => pp_order($O, 'COMPLETED', 'CAPTURE1BBBB', '1.00')));
	t("PayPal, {$what}, captured for another amount: never a completed payment", array($r['success'], $db->row(1)['status']), array(false, 'pending'));
	$r = $cap(array($CAP => $a, $GET => array('code' => 503, 'body' => '')));
	t("PayPal, {$what}, the order cannot be read: uncertain, the phrase of the older Stripe field", array($r['success'], $r['code'] ?? '', $r['m'], $db->row(1)['status']), array(false, 'pay_uncertain', 'AR-CHARGED.', 'pending'));
}
$r = $cap(array($CAP => $issue('INSTRUMENT_DECLINED', 'Declined <img src=x>'), $GET => pp_order($O, 'APPROVED')));
t('PayPal, declined: its reason as text, not "uncertain"', array($r['success'], $r['code'] ?? '', $r['m'], $db->row(1)['status']), array(false, '', 'Declined &lt;img src=x&gt;', 'pending'));
$r = $cap(array($CAP => array('code' => 502, 'body' => ''), $GET => pp_order($O, 'APPROVED')));
t('PayPal, no answer and the order is not captured: "not completed", nothing was charged', array($r['success'], $r['code'] ?? '', $r['m']), array(false, '', 'AR-NOTPAID.'));
t_end();
}
