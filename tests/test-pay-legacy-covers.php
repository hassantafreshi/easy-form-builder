<?php
/**
 * Final submit of an older gateway field (Stripe, PayPal, ZarinPal): what was paid is compared with the priced answers of
 * that submit (Pricing::covers(), Service::legacy_covered()).
 *
 *  1. the same answers, fewer answers and the providers' rounding are covered; more, or a higher amount, are not;
 *  2. the framework's fees, taxes and recurring settings are not part of these payments;
 *  3. a payment that does not cover them: the entry is kept, its payment reads "pending", the owner gets one mail;
 *  4. the submit handler does this for all three gateways, and a price field saved with the bill is not listed twice.
 *
 * Run: php tests/test-pay-legacy-covers.php
 */
define('ABSPATH', __DIR__ . '/');
$GLOBALS['mails'] = array();
function apply_filters($h, $v) { return $v; }
function add_filter() {} function add_action() {}
function __($s, $d = '') { return $s; }
function esc_html__($s, $d = '') { return $s; }
function get_bloginfo() { return 'Site'; }
function get_option($k, $d = false) { return $k === 'admin_email' ? 'owner@site.example' : $d; }
function wp_mail($to, $s, $b) { $GLOBALS['mails'][] = array($to, $s, $b); return true; }
$inc = dirname(__DIR__) . '/includes/payments/';
foreach (array('class-Emsfb-payment-money.php', 'payment-field-functions-efb.php', 'class-Emsfb-payment-pricing.php', 'class-Emsfb-payment-service.php') as $f) require_once $inc . $f;
$passed = 0; $failed = 0;
function t($name, $actual, $expected = true) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . json_encode($expected) . ', got ' . json_encode($actual) . "\n"; $failed++;
}
$form = function ($cur = 'usd', $row0 = array()) {
	return array(
		$row0 + array('type' => 'payment', 'currency' => $cur, 'paymentmethod' => 'charge', 'formName' => 'Shop'),
		array('id_' => 'rad', 'type' => 'payRadio', 'name' => 'Ticket'),
		array('id_' => 'r1', 'parent' => 'rad', 'type' => 'option', 'value' => 'Adult', 'price' => '25'),
		array('id_' => 'r2', 'parent' => 'rad', 'type' => 'option', 'value' => 'Child', 'price' => '12.5'),
		array('id_' => 'chk', 'type' => 'payCheckbox', 'name' => 'Extras'),
		array('id_' => 'c1', 'parent' => 'chk', 'type' => 'option', 'value' => 'Lunch', 'price' => '3.333'),
		array('id_' => 'tip', 'type' => 'prcfld', 'name' => 'Tip', 'milen' => '5', 'mlen' => '500'),
		array('id_' => 'pay', 'type' => 'stripe'),
	);
};
$adult = array('id_' => 'rad', 'type' => 'payRadio', 'id_ob' => 'r1', 'value' => 'Adult', 'price' => '25');
$child = array('id_' => 'rad', 'type' => 'payRadio', 'id_ob' => 'r2', 'value' => 'Child', 'price' => '12.5');
$lunch = array('id_' => 'chk', 'type' => 'payCheckbox', 'id_ob' => 'c1', 'value' => 'Lunch', 'price' => '3.333');
$tip = function ($v, $p = null) { return array('id_' => 'tip', 'type' => 'prcfld', 'id_ob' => 'tip_', 'value' => (string) $v, 'price' => (string) ($p === null ? $v : $p)); };
$email = array('id_' => 'em', 'type' => 'email', 'value' => 'a@b.example');
$has = method_exists('\Emsfb\Payments\Pricing', 'covers');
$c = function ($rows, $paid, $f = null) use ($form, $has) { return $has ? \Emsfb\Payments\Pricing::covers($f ?: $form(), $rows, $paid) : null; };

