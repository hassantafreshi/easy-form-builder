<?php
/**
 * PAY00 sub-task J: the capability registry (efb_var.capabilities / capabilities_efb()) and the
 * PHP field templates for AutoPilot / SitePilot.
 *  - field:<slug> per registered gateway (Free Plus), setting:pay_style / pay_pwyw /
 *    pay_delayed_actions (Free Plus) and pay_style_mobile (Pro), with their form keys;
 *  - payment_gateways: configured test/live, mode, methods, supports, and never a key;
 *    payment_keys.<slug> = configured in the current mode; the payments marker;
 *  - field_templates('efbmock'): one gateway row and form_patch {type, getway, currency};
 *    field_templates('mollie') without its add-on → addon_required;
 *  - the seven gateway add-ons are Free Plus in functions.php and in the builder's JS twin;
 *  - on Free, field:efbmock is not available_now (reason plan).
 *
 * Run: php tests/test-pay-capabilities.php
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
require __DIR__ . '/pay-test-db.php';
$db = efb_pay_env();
$t = 'efb_pay_t';
use Emsfb\Builder_Api;
$cap = Builder_Api::capabilities(array('package' => 3, 'settings' => (object) array()));
$f = $cap['features'];
$t('field:efbmock is Free Plus, available on Free Plus', array($f['field:efbmock']['package'], $f['field:efbmock']['available_now']), array('free_plus', true));
$t('...with its form_patch', $f['field:efbmock']['form_patch'], array('type' => 'payment', 'getway' => 'efbmock'));
$t('setting:pay_style / pay_pwyw / pay_delayed_actions Free Plus, pay_style_mobile Pro', array($f['setting:pay_style']['package'], $f['setting:pay_pwyw']['package'], $f['setting:pay_delayed_actions']['package'], $f['setting:pay_style_mobile']['package']), array('free_plus', 'free_plus', 'free_plus', 'pro'));
$t('pay_delayed_actions lists the pay_act_* keys', in_array('pay_act_admin_mail', $f['setting:pay_delayed_actions']['form_keys'], true), true);
// P2-PAY-A: discount codes and several gateways are Pro; tax and fees, receipts and the CSV Free Plus.
$t('P2-PAY-A: pay_coupons / pay_multi_gateway Pro, pay_tax_fees / pay_receipts / pay_csv Free Plus', array($f['setting:pay_coupons']['package'], $f['setting:pay_multi_gateway']['package'], $f['setting:pay_tax_fees']['package'], $f['setting:pay_receipts']['package'], $f['setting:pay_csv']['package']), array('pro', 'pro', 'free_plus', 'free_plus', 'free_plus'));
$t('P2-PAY-A: form keys (pay_coupon, pay_tax_rate, pay_fee_fixed, pay_receipt_msg) and the CSV on the site', array($f['setting:pay_coupons']['form_keys'], in_array('pay_tax_rate', $f['setting:pay_tax_fees']['form_keys'], true), in_array('pay_fee_fixed', $f['setting:pay_tax_fees']['form_keys'], true), in_array('pay_receipt_msg', $f['setting:pay_receipts']['form_keys'], true), $f['setting:pay_csv']['scope']), array(array('pay_coupon'), true, true, true, 'site'));
$fnp = file_get_contents(__DIR__ . '/../includes/functions.php');
$t('P2-PAY-A: the five label keys have phrases', count(array_filter(array('upgFtrPayCoupons', 'upgFtrPayMulti', 'upgFtrPayTaxFees', 'upgFtrPayReceipts', 'upgFtrPayCsv'), function ($k) use ($fnp, $f) { return strpos($fnp, '"' . $k . '" =>') !== false; })), 5);
// P2-PAY-B: recurring payments are Pro; the builder's Pro note opens the upgrade dialog (F18) for that key.
$t('P2-PAY-B: setting:pay_recurring Pro, its form keys and phrase', array($f['setting:pay_recurring']['package'], in_array('paymentmethod=month', $f['setting:pay_recurring']['form_keys'], true), in_array('pay_trial_days', $f['setting:pay_recurring']['form_keys'], true), strpos($fnp, '"upgFtrPayRecurring" =>') !== false), array('pro', true, true, true));
$pfj = file_get_contents(__DIR__ . '/../includes/admin/assets/js/payment-field-efb.js');
$t('P2-PAY-B: the builder opens efb_upgrade_prompt_efb for setting:pay_recurring', strpos($pfj, "efb_upgrade_prompt_efb({feature:\\'setting:pay_recurring\\'") !== false, true);
$g = $cap['payment_gateways']['efbmock'];
$t('payment_gateways.efbmock: configured, mode, methods, supports', array($g['configured'], $g['mode'], count($g['methods']), $g['supports']['webhook_auth']), array(array('test' => true, 'live' => true), 'test', 2, 'signature'));
$t('payment_keys.efbmock = true; stripe/paypal still reported', array($cap['payment_keys']['efbmock'], array_key_exists('stripe', $cap['payment_keys'])), array(true, true));
$t('no secret anywhere in the registry', preg_match('/mock_(test|live)_ABC|whs_unit|enc:v1/', json_encode($cap)), 0);
$t('payments marker for the manifest', $cap['payments']['spec'], 'PAY00');
$t('payment_gateways.efbmock lists its field options (field_schema) and field defaults for AutoPilot', array(array_key_exists('field_schema', $g), array_key_exists('defaults', $g), isset($g['defaults']['texts'], $g['defaults']['pf'])), array(true, true, true));
$t('setting:pay_gateway_options covers the gateway options (pgw_*)', isset($cap['features']['setting:pay_gateway_options']) ? $cap['features']['setting:pay_gateway_options']['form_keys'] : null, array('pgw_*'));
$free = Builder_Api::capabilities(array('package' => 2, 'settings' => (object) array()));
$t('on Free the gateway field is closed (reason plan)', array($free['features']['field:efbmock']['available_now'], $free['features']['field:efbmock']['reason']), array(false, 'plan'));

function is_rtl() { return false; }
$tpl = Builder_Api::field_templates('efbmock', array('text' => array()));
$t('field_templates("efbmock"): one row of the gateway type and a form_patch', array(count($tpl['rows']), $tpl['rows'][0]['type'], $tpl['form_patch']['getway'], $tpl['form_patch']['type']), array(1, 'efbmock', 'efbmock', 'payment'));
$m = Builder_Api::field_templates('mollie', array('text' => array()));
$t('field_templates("mollie") without its add-on → addon_required', $m instanceof WP_Error ? $m->get_error_code() : $m, 'addon_required');

// SPLIT §4.4: addon_required_package_efb() and the key list read one table, Emsfb\Addon_Catalog::ADDONS.
$fn = file_get_contents(__DIR__ . '/../includes/class-Emsfb-addon-catalog.php');
$js = file_get_contents(__DIR__ . '/../includes/admin/assets/js/admin-efb.js');
$ok = true;
foreach (array('AdnMOL', 'AdnPPG', 'AdnTAP', 'AdnOMS', 'AdnPTB', 'AdnPMB', 'AdnXND') as $k) {
	if (!preg_match("/\\t'{$k}' => array\\([^\\n]*'package' => 3,/", $fn)) $ok = false;
	if (strpos($js, "'{$k}'") === false) $ok = false;
	if (strpos(file_get_contents(__DIR__ . '/../includes/functions.php'), 'return \\Emsfb\\Addon_Catalog::keys();') === false) $ok = false;
}
$t('the seven gateway add-ons: Free Plus in addon_required_package_efb(), in its JS twin and in the add-on key list', $ok, true);
$t('add-on names have phrases (ADDON_LABEL_KEYS → text_efb)', strpos(file_get_contents(__DIR__ . '/../includes/functions.php'), '"mollieTAddon" =>') !== false && Builder_Api::ADDON_LABEL_KEYS['AdnXND'] === 'xenditTAddon', true);
echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
