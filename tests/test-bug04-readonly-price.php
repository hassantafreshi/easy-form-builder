<?php
/**
 * BUG-04 a (BUGS-FOUND row 120): a price field with its own "disabled" (read-only) setting that a logic rule
 * computes is charged. Before, the Conditional Logic add-on put every disabled field in ignored_fields (hidden +
 * disabled), so the computed total was dropped from the submission and Builder_Api::apply_server_prices() /
 * Pricing::quote() charged nothing for it.
 *
 * Now (logic add-on contract 1.2): a field's own "disabled" setting is READ-ONLY (read_only_fields): the visitor
 * cannot type in it, it is never required, and a value a rule writes there is kept and charged. Only a rule's
 * disable_field action (and hiding: a hidden field, a hidden step) ignores a field. On the submit path the
 * add-on lists a rule-written read-only field as enabled, so core's "no answer for a disabled field" check
 * accepts the server's own value (also on a core that predates this change); a value the browser invents for a
 * read-only field no rule writes is still refused there.
 *
 * Uses the real Emsfb_Logic_Validator (vendor/logic, EFB_LOGIC_VALIDATOR, or EFB_VENDORES_DIR; [SKIP]
 * without it), the real Builder_Api and Payments\Pricing. The browser half: node tests/test-bug04-readonly-price.js.
 *
 * Run: php tests/test-bug04-readonly-price.php
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
require __DIR__ . '/pay-test-db.php';
require __DIR__ . '/../includes/class-Emsfb-builder-api.php';
efb_pay_test_load();
use Emsfb\Payments\Pricing;
$t = 'efb_pay_t';

$vf = null;
foreach (array(getenv('EFB_LOGIC_VALIDATOR') ?: '', __DIR__ . '/../vendor/logic/logic/class-Emsfb-logic-validator.php', (getenv('EFB_VENDORES_DIR') ? getenv('EFB_VENDORES_DIR') . '/logic/logic/class-Emsfb-logic-validator.php' : dirname(__DIR__) . '/vendor/logic/logic/class-Emsfb-logic-validator.php')) as $f) {
	if ($f !== '' && is_readable($f)) { $vf = $f; break; }
}
if (!$vf) {
	echo "[SKIP] the Conditional Logic validator source was not found\n\nRESULTS: 0 passed, 0 failed\n";
	exit(0);
}
require_once $vf;

function bug04_form($total_extra = array(), $more_rules = array()) {
	$rules = array_merge(array(array('id' => 'calc', 'enabled' => true, 'priority' => 1,
		'conditions' => array('type' => 'group', 'operator' => 'AND', 'items' => array(array('type' => 'condition', 'source' => 'field', 'field_id' => 'guests', 'compare' => 'is_not_empty', 'value' => ''))),
		'actions' => array(array('type' => 'calculate', 'target' => 'total', 'value' => '{guests} * 5', 'decimals' => 2)))), $more_rules);
	return array(
		array('type' => 'payment', 'getway' => 'efbmock', 'currency' => 'usd', 'logic_rules' => $rules),
		array('type' => 'step', 'id_' => '1', 'step' => 1),
		array('id_' => 'guests', 'type' => 'number', 'name' => 'Guests', 'step' => 1, 'amount' => 2),
		array_merge(array('id_' => 'total', 'type' => 'prcfld', 'name' => 'Total', 'step' => 1, 'amount' => 3, 'disabled' => 1, 'required' => 1), $total_extra),
		array('id_' => 'note', 'type' => 'text', 'name' => 'Note', 'step' => 1, 'amount' => 4, 'disabled' => 1),
		array('id_' => 'pay', 'type' => 'efbmock', 'step' => 1, 'amount' => 5),
	);
}
function bug04_rule($id, $compare, $value, $action) {
	return array('id' => $id, 'enabled' => true, 'priority' => 5,
		'conditions' => array('type' => 'group', 'operator' => 'AND', 'items' => array(array('type' => 'condition', 'source' => 'field', 'field_id' => 'guests', 'compare' => $compare, 'value' => $value))),
		'actions' => array($action));
}
$guests = array('id_' => 'guests', 'id_ob' => 'guests_', 'type' => 'number', 'name' => 'Guests', 'value' => '3');
$v = new \Emsfb\Emsfb_Logic_Validator();
$v->set_environment(array('query' => array(), 'user' => array('logged_in' => false, 'roles' => array())));
$row_of = function ($rows, $id) { foreach ($rows as $r) if (is_array($r) && ($r['id_'] ?? '') === $id) return $r; return null; };

/* 1 The evaluation keeps read-only apart from ignored. */
$form = bug04_form();
$r = $v->evaluate($form, array($guests));
$t('1 a read-only (disabled setting) computed price field is not ignored', in_array('total', $r['ignored_fields'], true), false);
$t('1 it is listed as read-only, and still disabled for the page', array(in_array('total', (array) ($r['read_only_fields'] ?? array()), true), in_array('total', $r['disabled_fields'], true)), array(true, true));
$t('1 a read-only field is never required of the visitor (it was "required")', array(in_array('total', $r['required_fields'], true), in_array('total', $r['optional_fields'], true)), array(false, true));
$t('1 the rule computes 15.00', (string) ($r['values_map']['total'] ?? ''), '15.00');

