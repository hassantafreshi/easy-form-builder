<?php
/**
 * A long form asks for its payment gateways once for each field type, not once for each row, and what it is told
 * stays the same: every payment field of an add-on that is off is named, filters keep their say, nothing is kept
 * for the next call.
 *
 * Run: php tests/test-pay-lookups.php
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
require __DIR__ . '/pay-test-db.php';
$db = efb_pay_env();
use Emsfb\Payments\Registry;
use Emsfb\Payments\Readiness;
use Emsfb\Payments\Frontend;
$t = 'efb_pay_t';

$types = array('text', 'email', 'option', 'select', 'radio', 'step', 'r_matrix', 'maps');
$rows = array(array('type' => 'payment', 'currency' => 'EUR', 'steps' => 1));
for ($i = 1; $i <= 600; $i++) $rows[] = array('id_' => 'f' . $i, 'type' => $types[$i % count($types)], 'name' => 'n' . $i);
$pay = $rows;
$pay[] = array('id_' => 'p1', 'type' => 'efbmock', 'pf_amount' => 'fixed', 'pf_fixed' => '10');
$pay[] = array('id_' => 'p2', 'type' => 'omise');
$pay[] = array('id_' => 'p3', 'type' => 'omise');

$n = 0; $cat = 0;
$count = static function ($all) use (&$n) { $n++; return $all; };
$counta = static function ($map) use (&$cat) { $cat++; return $map; };
add_filter('efb_payment_gateways', $count);
add_filter('efb_payment_gateway_addons', $counta);

$r = Readiness::of_form($pay, 7);
$t('readiness of a 600-row form: under 60 look-ups of the gateways (' . $n . ')', $n < 60, true);
$t('… and under 30 of the add-on list (' . $cat . ')', $cat < 30, true);
$off = array_values(array_filter($r['issues'], static function ($i) { return $i['code'] === 'pay_addon_inactive'; }));
$t('both fields of the add-on that is off are named', array(array_column($off, 'field_id'), array_column($off, 'gateway')), array(array('p2', 'p3'), array('omise', 'omise')));
$t('the form has a payment, is not ready, and the working field can be chosen', array($r['has_payment'], $r['ready'], in_array('p1', $r['gateways'], true)), array(true, false, true));

$n = 0;
$t('the gateway rows', array_column(Frontend::gateway_rows($pay), 'id_'), array('p1'));
$t('… with one look-up for each type (' . $n . ')', $n <= count($types) + 2, true);
$objs = array_map(static function ($x) { return (object) $x; }, $pay);
$t('… also for rows that are objects', array_map(static function ($x) { return $x->id_; }, Frontend::gateway_rows($objs)), array('p1'));
$n = 0;
$t('a form without a payment field has none', array(Readiness::has_payment($rows), Readiness::of_form($rows)['has_payment']), array(false, false));
$t('… with one look-up for each type and question (' . $n . ')', $n <= 2 * count($types), true);
$t('a payment field of an add-on that is off counts as one', Readiness::has_payment(array($rows[0], array('id_' => 'p2', 'type' => 'omise'))), true);
$t('strange rows are passed over', array(Readiness::has_payment(array($rows[0], array('type' => array('x')), 'x', null, array('type' => 5))), Frontend::gateway_rows(array($rows[0], array('type' => array('x')), 'x', null))), array(false, array()));

// Nothing is kept: a filter that takes the gateway away counts at the next call, and back again.
$GLOBALS['efb_filters']['efb_payment_gateways'] = array();
add_filter('efb_payment_gateways', static function ($all) { unset($all['efbmock']); return $all; });
$t('a gateway a filter takes away is gone at the next call', array(Registry::has('efbmock'), Frontend::gateway_rows($pay)), array(false, array()));
$GLOBALS['efb_filters']['efb_payment_gateways'] = array();
$t('… and is there again after it', array(Registry::has('efbmock'), count(Frontend::gateway_rows($pay))), array(true, 1));
add_filter('efb_payment_gateways', static function ($all) { $all['other'] = $all['efbmock']; $all['junk'] = 'x'; return $all; });
$t('a filter cannot add a gateway under a wrong name', Registry::slugs(), array('efbmock'));
$GLOBALS['efb_filters']['efb_payment_gateways'] = array();
$t('without a filter the registered ones are returned', Registry::slugs(), array('efbmock'));

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
