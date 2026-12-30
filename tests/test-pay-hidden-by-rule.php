<?php
/**
 * A payment form whose rules hide the payment field ("I pay at the door"): the entry is an ordinary one, decided by the
 * server from the answers. Emsfb_Public::pay_fields_off_efb() on every kind of rule, and with the real rule check of the
 * Conditional Logic add-on when it is there. Whatever the page claims, a payment field that is not hidden is a payment.
 *
 * Run: php tests/test-pay-hidden-by-rule.php
 */
define('ABSPATH', __DIR__ . '/');
function add_action() {}
function add_filter() { return true; }
function add_shortcode() {}
function register_rest_route() {}
function get_efbFunction() { return null; }
function apply_filters($h, $v = null) { return $v; }
function do_action() {}
function is_admin() { return false; }
define('EMSFB_PLUGIN_DIRECTORY', dirname(__DIR__) . '/');
require dirname(__DIR__) . '/includes/class-Emsfb-public.php';

$passed = 0; $failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n"; $failed++;
}
$off = array('Emsfb\\_Public', 'pay_fields_off_efb');
$form = array(array('type' => 'payment'), array('id_' => 'q', 'type' => 'radio', 'step' => 1), array('id_' => 'e1', 'type' => 'payRadio', 'step' => 1), array('id_' => 'p1', 'type' => 'stripe', 'step' => 1), array('id_' => 'p2', 'type' => 'persiaPay', 'step' => 1));
$one = array($form[0], $form[1], $form[2], $form[3]);
t('no rules: a payment', $off($one, array()), false);
t('nothing hidden: a payment', $off($one, array('hidden_fields' => array(), 'ignored_fields' => array())), false);
t('the payment field hidden: no payment', $off($one, array('hidden_fields' => array('p1'), 'ignored_fields' => array('p1'))), true);
t('its step hidden (only in ignored_fields): no payment', $off($one, array('hidden_fields' => array(), 'ignored_fields' => array('e1', 'p1'))), true);
t('its step jumped over: no payment', $off($one, array('skipped_fields' => array('p1'))), true);
t('only the priced field hidden: a payment', $off($one, array('hidden_fields' => array('e1'), 'ignored_fields' => array('e1'))), false);
t('the payment field only disabled by a rule: a payment', $off($one, array('hidden_fields' => array(), 'ignored_fields' => array('p1'), 'disabled_fields' => array('p1'))), false);
t('one of two payment fields hidden: a payment', $off($form, array('hidden_fields' => array('p1'))), false);
t('both hidden (any spelling of the type): no payment', $off($form, array('hidden_fields' => array('p1', 'p2'))), true);
t('a form without a payment field: a payment form stays one', $off(array($form[0], $form[1]), array('hidden_fields' => array('q'))), false);
t('odd values: a payment', array($off(null, array('hidden_fields' => array('p1'))), $off($one, null), $off($one, array('hidden_fields' => 'x', 'ignored_fields' => array(array('p1'))))), array(false, false, false));

$v = dirname(__DIR__) . '/vendor/logic/logic/class-Emsfb-logic-validator.php';
if (is_file($v)) {
	require_once $v;
	$f = $one;
	$f[0] += array('logic' => '1', 'logic_rules' => array(array('id' => 'r1', 'name' => 'r1', 'scope' => 'field', 'enabled' => true, 'priority' => 10, 'stop_processing' => false,
		'conditions' => array('type' => 'group', 'operator' => 'AND', 'items' => array(array('type' => 'condition', 'source' => 'field', 'field_id' => 'q', 'compare' => 'is', 'value' => 'o1'))),
		'actions' => array(array('type' => 'show_field', 'target' => 'p1'), array('type' => 'show_field', 'target' => 'e1')))));
	$f[] = array('id_' => 'o1', 'parent' => 'q', 'type' => 'option', 'value' => 'Now');
	$f[] = array('id_' => 'o2', 'parent' => 'q', 'type' => 'option', 'value' => 'At the door');
	$ask = function ($opt, $txt, $more = array()) use ($f, $off) {
		$r = (new \Emsfb\Emsfb_Logic_Validator())->prepare_submission($f, array_merge(array(array('id_' => 'q', 'type' => 'radio', 'id_ob' => $opt, 'value' => $txt)), $more));
		return array(!empty($r['is_conditional']), $off($f, $r['logic_result']));
	};
	t('real rules: "At the door" needs no payment', $ask('o2', 'At the door'), array(true, true));
	t('real rules: "Now" is a payment', $ask('o1', 'Now'), array(true, false));
	t('real rules: "Now" with rows that claim the field is hidden stays a payment', $ask('o1', 'Now', array(array('id_' => 'p1', 'type' => 'stripe', 'value' => ''), array('id_' => 'hidden_fields', 'type' => 'text', 'value' => 'p1'))), array(true, false));
} else echo "[SKIP] the Conditional Logic add-on is not here\n";
echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