/* 2 The submission keeps the server's computed row. */
$p = $v->prepare_submission($form, array($guests));
$row = $row_of($p['submitted_values'], 'total');
$t('2 prepare_submission keeps the computed total (15.00) in the answers', $row ? (string) $row['value'] : null, '15.00');
$t('2 for core\'s check it is enabled for this submission (core refuses answers of a disabled field)', array(in_array('total', $p['logic_result']['enabled_fields'], true), in_array('total', $p['logic_result']['disabled_fields'], true)), array(true, false));
$p2 = $v->prepare_submission($form, array($guests, array('id_' => 'total', 'type' => 'prcfld', 'value' => '1', 'price' => '1')));
$t('2 a lowered browser value is replaced by the server\'s 15', (string) ($row_of($p2['submitted_values'], 'total')['value'] ?? ''), '15.00');
$p3 = $v->prepare_submission($form, array($guests, array('id_' => 'note', 'type' => 'text', 'value' => 'invented')));
$t('2 a read-only field no rule writes stays disabled: core still refuses an answer the browser invents for it', array(in_array('note', $p3['logic_result']['disabled_fields'], true), in_array('note', $p3['logic_result']['enabled_fields'], true)), array(true, false));
$req = $v->validate_required_fields($form, $p['submitted_values'], $p['logic_result']);
$t('2 the required checks pass', $req['valid'], true);

/* 3 The server price (B7) and the framework quote charge it. */
list($rows, $err) = \Emsfb\Builder_Api::apply_server_prices(array($guests), $form);
$t('3 Builder_Api::apply_server_prices() charges the read-only total: 15', array($err, (string) ($row_of($rows, 'total')['price'] ?? '')), array(null, '15'));
$q = Pricing::quote($form, array($guests, array('id_' => 'total', 'type' => 'prcfld', 'value' => '1', 'price' => '1')), array('field_id' => 'pay'));
$t('3 Pricing::quote(): the payment amount is 15.00 (1500 minor)', $q['total_minor'] ?? $q, 1500);
$q = Pricing::quote($form, $p['submitted_values'], array('field_id' => 'pay'));
$t('3 Pricing::quote() on the prepared answers: 1500', $q['total_minor'] ?? $q, 1500);

