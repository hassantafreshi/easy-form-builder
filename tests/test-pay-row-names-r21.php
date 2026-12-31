<?php
/**
 * QA r21 O2 (decision 22): the payment box of an entry showed stored names ("paypalcheckout · paypal") and
 * "Status / Paid" in English on a Persian site. Emsfb\Payment_Row::names() gives the names a reader sees: the gateway
 * and the method as the add-on calls them (an add-on that is off: its name in the add-on list), the status in the
 * page's language with the words of the Payments list ("Paid" from the pack's "Success payment" until it has it).
 * A common method the add-on does not name (Stripe's "card") has a name of its own.
 * What nothing names stays as stored. The viewer's twin: tests/test-pay-row-names-r21.js.
 *
 * Run: php tests/test-pay-row-names-r21.php   (--json <locale> prints the map and the names, for the twin's test)
 */
require __DIR__ . '/pay-row-names-r21-lib.php';
use Emsfb\Payment_Row;

if (($argv[1] ?? '') === '--json') {
	$GLOBALS['efb_loc'] = $argv[2] ?? 'en_US';
	$ok = method_exists('\Emsfb\Payment_Row', 'names');
	$o = array('map' => $ok ? Payment_Row::names_map() : null, 'rows' => efb_r21_rows(), 'names' => array());
	foreach ($o['rows'] as $k => $r) $o['names'][$k] = $ok ? Payment_Row::names($r) : null;
	echo json_encode($o, JSON_UNESCAPED_UNICODE);
	exit(0);
}
$passed = 0; $failed = 0;
function t($name, $got, $want) {
	global $passed, $failed;
	if ($got === $want) { $passed++; echo "[PASS] $name\n"; return; }
	$failed++; echo "[FAIL] $name\n   expected " . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n   got      " . json_encode($got, JSON_UNESCAPED_UNICODE) . "\n";
}
if (!method_exists('\Emsfb\Payment_Row', 'names')) { t('Payment_Row::names() is there', false, true); echo "\nRESULTS: $passed passed, $failed failed\n"; exit(1); }
$rows = efb_r21_rows();
$n = function ($k, $loc = 'en_US') use ($rows) { $GLOBALS['efb_loc'] = $loc; $x = Payment_Row::names($rows[$k]); return $x['gateway'] . ' | ' . $x['method'] . ' | ' . $x['status']; };

// English
t('PayPal: the add-on\'s name, the method that says the same is not repeated', $n('paypal, paid'), 'PayPal |  | Paid');
t('Stripe: a common method the add-on does not name', $n('stripe, card, paid'), 'Stripe | Card | Paid');
t('Mollie: the method as the account lists it', $n('mollie, ideal, paid'), 'Mollie | iDEAL | Wero | Paid');
t('Mollie: refunded', $n('mollie, creditcard, refunded'), 'Mollie | Credit card | Refunded');
t('Mollie: a method the account no longer has', $n('mollie, a method the account no longer has'), 'Mollie | Sofort | Paid');
t('PayTabs: a method that is not offered now still has the add-on\'s name', $n('paytabs, mada (not offered now), partially refunded'), 'PayTabs | mada | Partially refunded');
t('PayTabs: "all" is a choice on the form, not a method that was paid with', $n('paytabs, all') . ' / ' . $n('xendit, any'), 'PayTabs |  | Pending / Xendit |  | Pending');
t('Paymob: its own names, also when no integration is set', $n('paymob, wallet (no integration set)') . ' / ' . $n('paymob, kiosk, pending'), 'Paymob | Mobile wallet | Paid / Paymob | Pay at a kiosk | Pending');
t('card brands as they are written (PayTabs and Tap keep them in lower case)', $n('paytabs, a card brand') . ' / ' . $n('tap, a card brand'), 'PayTabs | Visa | Paid / Tap | American Express | Paid');
t('Payplug (Oney), Stripe (a US bank account): not the id', $n('payplug, oney') . ' / ' . $n('stripe, a US bank account'), 'Payplug | 3x Oney | Paid / Stripe | ACH Direct Debit | Paid');
t('PayTabs: canceled', $n('paytabs, canceled'), 'PayTabs | Credit / debit card | Canceled');
t('ZarinPal: no method kept', $n('zarinpal, no method'), 'ZarinPal |  | Paid');
t('pending', $n('stripe, pending'), 'Stripe |  | Pending');
t('failed', $n('paypal, failed'), 'PayPal |  | Failed');
t('expired', $n('expired'), 'Mollie | iDEAL | Wero | Expired');
t('created', $n('created'), 'Mollie |  | Created');
t('authorized', $n('authorized'), 'Mollie | Credit card | Authorized');
t('an add-on that is off: its name in the add-on list', $n('omise, its add-on is off'), 'Omise | PromptPay | Paid');
t('a gateway and a method nothing knows: as stored', $n('a gateway nothing knows'), 'acmepay | bank_xfer | Expired');
t('a status of a later version: as stored', $n('a status of a later version'), 'PayPal |  | disputed');
t('a gateway named with markup: text, for the caller to escape', $n('a gateway named with markup'), '<b>Pay & Go</b> | <i>Card</i> | Paid');
t('a gateway whose method list fails keeps its name', $n('a gateway whose method list fails'), 'Broken | Card | Paid');
t('no gateway, no status: nothing', $n('no gateway, no status'), ' |  | ');
t('values that are not text: nothing', $n('values that are not text'), ' |  | ');
t('an object row reads like an array row', Payment_Row::names((object) $rows['mollie, ideal, paid']), Payment_Row::names($rows['mollie, ideal, paid']));
t('not a row at all', Payment_Row::names('x'), array('gateway' => '', 'method' => '', 'status' => ''));

