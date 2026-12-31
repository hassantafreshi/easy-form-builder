<?php
/**
 * An order that costs nothing, on the server (Payments\Service::free()): stored without a payment only when the stored form
 * and the answers say 0; whatever the request claims, a priced order is refused. The code of a coupon that covers it all
 * is used once, within its limits, and given back when nothing was stored. An earlier payment of the visit is asked about
 * first. The entry's row reads "Nothing to pay", never paid or pending. SQLite test db, mock gateway.
 *
 * Run: php tests/test-pay-free-order.php
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
require __DIR__ . '/pay-test-db.php';
$db = efb_pay_env();
use Emsfb\Payments\Coupons;
use Emsfb\Payments\Mock_Provider;
use Emsfb\Payments\Service;
use Emsfb\Payments\Store;
use Emsfb\Payment_Row;
require_once dirname(__DIR__) . '/includes/payments/class-Emsfb-payment-row.php';
$t = 'efb_pay_t';
$GLOBALS['opts']['emsfb_pro'] = 1;
Coupons::register();
if (!function_exists('get_efbFunction')) { class EfbFreeFn { public function is_efb_pro($x) { return 1; } } function get_efbFunction() { return new EfbFreeFn(); } }

$form = efb_pay_form();
$form[0]['pay_coupon'] = '1';
unset($form[6]['pf_fixed']);
$form[] = array('id_' => 'ro0', 'parent' => 'rad', 'type' => 'option', 'value' => 'Free ticket', 'price' => '0');
$names = array('ro0' => 'Free ticket', 'ro1' => 'Adult', 'ro2' => 'Child');
$rows = function ($ob, $more = array(), $mail = 'payer@example.test') use ($names) {
	$r = array(array('id_' => 'em', 'type' => 'email', 'value' => $mail));
	if ($ob) $r[] = array('id_' => 'rad', 'id_ob' => $ob, 'type' => 'payRadio', 'value' => $names[$ob], 'price' => '0');
	return array_merge($r, $more, array(array('type' => 'w_link', 'value' => 'https://site.example/p/', 'amount' => -1)));
};
$free = function ($rows, $f = null, $more = array()) use (&$form) { return Service::free($more + array('form' => $f ?: $form, 'rows' => $rows, 'skip' => array(), 'payer_email' => 'payer@example.test')); };
$is = function ($r) { return isset($r['row']) ? 'free' : $r['code'] . (isset($r['field_id']) ? '@' . $r['field_id'] : ''); };
$with = function ($i, $x) use (&$form) { $f = $form; $f[$i] = $x + $f[$i]; return $f; };

/* ---- only the server decides ----------------------------------------------- */
$a = $free($rows('ro0'));
$t('a free choice: no payment, the row says so', $a['row'] ?? null, array('id_' => 'payment', 'name' => 'payment', 'amount' => 0, 'type' => 'payment', 'status' => 'free', 'paymentAmount' => '0.00', 'paymentcurrency' => 'EUR'));
$t('a priced choice sent with price 0: a payment is needed', $is($free($rows('ro1'))), 'pay_needed');
$claims = array(array('id_' => 'payment', 'type' => 'payment', 'name' => 'payment', 'status' => 'free', 'paymentAmount' => '0', 'total' => 0), array('id_' => 'tt', 'type' => 'ttlprc', 'value' => '0'));
$t('... also with rows that claim it is free', $is($free($rows('ro1', $claims))), 'pay_needed');
$t('... and with the free choice beside it', $is($free($rows('ro1', array(array('id_' => 'rad', 'id_ob' => 'ro0', 'type' => 'payRadio', 'value' => 'Free ticket'))))), 'pay_needed');
$t('the id of a free choice with a priced name, the other way round, a choice the form does not have', array($is($free($rows('ro0', array(), 'x@example.test'))), $is($free(array(array('id_' => 'rad', 'id_ob' => 'ro9', 'type' => 'payRadio', 'value' => 'Free ticket'))))), array('free', 'invalid_selection@rad'));
$t('a required choice left out names it', $is($free($rows(''), $with(3, array('required' => '1')))), 'no_amount@rad');
$t('an optional choice left out', $is($free($rows(''))), 'free');
$p = $form; $p[] = array('id_' => 'amt', 'type' => 'prcfld', 'name' => 'Your price', 'required' => '1');
foreach (array('0', '0.00', '۰', '') as $v) $t("a required price of \"$v\" is asked for", $is($free($rows('ro0', array(array('id_' => 'amt', 'type' => 'prcfld', 'value' => $v))), $p)), 'no_amount@amt');
foreach (array('-5', 'NaN', '1e-9x', 'none') as $v) $t("a price of \"$v\" is never free", strpos($is($free($rows('ro0', array(array('id_' => 'amt', 'type' => 'prcfld', 'value' => $v))), $p)), '@amt') !== false, true);
$t('the sentence names the field that could not be priced', strpos($free($rows('ro0', array(array('id_' => 'amt', 'type' => 'prcfld', 'value' => '-5'))), $p)['m'], 'Your price: Invalid payment selection.'), 0);
$t('... a name with a tag in it is text', strpos($free($rows('ro0', array(array('id_' => 'amt', 'type' => 'prcfld', 'value' => '-5'))), array_replace($p, array(count($p) - 1 => array('name' => '<img src=x>Fee') + end($p))))['m'], '<') === false, true);
$t('a price left out', $is($free($rows('ro0'), $p)), 'no_amount@amt');
$t('a donation without an amount, and with 0', array($is($free($rows('ro0'), $with(6, array('pf_amount' => 'donation', 'pf_other' => '1')))), $is($free($rows('ro0', array(array('id_' => 'pf', 'type' => 'efbmock', 'value' => '0'))), $with(6, array('pf_amount' => 'donation', 'pf_other' => '1'))))), array('no_amount@pf', 'pwyw_out_of_range@pf'));
$t('the field\'s fixed amount is a payment', $is($free($rows('ro0'), $with(6, array('pf_fixed' => '2')))), 'pay_needed');
$t('a subscription is not free', $is($free($rows('ro0'), $with(0, array('paymentmethod' => 'month')))), 'pay_needed');
$t('no payment field that counts here', $is($free($rows('ro0'), null, array('skip' => array('pf')))), 'pay_needed');
foreach (array('stripe', 'paypal', 'persiaPay') as $old) {
	$f = $form; $f[6] = array('id_' => 'pf', 'type' => $old, 'name' => 'Pay', 'step' => 1);
	$t("the older $old field: a free and a priced choice", array($is($free($rows('ro0'), $f)), $is($free($rows('ro1'), $f))), array('free', 'pay_needed'));
}