/* 4 What logic hides (or disables by a rule) stays excluded. */
$hide = bug04_form(array(), array(bug04_rule('hide', 'gt', '5', array('type' => 'hide_field', 'target' => 'total'))));
$many = array_merge($guests, array('value' => '9'));
$r = $v->evaluate($hide, array($many));
$t('4 a read-only price field hidden by a rule is ignored', in_array('total', $r['ignored_fields'], true), true);
$q = Pricing::quote($hide, array($many, array('id_' => 'total', 'type' => 'prcfld', 'value' => '45')), array('field_id' => 'pay'));
$t('4 and not charged (no amount)', $q['error'] ?? $q['total_minor'], 'no_amount');
$q = Pricing::quote($hide, array($guests), array('field_id' => 'pay'));
$t('4 the same form with 3 guests (rule not matched) charges 15', $q['total_minor'] ?? $q, 1500);
$hidden_setting = bug04_form(array('hidden' => 1));
$t('4 a read-only field that is also hidden by its own setting is ignored', in_array('total', $v->evaluate($hidden_setting, array($guests))['ignored_fields'], true), true);
$dis = bug04_form(array('disabled' => 0), array(bug04_rule('dis', 'gt', '5', array('type' => 'disable_field', 'target' => 'total'))));
$r = $v->evaluate($dis, array($many));
$t('4 disable_field (a rule) still ignores the field, as documented', array(in_array('total', $r['ignored_fields'], true), in_array('total', (array) ($r['read_only_fields'] ?? array()), true)), array(true, false));
$q = Pricing::quote($dis, array($many), array('field_id' => 'pay'));
$t('4 and it is not charged', $q['error'] ?? $q['total_minor'], 'no_amount');
$en = bug04_form(array(), array(bug04_rule('en', 'gt', '5', array('type' => 'enable_field', 'target' => 'total'))));
$r = $v->evaluate($en, array($many));
$t('4 enable_field on a read-only field: neither read-only nor ignored', array(in_array('total', (array) $r['read_only_fields'], true), in_array('total', $r['ignored_fields'], true), in_array('total', $r['disabled_fields'], true)), array(false, false, false));

/* 5 Forms without the setting behave as before. */
$plain = bug04_form(array('disabled' => 0, 'required' => 0));
$r = $v->evaluate($plain, array($guests));
$t('5 an ordinary computed price field: not read-only (only the read-only note is), nothing ignored', array($r['read_only_fields'], $r['ignored_fields']), array(array('note'), array()));
$t('5 and charged 15 as before', Pricing::quote($plain, array($guests), array('field_id' => 'pay'))['total_minor'], 1500);
$p = $v->prepare_submission($plain, array($guests));
$t('5 enabled / disabled lists unchanged for it (empty)', array($p['logic_result']['enabled_fields'], $p['logic_result']['disabled_fields']), array(array(), array('note')));

/* 6 R25 (P2 review): a read-only field keeps no value a rule no longer writes. The browser held total=15 from an
 * earlier evaluation; the visitor then emptied "guests", so the rule does not fire. Before the fix the stale row
 * stayed, core held the field disabled and refused the whole submission ("Total" has an answer). */
$stale = array(array('id_' => 'guests', 'id_ob' => 'guests_', 'type' => 'number', 'name' => 'Guests', 'value' => ''), array('id_' => 'total', 'type' => 'prcfld', 'value' => '15.00', 'price' => '15'));
$p = $v->prepare_submission($form, $stale);
$t('6 R25 a stale value of a read-only field no rule wrote is dropped from the answers', $row_of($p['submitted_values'], 'total'), null);
$t('6 R25 the field stays disabled (core\'s check then finds no answer and accepts the submission)', array(in_array('total', $p['logic_result']['disabled_fields'], true), in_array('total', $p['logic_result']['enabled_fields'], true)), array(true, false));
$p = $v->prepare_submission($form, array($guests, array('id_' => 'note', 'type' => 'text', 'value' => 'invented')));
$t('6 R25 an answer the browser invents for a read-only field no rule writes is dropped too', $row_of($p['submitted_values'], 'note'), null);
$setv = bug04_form(array(), array(bug04_rule('fifty', 'is', '9', array('type' => 'set_value', 'target' => 'total', 'value' => '50'))));
$p = $v->prepare_submission($setv, array($many, array('id_' => 'total', 'type' => 'prcfld', 'value' => '50')));
$t('6 R25 a value the rule writes this time (equal to what the browser sent) is kept', (string) ($row_of($p['submitted_values'], 'total')['value'] ?? ''), '50');
$q = Pricing::quote($form, $stale, array('field_id' => 'pay'));
$t('6 R25 and the stale total is not charged', $q['error'] ?? $q['total_minor'], 'no_amount');