/* 1. */
t('the same answers are covered', $c(array($email, $adult, $tip(40)), 65));
t('… with the amount as text', $c(array($email, $adult, $tip(40)), '65.00'));
t('fewer or cheaper answers are covered', array($c(array($email), 65), $c(array($child), 25), $c(array($adult), 65)), array(true, true, true));
t('rounding: 28.333 paid as 28.33; KWD 28.330 for 28.333; JPY 28 for 28.333', array($c(array($adult, $lunch), 28.33), $c(array($adult, $lunch), 28.33, $form('kwd')), $c(array($adult, $lunch), 28, $form('jpy'))), array(true, true, true));
t('a higher typed amount is not covered', $c(array($email, $tip(500)), 5), false);
t('… nor when only its value says so', $c(array($tip(500, 5)), 5), false);
t('… nor in a second row of the same field', array($c(array($tip(5), array('id_ob' => 'x') + $tip(500)), 5), $c(array(array('id_ob' => 'x') + $tip(500), $tip(5)), 5)), array(false, false));
t('a choice that was not paid for is not covered', array($c(array($adult, $tip(5)), 5), $c(array($adult), 12.5)), array(false, false));
t('an amount out of its field\'s limits, or no number, is not covered', array($c(array($tip(9000)), 5), $c(array($tip(2)), 5), $c(array($tip('5x')), 5)), array(false, false, false));
$gift = array_merge($form(), array(array('id_' => 'gft', 'type' => 'payMultiselect', 'name' => 'Gifts'), array('id_' => 'g1', 'parent' => 'gft', 'type' => 'option', 'value' => 'Mug', 'price' => '3'), array('id_' => 'g2', 'parent' => 'gft', 'type' => 'option', 'value' => 'Pen', 'price' => '2')));
t('choices only the add-on can read (an older page) are left to it: the entry keeps the ones saved with the payment', $c(array(array('id_' => 'gft', 'type' => 'payMultiselect', 'value' => 'Mug,Pen')), 5, $gift));
t('no amount paid covers nothing priced', array($c(array($adult), 0), $c(array($adult), '')), array(false, false));
t('a currency that cannot be read is left to the add-on that priced it', $c(array($adult), 1, $form('')));
/* 2. */
t('fees, tax and trials of the framework are not asked of an older payment', $c(array($adult), 25, $form('usd', array('pay_fee_mode' => 'fixed', 'pay_fee_fixed' => '9', 'pay_tax_mode' => 'percent', 'pay_tax_rate' => '20', 'pay_setup_fee' => '50'))));
t('a subscription form compares one period', array($c(array($adult), 25, $form('usd', array('paymentmethod' => 'month', 'pay_setup_fee' => '50'))), $c(array($adult), 12.5, $form('usd', array('paymentmethod' => 'month')))), array(true, false));
/* 3. */
$pay = array('type' => 'payment', 'paymentGateway' => 'stripe', 'paymentIntent' => 'pi_1', 'paymentAmount' => 5, 'status' => 'active');
$lc = function ($f, $rows, $paid) use ($pay) { $GLOBALS['mails'] = array(); return method_exists('\Emsfb\Payments\Service', 'legacy_covered') ? \Emsfb\Payments\Service::legacy_covered($f, $rows, $pay, $paid, 'TRACK1') : null; };
t('covered: the payment row is unchanged and nobody is mailed', array($lc($form(), array($tip(5)), 5), $GLOBALS['mails']), array($pay, array()));
t('not covered: the row reads pending, the rest is kept', $lc($form(), array($tip(500)), 5), array('status' => 'pending') + $pay == $lc($form(), array($tip(500)), 5) ? $lc($form(), array($tip(500)), 5) : 'row changed');
t('… and the owner gets one mail with the entry, the payment and what was paid', array(count($GLOBALS['mails']), $GLOBALS['mails'][0][0] ?? null, strpos($GLOBALS['mails'][0][1] ?? '', 'does not match') !== false, strpos($GLOBALS['mails'][0][2] ?? '', 'TRACK1') !== false, strpos($GLOBALS['mails'][0][2] ?? '', 'pi_1') !== false, strpos($GLOBALS['mails'][0][2] ?? '', '5.00 USD') !== false), array(1, 'owner@site.example', true, true, true, true));
t('a form that cannot be read changes nothing', array($lc('', array($tip(500)), 5), $GLOBALS['mails']), array($pay, array()));
/* 4. */
$src = file_get_contents(dirname(__DIR__) . '/includes/class-Emsfb-public.php');
t('the submit handler compares the saved Stripe and PayPal rows and the verified ZarinPal one', array(strpos($src, 'Service::legacy_covered($form_structure_json, $submitted_values, $row, $paid, $payment_track_id) : $row;') !== false, strpos($src, '$saved_payment_content[$k] = $covered_efb($row, $row[\'paymentAmount\'] ?? 0);') !== false, strpos($src, 'persiaPay") $validated_items[] = $covered_efb($result, $amount);') !== false), array(true, true, true));
t('a price field saved with the bill replaces the one sent again', (bool) preg_match('/\$item\[\'type\'\] !== \'prcfld\' \|\| !in_array\(\$item\[\'id_\'\] \?\? \'\', \$paid_ids_efb, true\)/', $src));
echo "RESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