/* ---- a coupon that covers everything --------------------------------------- */
foreach (array(array('code' => 'ALL', 'percent' => '100'), array('code' => 'HALF', 'percent' => '50'), array('code' => 'LAST', 'percent' => '100', 'max_uses' => '1'), array('code' => 'ONEPER', 'percent' => '100', 'per_email' => '1'), array('code' => 'GONE', 'percent' => '100', 'ends' => '2020-01-01')) as $c) Coupons::save($c + array('active' => '1'));
$used = function ($code) { $c = Coupons::find($code); return array((int) $c['used'], (int) $c['held']); };
$a = $free($rows('ro1'), null, array('coupon_code' => 'ALL'));
$t('a code for the whole order: the row keeps the code and what it took off', array($a['row']['pay_coupon'] ?? '', $a['row']['pay_discount'] ?? '', $a['row']['pay_subtotal'] ?? '', $a['coupon'] > 0), array('ALL', '25.00', '25.00', true));
$t('asking uses nothing', $used('ALL'), array(0, 0));
$t('spent once, kept', array(Coupons::spend($a['coupon'], $a['email']), Coupons::kept(), Coupons::kept(false), $used('ALL')), array('', null, null, array(1, 0)));
$t('spent, but the entry was not stored: given back', array(Coupons::spend($a['coupon'], $a['email']), Coupons::kept(false), $used('ALL')), array('', null, array(1, 0)));
$t('a free choice does not use the code', $free($rows('ro0'), null, array('coupon_code' => 'ALL'))['coupon'], 0);
$t('half off is a payment; an expired and an unknown code are refused', array($is($free($rows('ro1'), null, array('coupon_code' => 'HALF'))), $is($free($rows('ro1'), null, array('coupon_code' => 'GONE'))), $is($free($rows('ro1'), null, array('coupon_code' => 'NOPE')))), array('pay_needed', 'coupon_expired', 'coupon_invalid'));
$f = $form; $f[0]['pay_coupon'] = '';
$t('a form that takes no codes', $is($free($rows('ro1'), $f, array('coupon_code' => 'ALL'))), 'coupon_off');
$one = $free($rows('ro1'), null, array('coupon_code' => 'LAST')); $two = $free($rows('ro1'), null, array('coupon_code' => 'LAST'));
$t('the last use, asked for twice at once: one gets it', array(isset($one['row'], $two['row']), Coupons::spend($one['coupon'], 'a@example.test'), Coupons::kept(), Coupons::spend($two['coupon'], 'b@example.test'), $used('LAST')), array(true, '', null, 'coupon_used_up', array(1, 0)));
$id = Coupons::find('ONEPER')['id'];
$t('once per address (any case)', array(Coupons::spend($id, ''), Coupons::spend($id, 'Ann@example.test'), Coupons::kept(), Coupons::spend($id, 'ann@example.test '), Coupons::spend($id, 'bob@example.test'), Coupons::kept(false), Coupons::spend($id, 'bob@example.test'), Coupons::kept(), $used('ONEPER')), array('coupon_email_needed', '', null, 'coupon_email_used', '', null, '', null, array(2, 0)));
$t('... and it counts for a later payment with that code', Coupons::check('ONEPER', $form, 1, 'ann@example.test')['error'] ?? '', 'coupon_email_used');
$t('payments/create never starts one of 0', array(efb_pay_create($db, $rows('ro0'), array('form' => $form))['code'], $db->get_var("SELECT COUNT(*) FROM wp_emsfb_pmt_ WHERE amount_minor <= 0")), array('no_amount', 0));