/* 7 R26 (P2 review): a read-only computed price inside a section a rule hides (F10-B) is not charged. The validator
 * ignores only the section's id; core expanded the hidden section on the submit path only, so the server price
 * charged the total of a section the visitor never saw (45.00 here). */
$sec_form = array(
	array('type' => 'payment', 'getway' => 'efbmock', 'currency' => 'usd', 'logic_rules' => array(
		array('id' => 'calc', 'enabled' => true, 'priority' => 1, 'conditions' => array('type' => 'group', 'operator' => 'AND', 'items' => array(array('type' => 'condition', 'source' => 'field', 'field_id' => 'guests', 'compare' => 'is_not_empty', 'value' => ''))),
			'actions' => array(array('type' => 'calculate', 'target' => 'total', 'value' => '{guests} * 5', 'decimals' => 2))),
		bug04_rule('hidesec', 'gt', '5', array('type' => 'hide_field', 'target' => 'sec')),
	)),
	array('type' => 'step', 'id_' => '1', 'step' => 1),
	array('id_' => 'guests', 'type' => 'number', 'name' => 'Guests', 'step' => 1, 'amount' => 2),
	array('id_' => 'base', 'type' => 'prcfld', 'name' => 'Base', 'step' => 1, 'amount' => 3),
	array('id_' => 'pay', 'type' => 'efbmock', 'step' => 1, 'amount' => 4),
	array('id_' => 'sec', 'type' => 'section', 'name' => 'Premium extras', 'step' => 1, 'amount' => 5),
	array('id_' => 'total', 'type' => 'prcfld', 'name' => 'Surcharge', 'step' => 1, 'amount' => 6, 'disabled' => 1),
);
$base5 = array('id_' => 'base', 'type' => 'prcfld', 'value' => '5', 'price' => '5');
list($rows, $err) = \Emsfb\Builder_Api::apply_server_prices(array($many, $base5), $sec_form);
$t('7 R26 9 guests hide the section: apply_server_prices() adds no row for the read-only total inside it', array($err, $row_of($rows, 'total')), array(null, null));
$q = Pricing::quote($sec_form, array($many, $base5), array('field_id' => 'pay'));
$t('7 R26 Pricing::quote() charges the typed base only (5.00 = 500 minor), not the hidden surcharge', $q['total_minor'] ?? $q, 500);
$q = Pricing::quote($sec_form, array($guests, $base5), array('field_id' => 'pay'));
$t('7 R26 3 guests (section shown): base 5 + surcharge 15 = 2000 minor', $q['total_minor'] ?? $q, 2000);

/* 8 What the owner put into a disabled field is an answer also where no rule writes: his value, whatever was sent. */
if (!class_exists('\\Emsfb\\_Public', false)) eval('namespace Emsfb; class _Public { private function disabled_default_rows_efb() {} }'); // the core that takes such a value
$own = bug04_form(array('value' => '20'));
foreach (array('left out' => array(), 'another one sent' => array(array('id_' => 'total', 'type' => 'prcfld', 'value' => '0')), 'as it is' => array(array('id_' => 'total', 'type' => 'prcfld', 'value' => '20'))) as $n => $r) {
	$p = $v->prepare_submission($own, array_merge(array(array('id_' => 'guests', 'type' => 'number', 'value' => '')), $r));
	$t("8 the owner's 20 in a disabled price: {$n}", $row_of($p['submitted_values'], 'total')['value'] ?? null, '20');
}
$p = $v->prepare_submission($own, array($guests));
$t('8 ... a rule that writes there comes first', (float) ($row_of($p['submitted_values'], 'total')['value'] ?? 0), 15.0);

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
