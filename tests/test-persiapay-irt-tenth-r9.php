<?php
/**
 * QA r9 A4 (critic C1; decisions 22 and 23): the older Persia Pay field on a Toman (IRT) form sends ZarinPal the form's
 * numbers as rials, so a visitor who sees 250,000 Toman pays 250,000 Rial (25,000 Toman), a tenth. What a live form
 * charges is never changed silently:
 *  A  the automatic move to the new ZarinPal field leaves an IRT form alone (status toman_price, nothing written, final
 *     for the background run): the move used to turn its Toman prices into Rial prices without a word;
 *  B  an IRR form still moves as before;
 *  C  the owner's one click (Move now with keep_toman, REST payments/legacy-migration/migrate) switches it to the new
 *     field keeping Toman: visitors then pay the Toman prices shown; backup and rollback byte for byte;
 *  D  "Move now" without that choice does not change the form's currency either;
 *  E  builder Save: a warning on the old field of an IRT form names a choice, its price shown and what is charged;
 *  F  the visitor's pay box of an IRT form shows the amount ZarinPal charges (in rials), not the Toman total.
 *
 * Run: EFB_ADDONS_REPO=/path/to/vendores-efb php tests/test-persiapay-irt-tenth-r9.php
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
require_once __DIR__ . '/pay-test-db.php';
require_once __DIR__ . '/payout-fake-providers.php';
if (!defined('EMSFB_PLUGIN_URL')) define('EMSFB_PLUGIN_URL', 'https://site.example/wp-content/plugins/easy-form-builder/');
if (!defined('HOUR_IN_SECONDS')) define('HOUR_IN_SECONDS', 3600);
if (!defined('MINUTE_IN_SECONDS')) define('MINUTE_IN_SECONDS', 60);
if (!function_exists('delete_option')) { function delete_option($k) { unset($GLOBALS['opts'][$k]); return true; } }
if (!function_exists('get_current_user_id')) { function get_current_user_id() { return 1; } }
if (!function_exists('current_user_can')) { function current_user_can($c) { return !empty($GLOBALS['efb_can']); } }
if (!function_exists('get_setting_Emsfb')) { function get_setting_Emsfb($m = 'decoded') { return isset($GLOBALS['efb_settings']) ? $GLOBALS['efb_settings'] : null; } }
require_once __DIR__ . '/../includes/addon-contracts-functions-efb.php';
use Emsfb\Payments\Registry;
use Emsfb\Payments\Settings;
use Emsfb\Payments\Legacy_Migration as M;
use Emsfb\Payments\Readiness;
$t = 'efb_pay_t';
$F = 'Efb_Test_Payout_Fake';
if (!getenv('EFB_ADDONS_REPO') && !is_dir(dirname(__DIR__) . '/vendor/stripe')) { echo "[SKIP] the Stripe, PayPal and PersiaPay add-ons are missing: link them as vendor/<addon> or set EFB_ADDONS_REPO\n"; exit(0); } // QA r7 D2
$addons = getenv('EFB_ADDONS_REPO') ?: dirname((string) realpath(dirname(__DIR__) . '/vendor/stripe'));

require_once __DIR__ . '/../includes/class-Emsfb-builder-api.php';
efb_pay_test_load();
require_once __DIR__ . '/../includes/payments/class-Emsfb-payment-legacy-migration.php';
function mg_env($with = array('stripe', 'paypal', 'persiapay')) {
	global $addons;
	$GLOBALS['opts'] = array('emsfb_pro' => 3);
	$GLOBALS['efb_transients'] = $GLOBALS['efb_mails'] = $GLOBALS['efb_filters'] = $GLOBALS['efb_hooks'] = $GLOBALS['efb_actions_log'] = $GLOBALS['efb_cron'] = array();
	$db = $GLOBALS['wpdb'] = new EfbPayTestDb();
	$db->create_payment_tables();
	Registry::reset();
	Efb_Test_Payout_Fake::reset();
	add_filter('pre_http_request', array('Efb_Test_Payout_Fake', 'http'), 10, 3);
	foreach ($with as $a) require $addons . '/' . $a . '/routes-efb.php';
	foreach (array('Stripe_Keys_Efb', 'Paypal_Keys_Efb', 'PersiaPay_Keys_Efb') as $k) if (class_exists('\\Emsfb\\' . $k)) call_user_func(array('\\Emsfb\\' . $k, 'forget'));
	Registry::all();
	return $db;
}
/* The settings row of a site whose keys were never moved: the older Settings › Payments keys (placeholders). */
function mg_old_keys() {
	$GLOBALS['efb_settings'] = (object) array('stripePKey' => 'pk_test_' . str_repeat('EfbFake', 4), 'stripeSKey' => Efb_Test_Payout_Fake::stripe_key('test'),
		'paypalPKey' => Efb_Test_Payout_Fake::paypal_id(), 'paypalSKey' => Efb_Test_Payout_Fake::paypal_secret(), 'payToken' => Efb_Test_Payout_Fake::zarinpal_merchant());
}
function mg_form($type, $over = array(), $prices = null, $cur = null) {
	$persia = $type === 'persiaPay';
	$prices = $prices ?: ($persia ? array('250000', '125000') : array('25', '12.5'));
	$r0 = array_merge(array('type' => 'payment', 'formName' => 'Legacy ' . $type, 'getway' => $type, 'currency' => $cur ?: ($persia ? 'irr' : 'usd'), 'paymentmethod' => 'charge', 'email' => 'owner@example.test', 'trackingCode' => '1', 'steps' => 1, 'email_to' => 'em'), $persia ? array('persiaPay' => 'zarinPal') : array(), $over);
	return array(
		$r0,
		array('id_' => '1', 'type' => 'step', 'step' => 1, 'name' => 'Step'),
		array('id_' => 'em', 'type' => 'email', 'name' => 'Email', 'step' => 1, 'required' => 1),
		array('id_' => 'rad', 'type' => 'payRadio', 'name' => 'Ticket', 'step' => 1, 'required' => 1),
		array('id_' => 'o1', 'parent' => 'rad', 'type' => 'option', 'value' => 'Adult', 'price' => $prices[0]),
		array('id_' => 'o2', 'parent' => 'rad', 'type' => 'option', 'value' => 'Child', 'price' => $prices[1]),
		array('id_' => 'pf', 'type' => $type, 'elementId' => $type, 'name' => ucfirst($type), 'step' => 1),
	);
}
function mg_raw($db, $id) { return (string) $db->get_var('SELECT form_structer FROM wp_emsfb_form WHERE form_id = ' . (int) $id); }
function mg_rows($db, $id) { return json_decode(str_replace('\\"', '"', mg_raw($db, $id)), true); }


