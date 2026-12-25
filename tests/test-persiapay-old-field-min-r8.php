<?php
/**
 * QA round 8 C1 (G1-4, decisions 22 and 23). The older Persia Pay field (types persiaPay / zarinPal) refuses a total
 * under 4,999 at Pay (addons persiapay/zarinpal.php), but:
 * - its refusal said "not less than 10,000 rials", while the check was 4,999;
 * - a form whose priced choice is below that minimum got no warning at builder Save (round 7 warned only for the new
 *   ZarinPal field), so the owner found out only when a visitor was refused.
 * One source of truth now: zarinPalEFB::MIN_AMOUNT (the old field's check and refusal, the ZarinPal gateway's IRR
 * minimum, and the builder's warning all read it). The check itself is unchanged (4,999 still passes), so no form that
 * takes payments today starts to refuse them.
 *
 * Run: EFB_ADDONS_REPO=/path/to/vendores-efb php tests/test-persiapay-old-field-min-r8.php
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
$addons = getenv('EFB_ADDONS_REPO') ?: dirname((string) @readlink(__DIR__ . '/../vendor/stripe'));
if (!is_readable($addons . '/persiapay/zarinpal.php')) { echo "[SKIP] needs the add-ons in vendor/ (persiapay)\n"; exit(0); }
require_once __DIR__ . '/pay-test-db.php';
if (!function_exists('get_bloginfo')) { function get_bloginfo($k = '') { return 'Site'; } }
if (!function_exists('delete_option')) { function delete_option($k) { unset($GLOBALS['opts'][$k]); return true; } }
use Emsfb\Payments\Registry;
$t = 'efb_pay_t';

efb_pay_test_load();
require_once __DIR__ . '/../includes/payments/class-Emsfb-payment-legacy-migration.php';
$GLOBALS['opts'] = array('emsfb_pro' => 3);
$GLOBALS['efb_filters'] = $GLOBALS['efb_hooks'] = array();
$GLOBALS['wpdb'] = new EfbPayTestDb();
Registry::reset();
require $addons . '/persiapay/routes-efb.php';
Registry::all();
require_once $addons . '/persiapay/zarinpal.php';

/* 1 one source of truth */
$min = defined('\Emsfb\zarinPalEFB::MIN_AMOUNT') ? \Emsfb\zarinPalEFB::MIN_AMOUNT : null;
$t('1 the old field has one minimum: zarinPalEFB::MIN_AMOUNT = 4,999 (the check is unchanged)', $min, 4999);
$sup = Registry::get('zarinpalgate')->supports();
$t('1 the ZarinPal gateway\'s IRR minimum is that constant (minor units)', $sup['min_minor']['IRR'], $min === null ? -1 : $min * 100);
$src = file_get_contents($addons . '/persiapay/zarinpal.php');
$t('1 the refusal no longer says "10,000" next to a 4,999 check', strpos($src, '10,000') === false && !preg_match('/\$price_f\s*<\s*4999/', $src), true);
$loc0 = isset($GLOBALS['efb_locale']) ? $GLOBALS['efb_locale'] : 'en_US';
$GLOBALS['efb_locale'] = 'fa_IR'; // QA r20 U3: these words are a Persian page's (others: tests/test-persiapay-lang-r20.php)
$msg_irr = method_exists('\Emsfb\zarinPalEFB', 'below_min_message') ? \Emsfb\zarinPalEFB::below_min_message('irr') : '';
$msg_irt = method_exists('\Emsfb\zarinPalEFB', 'below_min_message') ? \Emsfb\zarinPalEFB::below_min_message('IRT') : '';
$GLOBALS['efb_locale'] = $loc0;
// QA r21 P1: in the page's digits, "۴٬۹۹۹" (it read "4,999").
$t('1 the refusal names ۴٬۹۹۹ ریال on an IRR form', strpos($msg_irr, '۴٬۹۹۹') !== false && strpos($msg_irr, 'ریال') !== false, true);
$t('1 the refusal names ۴٬۹۹۹ تومان on an IRT form (the field compares the form\'s own numbers)', strpos($msg_irt, '۴٬۹۹۹') !== false && strpos($msg_irt, 'تومان') !== false, true);

/* 2 builder Save: Registry::form_warnings() (the warnings shown after Save) */
function c1_form($cur, $prices, $type = 'persiaPay') {
	$f = array(array('type' => 'payment', 'currency' => $cur, 'persiaPay' => 'zarinPal', 'formName' => 'Shop'),
		array('id_' => 'rad', 'type' => 'payRadio', 'name' => 'Plan', 'step' => 1));
	foreach ($prices as $i => $p) $f[] = array('id_' => 'o' . $i, 'type' => 'option', 'parent' => 'rad', 'value' => array('Small', 'Large', 'Gift')[$i], 'price' => $p);
	$f[] = array('id_' => 'pp', 'type' => $type, 'name' => 'Pay', 'step' => 1);
	return $f;
}
$mine = function ($form) { return array_values(array_filter(Registry::form_warnings($form), function ($w) { return $w['field_id'] === 'pp'; })); };
$w = $mine(c1_form('irr', array('3000', '90000')));
$t('2 IRR old field, a choice of 3,000 rials: one warning at Save', count($w), 1);
$t('2 it is a warning (Save still works), not an error', isset($w[0]) ? $w[0]['level'] : '', 'warning');
$m = isset($w[0]) ? $w[0]['m'] : '';
$t('2 it names the minimum, the choice and its price', strpos($m, '4,999') !== false && strpos($m, 'Small') !== false && strpos($m, '3,000') !== false, true);
echo "   words: {$m}\n";
$t('2 IRR, every choice at 4,999 or more: no warning (4,999 itself is accepted at Pay)', count($mine(c1_form('irr', array('4999', '90000')))), 0);
$w = $mine(c1_form('irr', array('4000', '2000', '90000')));
$t('2 two cheap choices: one warning, the cheapest (Large, 2,000)', count($w) === 1 && strpos($w[0]['m'], 'Large') !== false && strpos($w[0]['m'], '2,000') !== false, true);
$t('2 a free choice (0) is not a payment: no warning', count($mine(c1_form('irr', array('0', '90000')))), 0);
$t('2 the zarinPal spelling of the old field is checked too', count($mine(c1_form('irr', array('3000'), 'zarinPal'))), 1);
$w = $mine(c1_form('irt', array('600', '90000')));
// QA r9 A4: an IRT form also gets the "charges a tenth" warning (pay_gw_legacy_toman); the minimum is still one warning of its own.
$wm = array_values(array_filter($w, function ($x) { return $x['code'] === 'pay_gw_amount_min'; }));
$t('2 IRT old field, 600: warned (the field refuses totals under 4,999 of the form\'s units)', count($wm) === 1 && strpos($wm[0]['m'], '600') !== false, true);
$t('2 an old Stripe field is not touched by this check', count(array_filter(Registry::form_warnings(c1_form('usd', array('1'), 'stripe')), function ($w) { return $w['field_id'] === 'pp'; })), 0);

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
