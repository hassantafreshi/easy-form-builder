<?php
/**
 * A price field that Conditional Logic rules write: while no rule applies it costs what it would without the rule (closed:
 * the owner's value; open: the visitor's own amount, with the field's checks), as the page shows it; while one applies, what
 * the rule makes of it. A request that leaves out or forges the amount never pays less, and only the owner's form makes an
 * order free. Builder_Api::apply_server_prices() with the add-on's real engine, then Payments\Service::free() on it.
 *
 * Run: php tests/test-rule-price-unmatched.php  (needs the Conditional Logic add-on: vendor/logic or EFB_VENDORES_DIR)
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
$vf = null;
foreach (array(dirname(__DIR__) . '/vendor', getenv('EFB_VENDORES_DIR') ?: '') as $d) if ($vf === null && $d !== '' && is_readable("$d/logic/logic/class-Emsfb-logic-validator.php")) $vf = "$d/logic/logic/class-Emsfb-logic-validator.php";
if ($vf === null) { echo "[SKIP] the Conditional Logic add-on is not here\n"; exit(0); }
require __DIR__ . '/pay-test-db.php';
$db = efb_pay_env();
use Emsfb\Builder_Api;
use Emsfb\Payments\Service;
require_once dirname(__DIR__) . '/includes/class-Emsfb-builder-api.php';
require_once $vf;
$t = 'efb_pay_t';
$GLOBALS['opts']['emsfb_pro'] = 1;
if (!function_exists('get_efbFunction')) { class EfbRpFn { public function is_efb_pro($x) { return 1; } } function get_efbFunction() { return new EfbRpFn(); } }

$is = function ($f, $v, $c = 'is') { return array('type' => 'group', 'operator' => 'AND', 'items' => array(array('type' => 'condition', 'source' => 'field', 'field_id' => $f, 'compare' => $c, 'value' => $v))); };
$rule = function ($id, $cond, $type, $value = '', $target = 'amt') { return array('id' => $id, 'enabled' => true, 'priority' => 10, 'conditions' => $cond, 'actions' => array(array('type' => $type, 'target' => $target, 'value' => $value))); };
$form = function ($rules, $amt = array(), $more = array()) {
	$f = efb_pay_form();
	unset($f[6]['pf_fixed']);
	$f[0]['logic'] = '1';
	$f[0]['logic_rules'] = $rules;
	$f = array_values(array_filter($f, function ($r) { return !in_array($r['id_'] ?? '', array('rad', 'ro1', 'ro2'), true); }));
	return array_merge($f, array(array('id_' => 'car', 'type' => 'radio', 'name' => 'With car?'), array('id_' => 'cy', 'parent' => 'car', 'type' => 'option', 'value' => 'Yes'), array('id_' => 'cn', 'parent' => 'car', 'type' => 'option', 'value' => 'No'),
		array('id_' => 'n', 'type' => 'number', 'name' => 'People'), $amt + array('id_' => 'amt', 'type' => 'prcfld', 'name' => 'Your price', 'amount' => 9)), $more);
};
$car = function ($yes) { return array('id_' => 'car', 'id_ob' => $yes ? 'cy' : 'cn', 'type' => 'radio', 'value' => $yes ? 'Yes' : 'No'); };
$n = function ($v) { return array('id_' => 'n', 'type' => 'number', 'value' => $v); };
$amt = function ($v, $x = array()) { return $x + array('id_' => 'amt', 'type' => 'prcfld', 'value' => $v, 'price' => $v); };
$got = function ($f, $rows) {
	list($r, $e) = Builder_Api::apply_server_prices($rows, $f);
	if ($e !== null) return $e;
	$r = array_values(array_filter($r, function ($x) { return $x['id_'] === 'amt'; }));
	return $r ? array_sum(array_column($r, 'price')) : null;
};
$free = function ($f, $rows) { $r = Service::free(array('form' => $f, 'rows' => $rows, 'skip' => array(), 'payer_email' => '')); return isset($r['row']) ? 'free' : $r['code'] . (isset($r['total_minor']) ? ' ' . $r['total_minor'] : '') . (isset($r['field_id']) ? '@' . $r['field_id'] : ''); };
$shut = array('value' => '20', 'disabled' => 1);
$yes = $is('car', 'cy');

foreach (array('set_value' => array('50', 50), 'copy_value' => array('n', 3), 'calculate' => array('{n}*5', 15), 'clear_value' => array('', null)) as $type => $x) {
	$r = array($rule('r', $yes, $type, $x[0]));
	$t("$type, the rule applies: what it makes, whatever is sent", array($got($form($r), array($car(1), $n('3'), $amt('1'))), $got($form($r), array($car(1), $n('3'))), $got($form($r, $shut), array($car(1), $n('3'), $amt('1')))), array($x[1], $x[1], $x[1]));
	$t("$type, it does not, an open field: the visitor's own", array($got($form($r), array($car(0), $n('3'), $amt('35'))), $got($form($r, array('value' => '20')), array($car(0), $amt('35'))), $got($form($r), array($car(0)))), array(35, 35, null));
	$t("$type, it does not, a closed field: the owner's, also lowered or left out", array($got($form($r, $shut), array($car(0), $amt('20'))), $got($form($r, $shut), array($car(0), $amt('1'))), $got($form($r, $shut), array($car(0))), $got($form($r, $shut), array())), array(20, 20, 20, 20));
	$t("$type: never a free order then", array($free($form($r), array($car(0), $amt('35'))), $free($form($r, $shut), array($car(0), $amt('0'))), $free($form($r, $shut), array())), array('pay_needed 3500', 'pay_needed 2000', 'pay_needed 2000'));
}
$set = array($rule('r', $yes, 'set_value', '50'));
$t('a row the page writes back without a price has its value as the price', $got($form($set), array($car(0), array('id_' => 'amt', 'type' => 'prcfld', 'value' => '35'))), 35);
$t('the owner\'s value with a comma or in Persian digits', array($got($form($set, array('value' => '12,5') + $shut), array($car(0))), $got($form($set, array('value' => '۲۰') + $shut), array($car(0)))), array(12.5, 20));
$t('a closed field without a value: nothing, whatever is sent', $got($form($set, array('disabled' => '1')), array($car(0), $amt('7'))), null);
$t('required and typed: asked for its money, not for an amount', $free($form($set, array('required' => '1')), array($car(0), $amt('35'))), 'pay_needed 3500');
$t('required, 0, or left out: asked by name', array($free($form($set, array('required' => '1')), array($car(0), $amt('0'))), $free($form($set, array('required' => '1')), array($car(0)))), array('no_amount@amt', 'no_amount@amt'));
$t('Min and Max count again', array($free($form($set, array('milen' => '10', 'mlen' => '40')), array($car(0), $amt('5'))), $free($form($set, array('milen' => '10', 'mlen' => '40')), array($car(0), $amt('41')))), array('pwyw_out_of_range@amt', 'pwyw_out_of_range@amt'));
$t('the owner\'s own 0: free, and only while the rule applies', array($free($form(array($rule('r', $yes, 'set_value', '0')), $shut), array($car(1), $amt('20'))), $free($form(array($rule('r', $yes, 'set_value', '0')), $shut), array($car(0), $amt('0')))), array('free', 'pay_needed 2000'));

/* ---- opened by a rule ------------------------------------------------------- */
$en = array($rule('o', $yes, 'enable_field'), $rule('s', $is('n', '9'), 'set_value', '70'));
$t('Enable: open, the visitor\'s; closed, the owner\'s', array($got($form($en, $shut), array($car(1), $n('1'), $amt('44'))), $got($form($en, $shut), array($car(0), $n('1'), $amt('5')))), array(44, 20));
$t('... and what another rule writes wins in both', array($got($form($en, $shut), array($car(1), $n('9'), $amt('44'))), $got($form($en, $shut), array($car(0), $n('9'), $amt('5')))), array(70, 70));
$t('Enable that reads the amount itself: a forged one does not open it', $got($form(array($rule('o', $is('amt', '20'), 'enable_field'), $rule('s', $is('n', '9'), 'set_value', '70')), $shut), array($amt('1'))), 20);

