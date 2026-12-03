<?php
/**
 * PAY00 §25.4 (P2-PAY-A): several gateways on one form, checked by the server, on the SQLite test db with two test
 * gateways (efbmock and efbmock2):
 *  - a form with one gateway field is unchanged (Free Plus and Pro);
 *  - with Pro the visitor may pay with either field; the payment row names the gateway of the chosen field;
 *  - a field that is not one of Readiness gateways (unknown id, a non-gateway field, a gateway that cannot take the
 *    form's currency) is refused with pay_unavailable before anything is stored, while the other gateway still works;
 *  - below Pro a form with two gateway fields is not ready (pay_multiple_fields), whatever the browser sends.
 *
 * Run: php tests/test-pay-multi.php
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
require __DIR__ . '/pay-test-db.php';
$db = efb_pay_env();
require_once __DIR__ . '/e2e-wp/mock2-gateway.php';
use Emsfb\Payments\Readiness;
use Emsfb\Payments\Registry;
use Emsfb\Payments\Service;
use Emsfb\Payments\Settings;
use Emsfb\Payments\Store;
$t = 'efb_pay_t';

// A third test gateway with keys that does not take the form's currency (EUR): unusable on this form.
class Efb_Mock3_Gateway extends \Emsfb\Payments\Mock2_Gateway {
	public function slug() { return 'efbmock3'; }
	public function supports() { return array('currencies' => array('USD')) + parent::supports(); }
}
add_action('efb_register_payment_gateways', function ($reg) { $reg->register(new \Emsfb\Payments\Mock2_Gateway()); $reg->register(new Efb_Mock3_Gateway()); });
Settings::load('efbmock2')->apply((new \Emsfb\Payments\Mock2_Gateway())->settings_schema(), array('api_key__test' => 'mock_test_SECOND1234', 'webhook_secret__test' => 'whs_unit_test_second', 'api_key__live' => 'mock_live_SECOND1234', 'webhook_secret__live' => 'whs_unit_live_second'), 'test');
Settings::load('efbmock3')->apply((new Efb_Mock3_Gateway())->settings_schema(), array('api_key__test' => 'mock_test_THIRD12345', 'webhook_secret__test' => 'whs_unit_test_third', 'api_key__live' => 'mock_live_THIRD12345', 'webhook_secret__live' => 'whs_unit_live_third'), 'test');
function mg_form($second = 'efbmock2') {
	$f = efb_pay_form();
	$f[] = array('id_' => 'pf2', 'type' => $second, 'name' => 'Pay by card', 'step' => 1);
	return $f;
}
function mg_create($db, $form, $field_id) {
	$fid = $db->add_form($form, 'payment');
	$before = (int) $db->get_var('SELECT COUNT(*) FROM wp_emsfb_msg_');
	$rows = array(array('id_' => 'em', 'type' => 'email', 'value' => 'payer@example.test'), array('id_' => 'rad', 'id_ob' => 'ro1', 'type' => 'payRadio', 'value' => 'Adult'), array('type' => 'w_link', 'value' => 'https://site.example/p/', 'amount' => -1));
	$attempt = sprintf('%08x-%04x-4%03x-8%03x-%012x', mt_rand(), mt_rand(0, 65535), mt_rand(0, 4095), mt_rand(0, 4095), mt_rand());
	$r = Service::create(array('form_id' => $fid, 'form' => $form, 'rows' => $rows, 'field_id' => $field_id, 'attempt_key' => $attempt, 'method' => $field_id === 'pf2' ? 'card' : 'ideal',
		'expected_minor' => null, 'page_url' => 'https://site.example/p/', 'locale' => 'en_US', 'ip' => '203.0.113.9', 'payer_email' => 'payer@example.test',
		'store_entry' => function ($rows) use ($db, $fid) {
			$id = $db->add_entry($fid, $rows, gmdate('Y-m-d H:i:s'), array('read_' => 2, 'track' => 'TRK' . mt_rand(10000, 99999)));
			return array('track' => $db->get_var('SELECT track FROM wp_emsfb_msg_ WHERE msg_id = ' . (int) $id), 'msg_id' => $id);
		}));
	$r['_stored'] = (int) $db->get_var('SELECT COUNT(*) FROM wp_emsfb_msg_') - $before;
	return $r;
}
function mg_err($r) { return !empty($r['success']) ? 'ok' : (isset($r['error']) ? $r['error'] : (isset($r['code']) ? $r['code'] : json_encode($r))); }
function mg_gw($r) { if (empty($r['success'])) return ''; $p = Store::find_by_uid($r['pay']['uid']); return $p ? $p['gateway'] : ''; }

/* ---- one gateway: unchanged ---------------------------------------------- */
$GLOBALS['opts']['emsfb_pro'] = 3; // Free Plus
$one = mg_create($db, efb_pay_form(), 'pf');
$t('one gateway field, Free Plus: the payment starts as before', mg_err($one), 'ok');
$t('one gateway field: Readiness lists that one field', Readiness::of_form(efb_pay_form(), 1)['gateways'], array('pf'));
$GLOBALS['opts']['emsfb_pro'] = 1; // Pro
$t('one gateway field, Pro: the payment starts as before', mg_err(mg_create($db, efb_pay_form(), 'pf')), 'ok');

/* ---- two gateways with Pro ----------------------------------------------- */
$r = Readiness::of_form(mg_form(), 1);
$t('two gateway fields, Pro: the form is ready and both fields can be chosen', array($r['ready'], $r['gateways']), array(true, array('pf', 'pf2')));
$a = mg_create($db, mg_form(), 'pf');
$b = mg_create($db, mg_form(), 'pf2');
$t('two gateway fields, Pro: either field takes the payment', array(mg_err($a), mg_err($b)), array('ok', 'ok'));
$t('the payment row names the chosen field\'s gateway', array(mg_gw($a), mg_gw($b)), array('efbmock', 'efbmock2'));
$x = mg_create($db, mg_form(), 'zz');
$t('a field id that is not on the form → pay_unavailable, nothing stored', array(mg_err($x), $x['_stored']), array('pay_unavailable', 0));
$x = mg_create($db, mg_form(), 'em');
$t('a field that is not a gateway (the e-mail field) → pay_unavailable, nothing stored', array(mg_err($x), $x['_stored']), array('pay_unavailable', 0));

/* ---- one of the two gateways cannot take payments ------------------------- */
$r = Readiness::of_form(mg_form('efbmock3'), 1);
$t('second gateway cannot take the form\'s currency: the form stays ready, only the first field can be chosen', array($r['ready'], $r['gateways']), array(true, array('pf')));
$x = mg_create($db, mg_form('efbmock3'), 'pf2');
$t('a forged request for that gateway → pay_unavailable, nothing stored', array(mg_err($x), $x['_stored']), array('pay_unavailable', 0));
$t('… while the other gateway still takes the payment', mg_err(mg_create($db, mg_form(), 'pf')), 'ok');
/* ---- below Pro ------------------------------------------------------------ */
$GLOBALS['opts']['emsfb_pro'] = 3;
$r = Readiness::of_form(mg_form(), 1);
$t('two gateway fields, Free Plus: not ready (pay_multiple_fields)', array($r['ready'], in_array('pay_multiple_fields', array_column($r['issues'], 'code'), true)), array(false, true));
$x = mg_create($db, mg_form(), 'pf');
$t('two gateway fields, Free Plus: refused (pay_not_ready) before anything is stored', array(mg_err($x), $x['_stored']), array('pay_not_ready', 0));

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
