<?php
/**
 * QA r6 G1-4: ZarinPal takes Toman (IRT) natively. ZarinPal v4's request.json accepts currency IRR or IRT, so an IRT
 * form is sent whole tomans with currency IRT and verified with the same amount (amount shown = amount charged; never
 * a silent x10 into rials). IRT has its own min/max (500 / 200,000,000 toman); IRR forms are unchanged.
 * Runs against the fake ZarinPal (tests/payout-fake-providers.php): no network.
 *
 * Run: php tests/test-addon-zarinpal-irt.php
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
require_once __DIR__ . '/pay-test-db.php';
require_once __DIR__ . '/payout-fake-providers.php';
if (!defined('EMSFB_PLUGIN_URL')) define('EMSFB_PLUGIN_URL', 'https://site.example/wp-content/plugins/easy-form-builder/');
if (!function_exists('delete_option')) { function delete_option($k) { unset($GLOBALS['opts'][$k]); return true; } }
if (!function_exists('get_transient')) { function get_transient($k) { return isset($GLOBALS['efb_transients'][$k]) ? $GLOBALS['efb_transients'][$k] : false; } }
if (!function_exists('set_transient')) { function set_transient($k, $v, $t = 0) { $GLOBALS['efb_transients'][$k] = $v; return true; } }
if (!function_exists('delete_transient')) { function delete_transient($k) { unset($GLOBALS['efb_transients'][$k]); return true; } }
if (!function_exists('get_bloginfo')) { function get_bloginfo($k = '') { return 'Site'; } }
if (!defined('HOUR_IN_SECONDS')) define('HOUR_IN_SECONDS', 3600);
use Emsfb\Payments\Registry;
use Emsfb\Payments\Settings;
use Emsfb\Payments\Store;
use Emsfb\Payments\Service;
use Emsfb\Payments\Zarinpal_Gateway;
$t = 'efb_pay_t';
$F = 'Efb_Test_Payout_Fake';
$addons = getenv('EFB_ADDONS_REPO') ?: dirname((string) @readlink(__DIR__ . '/../vendor/stripe'));

require_once __DIR__ . '/../includes/class-Emsfb-builder-api.php';
efb_pay_test_load();
$GLOBALS['opts'] = array('emsfb_pro' => 3);
$GLOBALS['efb_transients'] = $GLOBALS['efb_mails'] = $GLOBALS['efb_http_log'] = $GLOBALS['efb_filters'] = $GLOBALS['efb_hooks'] = array();
$db = $GLOBALS['wpdb'] = new EfbPayTestDb();
$db->create_payment_tables();
Registry::reset();
Store::$now = null;
$F::reset();
add_filter('pre_http_request', array($F, 'http'), 10, 3);
require $addons . '/persiapay/routes-efb.php';
Registry::all();
$slug = 'zarinpalgate';
$g = Registry::get($slug);
Settings::load($slug)->apply($g->settings_schema(), array('merchant_id__test' => $F::zarinpal_merchant()), 'test');

function zi_form($cur, $prices) {
	return array(
		array('type' => 'payment', 'getway' => 'zarinpalgate', 'currency' => $cur, 'trackingCode' => '1', 'email' => 'owner@example.test', 'email_to' => 'em', 'formName' => 'Workshop'),
		array('type' => 'step', 'id_' => '1', 'step' => 1),
		array('id_' => 'em', 'type' => 'email', 'name' => 'Email', 'step' => 1),
		array('id_' => 'rad', 'type' => 'payRadio', 'name' => 'Ticket', 'step' => 1),
		array('id_' => 'ro1', 'parent' => 'rad', 'type' => 'option', 'value' => 'Adult', 'price' => $prices[0]),
		array('id_' => 'ro2', 'parent' => 'rad', 'type' => 'option', 'value' => 'Child', 'price' => $prices[1]),
		array('id_' => 'pf', 'type' => 'zarinpalgate', 'name' => 'Pay', 'step' => 1),
	);
}
function zi_create($db, $form) {
	$fid = $db->add_form($form, 'payment');
	$attempt = sprintf('%08x-%04x-4%03x-8%03x-%012x', mt_rand(), mt_rand(0, 65535), mt_rand(0, 4095), mt_rand(0, 4095), mt_rand());
	return Service::create(array('form_id' => $fid, 'form' => $form, 'rows' => array(array('id_' => 'em', 'type' => 'email', 'name' => 'Email', 'value' => 'payer@example.test'), array('id_' => 'rad', 'id_ob' => 'ro1', 'type' => 'payRadio', 'value' => 'x')),
		'field_id' => 'pf', 'attempt_key' => $attempt, 'method' => '', 'expected_minor' => null, 'page_url' => 'https://site.example/pay/', 'locale' => 'fa_IR', 'ip' => '203.0.113.7', 'payer_email' => 'payer@example.test', 'description' => '',
		'store_entry' => function ($rows) use ($db, $fid) {
			$id = $db->add_entry($fid, $rows, gmdate('Y-m-d H:i:s'), array('read_' => 2, 'track' => 'EFB' . mt_rand(10000, 99999)));
			return array('track' => $db->get_var('SELECT track FROM wp_emsfb_msg_ WHERE msg_id = ' . (int) $id), 'msg_id' => $id);
		}));
}
function zi_return($p) {
	$r = new WP_REST_Request('GET');
	foreach (array('gateway' => $p['gateway'], 'p' => $p['uid'], 's' => Service::sign($p['uid'], $p['gateway']), 'Authority' => $p['gateway_ref'], 'Status' => 'OK') as $k => $v) $r->set_param($k, $v);
	Service::handle_return($r);
}

$sup = $g->supports();
$t('1 ZarinPal lists Toman (IRT) next to IRR', array_values(array_intersect(array('IRR', 'IRT'), $sup['currencies'])), array('IRR', 'IRT'));
$t('1 IRT limits: 500 toman to 200,000,000 toman (minor units, exponent 2)', array($sup['min_minor']['IRT'] ?? null, $sup['max_minor']['IRT'] ?? null), array(50000, 20000000000));
$t('1 IRR limits unchanged', array($sup['min_minor']['IRR'], $sup['max_minor']['IRR']), array(499900, 200000000000));

// 2 an IRT form: 450,000 toman shown = 450,000 toman asked (currency IRT), verified with the same amount, paid.
$res = zi_create($db, zi_form('irt', array('450000', '250000')));
$t('2 an IRT payment is created (not currency_unsupported)', array($res['success'] ?? null, $res['code'] ?? ''), array(true, ''));
$p = isset($res['pay']['uid']) ? Store::find_by_uid($res['pay']['uid']) : array('gateway_ref' => '', 'id' => 0, 'amount_minor' => 0, 'currency' => '', 'gateway' => $slug, 'uid' => '');
$fk = $F::get('zarinpal', $p['gateway_ref']);
$t('2 the request asks for whole tomans with currency IRT (no x10 into rials)', array($fk['request']['amount'] ?? null, $fk['request']['currency'] ?? null), array(450000, 'IRT'));
$t('2 the payment keeps the shown amount and currency', array((int) $p['amount_minor'], $p['currency']), array(45000000, 'IRT'));
if ($p['gateway_ref'] !== '') { $F::update('zarinpal', $p['gateway_ref'], array('status' => 'PAID')); zi_return($p); }
$verify = array_values(array_filter($F::state()['log'], function ($l) { return $l['gw'] === 'zarinpal' && strpos($l['path'], 'verify.json') !== false; }));
$vb = $verify ? json_decode($verify[count($verify) - 1]['raw'], true) : array();
$now = $p['id'] ? Store::get($p['id']) : array('status' => '', 'amount_minor' => 0, 'currency' => '');
$t('2 verified with the same 450,000 toman; paid in IRT', array($vb['amount'] ?? null, $now['status'], (int) $now['amount_minor'], $now['currency']), array(450000, 'paid', 45000000, 'IRT'));

// 3 below the IRT minimum: refused before ZarinPal is asked
$asked = count(array_filter($F::state()['log'], function ($l) { return strpos($l['path'], 'request.json') !== false; }));
$res = zi_create($db, zi_form('irt', array('400', '100')));
$after = count(array_filter($F::state()['log'], function ($l) { return strpos($l['path'], 'request.json') !== false; }));
$t('3 400 toman is below the 500 toman minimum: below_min, ZarinPal not asked', array($res['success'] ?? null, $res['code'] ?? '', isset($res['pay']['uid']), $after - $asked), array(false, 'below_min', false, 0));

// 4 IRR stays as before: whole rials, currency IRR
$res = zi_create($db, zi_form('irr', array('250000', '125000')));
$p = Store::find_by_uid($res['pay']['uid']);
$fk = $F::get('zarinpal', $p['gateway_ref']);
$t('4 IRR unchanged: whole rials, currency IRR', array($fk['request']['amount'], $fk['request']['currency'], (int) $p['amount_minor'], $p['currency']), array(250000, 'IRR', 25000000, 'IRR'));

// 5 a fraction of a toman is never sent
$t('5 a fraction of a toman is refused (amount_problem), like a fraction of a rial', array(
	$g->amount_problem(4500050, 'IRT', Settings::load($slug)) !== null,
	$g->amount_problem(4500000, 'IRT', Settings::load($slug)),
	$g->amount_problem(4500050, 'IRR', Settings::load($slug)) !== null,
), array(true, null, true));

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