/* ---- a payment this visit started before ------------------------------------ */
$r = efb_pay_create($db);
$ref = array('uid' => $r['pay']['uid'], 'sig' => $r['pay']['sig']);
$pm = Store::find_by_uid($ref['uid']);
Service::$request_prev = array('uid' => $ref['uid'], 'sig' => 'forged');
$t('a reference without its signature is nobody\'s', Service::free_after($pm['form_id']), null);
Service::$request_prev = $ref;
Mock_Provider::set_status($pm['gateway_ref'], 'paid');
$t('it was paid after all: said, no second entry', Service::free_after($pm['form_id'])['code'], 'pay_paid');
$r = efb_pay_create($db);
$pm = Store::find_by_uid($r['pay']['uid']);
Service::$request_prev = array('uid' => $r['pay']['uid'], 'sig' => $r['pay']['sig']);
$x = Service::free_after($pm['form_id']);
$t('still open: closed first, or the visitor is asked', $x === null ? Store::get($pm['id'])['status'] : $x['code'], $x === null ? 'canceled' : 'pay_wait');

/* ---- how it reads ------------------------------------------------------------ */
$t('mail and files: 0 and "Nothing to pay", with the code', array(Payment_Row::label($a['row'], 'en_US'), Payment_Row::plain($a['row']), Payment_Row::names($a['row'])['status']), array('€0.00 · Nothing to pay · ALL', '0.00 EUR', 'Nothing to pay'));
$t('a payment is not one of them', array(Payment_Row::is_free(array('type' => 'payment', 'status' => 'pending')), Payment_Row::is_free(array('type' => 'text', 'status' => 'free'))), array(false, false));

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