/* ---------------------------------------------------------------- A */
echo "\n=== A the automatic move leaves an IRT form alone\n";
$db = mg_env();
mg_old_keys();
$irt = $db->add_form(mg_form('persiaPay', array(), array('250000', '125000'), 'irt'), 'payment');
$raw = mg_raw($db, $irt);
$e = M::migrate_form($irt);
$t('A an IRT form of the old field: toman_price, not written, no backup', array($e['status'], mg_raw($db, $irt) === $raw, M::backup_get($irt)), array('toman_price', true, null));
$t('A final for the background run (not looked at again by every batch)', array(M::is_final(M::log_get($irt)), in_array($irt, M::pending(), true)), array(true, false));
/* ---------------------------------------------------------------- B */
$irr = $db->add_form(mg_form('persiaPay', array(), array('250000', '125000'), 'irr'), 'payment');
$t('B an IRR form still moves as before', M::migrate_form($irr)['status'], 'migrated');
/* ---------------------------------------------------------------- D */
$e = M::migrate_form($irt, 'admin', true);
$t('D "Move now" alone does not turn the Toman prices into Rial prices (still toman_price, not written)', array($e['status'], mg_raw($db, $irt) === $raw), array('toman_price', true));
/* ---------------------------------------------------------------- status */
$st = null;
foreach (M::status()['forms'] as $f) if ((int) $f['form_id'] === $irt) $st = $f;
$t('A the Payments screen row: toman_price, can be switched', array($st ? $st['status'] : '', $st ? $st['can_migrate'] : null), array('toman_price', true));
/* ---------------------------------------------------------------- C */
echo "\n=== C the owner's one click keeps Toman\n";
$GLOBALS['efb_can'] = true;
$req = new WP_REST_Request('POST');
$req->set_param('form_id', $irt);
$req->set_param('keep_toman', true);
$res = M::rest_migrate($req)->get_data();
$t('C REST migrate with keep_toman: moved', array($res['ok'], $res['entry']['status']), array(true, 'migrated'));
$pr = mg_rows($db, $irt);
$t('C the form keeps its Toman currency and uses the new ZarinPal field', array($pr[0]['currency'], $pr[6]['type'], isset($pr[0]['persiaPay'])), array('irt', 'zarinpalgate', false));
$qq = \Emsfb\Payments\Pricing::quote($pr, array(array('id_' => 'rad', 'id_ob' => 'o1', 'type' => 'payRadio', 'value' => 'Adult')), array('gateway' => 'zarinpalgate', 'field_id' => 'pf'));
$t('C a visitor now pays the 250,000 Toman shown (ZarinPal gets 250,000 with currency IRT)', array($qq['currency'], $qq['total_minor'], \Emsfb\Payments\Zarinpal_Gateway::rials($qq['total_minor'])), array('IRT', 25000000, 250000));
$t('C the original form is kept byte for byte and a rollback restores it', array(M::backup_get($irt)['raw'] === $raw, M::rollback($irt)['ok'], mg_raw($db, $irt) === $raw), array(true, true, true));
/* ---------------------------------------------------------------- E */
echo "\n=== E builder Save warns\n";
$mine = function ($form) { return array_values(array_filter(Registry::form_warnings($form), function ($w) { return $w['field_id'] === 'pf' && $w['code'] === 'pay_gw_legacy_toman'; })); };
$w = $mine(mg_form('persiaPay', array(), array('250000', '125000'), 'irt'));
$m = isset($w[0]) ? $w[0]['m'] : '';
$t('E IRT form with the old field: one legacy_toman warning at Save (a warning, Save works)', array(count($w), isset($w[0]) ? $w[0]['level'] : ''), array(1, 'warning'));
$t('E it names a choice, the Toman price shown and the Rial amount charged', strpos($m, 'Child') !== false && strpos($m, '125,000') !== false && preg_match('/IRR|Rial|ریال/u', $m) && preg_match('/Toman|تومان/u', $m) ? true : false, true);
echo "   words: {$m}\n";
$t('E an IRR form: no such warning', count($mine(mg_form('persiaPay', array(), array('250000', '125000'), 'irr'))), 0);
/* ---------------------------------------------------------------- F */
echo "\n=== F the visitor's pay box\n";
if (!defined('EMSFB_PLUGIN_VERSION')) define('EMSFB_PLUGIN_VERSION', '0');
if (!function_exists('wp_register_script')) { function wp_register_script() { return true; } }
if (!function_exists('wp_enqueue_script')) { function wp_enqueue_script() { return true; } }
require_once $addons . '/persiapay/class-Emsfb-persiapay-legacy.php';
$ctx = function ($cur) { return array('form_id' => '7', 'rndm' => 'r1', 'texts' => array('payAmount' => 'Amount', 'payment' => 'Pay', 'onetime' => 'One time'), 'currency' => $cur, 'mobile_col' => ''); };
$h_irt = \Emsfb\PersiaPay_Legacy_Efb::render(null, 'persiaPay', (object) array('id_' => 'pf'), $ctx('irt'));
$h_irr = \Emsfb\PersiaPay_Legacy_Efb::render(null, 'persiaPay', (object) array('id_' => 'pf'), $ctx('irr'));
$t('F IRT: the pay box total is the amount charged in rials (efb-pp-charged), not the form\'s Toman total', strpos($h_irt, 'efb-pp-charged') !== false && !preg_match('/class="[^"]*totalpayEfb[^"]*zp/', $h_irt), true);
$t('F IRR: the pay box is as before', strpos($h_irr, 'efb-pp-charged') === false && preg_match('/class="[^"]*totalpayEfb[^"]*zp/', $h_irr) === 1, true);
$t('F the Toman words come from core\'s translated phrase (data-toman), announced (role=status)', (bool) preg_match('/efb-pp-charged[^>]*data-toman="%s Toman"[^>]*role="status"/', $h_irt), true);

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