// Persian and Arabic: the packs have "Status", "Failed", "Success payment", not "Paid"
t('fa: paid with the pack\'s own words', $n('paypal, paid', 'fa_IR'), 'PayPal |  | پرداخت موفق');
t('fa: failed', $n('paypal, failed', 'fa_IR'), 'PayPal |  | ناموفق');
t('fa: a status the pack has no words for stays in English, whole', $n('mollie, creditcard, refunded', 'fa_IR'), 'Mollie | Credit card | Refunded');
t('fa: pending with WordPress\' own word', $n('stripe, pending', 'fa_IR'), 'Stripe |  | در انتظار');
t('ar: pending is not the word WordPress has for a post ("awaiting review") but "waiting for confirmation"', $n('stripe, pending', 'ar'), 'Stripe |  | في انتظار التأكيد');
t('...nothing of WordPress\' admin pack stays loaded', $GLOBALS['efb_loaded'], array());
t('a language with the word for a post only: English, never "awaiting review"', $n('stripe, pending', 'he_IL'), 'Stripe |  | Pending');
t('ar: paid', $n('stripe, card, paid', 'ar'), 'Stripe | Card | نجح الدفع');
t('ar: failed', $n('paypal, failed', 'ar'), 'PayPal |  | فشل');
t('a pack that has "Paid" uses it', $n('paypal, paid', 'de_DE'), 'PayPal |  | Bezahlt');
t('de: pending, refunded', $n('stripe, pending', 'de_DE') . ' / ' . $n('mollie, creditcard, refunded', 'de_DE'), 'Stripe |  | Ausstehend / Mollie | Credit card | Erstattet');

// the list the viewer gets
$GLOBALS['efb_loc'] = 'fa_IR';
$map = Payment_Row::names_map();
t('the list: the labels of the box', array($map['t'], $map['p']), array('وضعیت', 'درگاه پرداخت'));
t('the list: every status of a payment, and an order that cost nothing', array_keys($map['s']), array('created', 'pending', 'authorized', 'paid', 'failed', 'canceled', 'expired', 'refunded', 'partially_refunded', 'free'));
t('the list: registered gateways by their own name, the others of the add-on list by theirs', array($map['g']['mollie'], $map['g']['omise'], $map['g']['stripecheckout'], isset($map['g']['acmepay'])), array('Mollie', 'Omise', 'Stripe', false));
t('the list: only real method ids, never "all"', array(array_keys($map['m']['mollie']), array_keys($map['m']['paytabs'])), array(array('ideal', 'creditcard'), array('creditcard', 'mada')));
t('Mollie account not connected any more: the common methods still have names', implode(' / ', array_map(function ($m) use ($rows) { return Payment_Row::names(array('paymentGateway' => 'omise', 'method' => $m))['method']; }, array('ideal', 'creditcard', 'directdebit', 'applepay', 'Card', ''))), 'iDEAL / Card / SEPA Direct Debit / Apple Pay / Card / ');
t('the list holds no secret: names only', (bool) preg_match('/^[\x20-\x7E\x{80}-\x{10FFFF}]*$/u', json_encode($map, JSON_UNESCAPED_UNICODE)) && array_keys($map) === array('g', 'm', 's', 't', 'p'), true);
$GLOBALS['efb_loc'] = 'en_US';
t('names() with a list given reads that list', Payment_Row::names($rows['paypal, paid'], array('g' => array('paypalcheckout' => 'PP'), 's' => array('paid' => 'OK'))), array('gateway' => 'PP', 'method' => '', 'status' => 'OK'));
t('a method that only repeats the gateway is not shown, whatever the gateway is called here', $n('zarinpal, the method says the gateway') . ' / ' . $n('stripe, card, paid'), 'ZarinPal |  | Paid / Stripe | Card | Paid');

// the Payments screens (list, details): the same names; a method that says the gateway is kept there (its own column)
t('Payments screens: the method\'s name', array_map(function ($x) { return method_exists('\Emsfb\Payment_Row', 'method') ? Payment_Row::method($x[0], $x[1]) : '(none)'; }, array(array('paypalcheckout', 'paypal'), array('paymob', 'kiosk'), array('paytabs', 'mastercard'), array('paytabs', 'all'), array('acmepay', 'bank_xfer'), array('mollie', ''))), array('PayPal', 'Pay at a kiosk', 'Mastercard', '', 'bank_xfer', ''));
$admin = file_get_contents(dirname(__DIR__) . '/includes/payments/class-Emsfb-payment-admin.php');
t('... no raw method id in the list or the details, one list of status words', array(preg_match("/esc_html\\( \\\$p\\['method'\\] \\)|=> \\\$p\\['method'\\]/", $admin), substr_count($admin, "__( 'Partially refunded'")), array(0, 0));

// stored rows are read only
$before = serialize($rows);
foreach ($rows as $r) Payment_Row::names($r);
t('rows are not changed', serialize($rows), $before);

echo "\nRESULTS: $passed passed, $failed failed\n";
exit($failed > 0 ? 1 : 0);