/* ---- several rules, hidden, no result ---------------------------------------- */
$two = array($rule('a', $yes, 'set_value', '50'), $rule('b', $is('n', '4', 'gt'), 'calculate', '{n}*7'));
$t('two rules: the last that applies, else none', array($got($form($two), array($car(1), $n('5'), $amt('1'))), $got($form($two), array($car(1), $n('1'), $amt('1'))), $got($form($two), array($car(0), $n('1'), $amt('35')))), array(35, 50, 35));
$t('hidden or disabled by a rule: nothing', array($got($form(array($set[0], $rule('h', $is('n', '1'), 'hide_field')), $shut), array($car(0), $n('1'), $amt('20'))), $got($form(array($set[0], $rule('h', $is('n', '1'), 'disable_field'))), array($car(0), $n('1'), $amt('35')))), array(null, null));
$cap = array($rule('c', $is('amt', '100', 'gt'), 'set_value', '100'));
$t('a rule that reads the amount itself: 150 is 100, 60 stays 60', array($got($form($cap), array($amt('150'))), $got($form($cap), array($amt('60')))), array(100, 60));
$div = $form(array($rule('d', $yes, 'calculate', '10/{n}')), $shut);
$t('a formula without a result is refused by name, closed or open, and is no matter while it does not apply', array(Builder_Api::apply_server_prices(array($car(1), $amt('20')), $div)[1], Builder_Api::apply_server_prices(array($car(1), $amt('20')), $div)[2], $got($div, array($car(0)))), array('price_not_computable', array('amt'), 20));
$t('... the answer names the field', $free($div, array($car(1), $amt('20'))), 'price_not_computable@amt');
$t('rules that never settle are refused', $got($form(array($rule('l', $yes, 'calculate', '{amt}+1'))), array($car(1), $amt('5'))), 'price_not_computable');

echo "\nRESULTS: $passed passed, $failed failed\n";
exit($failed ? 1 : 0);
