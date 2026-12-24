<?php
/**
 * QA r20 M1: the notification e-mail shows the paid amount of every gateway in its own currency.
 *
 * email_get_content_efb() printed every payment row that was not Stripe's as number_format(intval(total)) . " ریال":
 * PayPal 25.50 USD read "25 ریال", and 12.50 EUR of a gateway of the payment framework (no "total") read "0 ریال".
 * The rows here have the shapes the code stores (tests/pay-row-shapes-r20.json, shared with the viewer's test).
 *
 * Run: php tests/test-pay-row-mail-r20.php   (--table prints gateway x currency x place)
 */
define('ABSPATH', __DIR__ . '/');
define('EMSFB_PLUGIN_DIRECTORY', dirname(__DIR__) . '/');
$GLOBALS['efb_loc'] = 'en_US';
function add_action() {}
function add_filter() { return true; }
function add_shortcode() {}
function register_rest_route() {}
function apply_filters($h, $v) { return $v; }
function do_action() {}
function is_admin() { return false; }
function is_rtl() { return in_array(substr($GLOBALS['efb_loc'], 0, 2), array('fa', 'ar'), true); }
function get_locale() { return $GLOBALS['efb_loc']; }
function home_url() { return 'https://site.test'; }
function esc_html($v) { return htmlspecialchars((string) $v, ENT_QUOTES); }
function esc_attr($v) { return htmlspecialchars((string) $v, ENT_QUOTES); }
function esc_url($v) { return (string) $v; }
function __($v) { return $v; }
function esc_html__($v) { return $v; }
function number_format_i18n($n, $d = 0) { return number_format((float) $n, (int) $d); }
class Test_EFB_Fn {
	public function text_efb($keys) { $o = array(); foreach ((array) $keys as $k) $o[$k] = $k; return $o; }
	public function ensure_trailing_colon_efb($t) { return $t === '' ? '' : rtrim($t, ' :') . ':'; }
}
require dirname(__DIR__) . '/includes/payments/class-Emsfb-payment-money.php';
require dirname(__DIR__) . '/includes/class-Emsfb-formbuilder.php';
require dirname(__DIR__) . '/includes/class-Emsfb-public.php';
use Emsfb\Payments\Money;

$passed = 0; $failed = 0;
function t($name, $got, $want) {
	global $passed, $failed;
	if ($got === $want) { $passed++; echo "[PASS] {$name}\n"; return; }
	$failed++; echo "[FAIL] {$name}\n   expected " . var_export($want, true) . "\n   got      " . var_export($got, true) . "\n";
}
$pub = (new ReflectionClass('Emsfb\\_Public'))->newInstanceWithoutConstructor();
$pub->efbFunction = new Test_EFB_Fn();
/** The cells of the mail: label => value. */
function mail_cells($rows, $loc = 'en_US', $cur = '') {
	global $pub;
	$GLOBALS['efb_loc'] = $loc;
	preg_match_all('#<p style="[^"]*">(.*?)</p>#s', $pub->email_get_content_efb($rows, 'T1', $cur), $m);
	$o = array();
	for ($i = 0; $i + 1 < count($m[1]); $i += 2) $o[rtrim(html_entity_decode(strip_tags($m[1][$i])), ':')] = html_entity_decode(strip_tags($m[1][$i + 1]), ENT_QUOTES, 'UTF-8');
	$GLOBALS['efb_loc'] = 'en_US';
	return $o;
}
function entry($pay) {
	return array(
		array('id_' => 'a', 'type' => 'text', 'name' => 'Name', 'value' => 'Sara', 'amount' => 1),
		array('id_' => 'p', 'type' => 'prcfld', 'name' => 'Ticket', 'value' => '7', 'price' => '7', 'amount' => 2),
		$pay + array('id_' => 'payment', 'type' => 'payment', 'name' => 'payment', 'amount' => 0),
		array('id_' => 'w_link', 'type' => 'w_link', 'value' => 'https://site.test/p/', 'amount' => -1),
	);
}

$cases = json_decode(file_get_contents(__DIR__ . '/pay-row-shapes-r20.json'), true);
$table = in_array('--table', $argv, true);
foreach ($cases as $c) {
	foreach (array('en_US', 'fa_IR', 'ar') as $loc) {
		$want = $c['amount'] === null ? 'Unknown' : ($c['currency'] === '' ? $c['amount']
			: Money::format(Money::from_decimal($c['amount'], $c['currency']), $c['currency'], $loc));
		$got = mail_cells(entry($c['row']), $loc)['payAmount'] ?? '(no line)';
		if ($c['currency'] === '') $got = Money::latin_digits($got); // no currency kept: the number alone, in the page's digits
		if ($table) echo "| {$c['name']} | {$loc} | {$got} |\n";
		else t("{$c['name']}, {$loc}", $got, $want);
	}
}
if ($table) exit(0);

t('en: PayPal 25.50 USD reads as it does for Stripe', mail_cells(entry($cases[0]['row']))['payAmount'], '$25.50');
$old = array('paymentGateway' => 'persiaPay', 'total' => 125000, 'paymentcurrency' => 'IRR', 'paymentIntent' => 'A000');
t('fa: an old Persia Pay row reads as rial, with its whole value', preg_match('/۱۲۵٬۰۰۰/u', mail_cells(entry($old), 'fa_IR')['payAmount']) && preg_match('/ریال/u', mail_cells(entry($old), 'fa_IR')['payAmount']), true);
t('ar: … and as "ريال إيراني"', mail_cells(entry($old), 'ar')['payAmount'], '١٢٥٬٠٠٠ ريال إيراني');

// The prices beside the payment row are in its currency (the row is not the first one of an entry).
t('a price of a EUR payment is in EUR', mail_cells(entry(array('paymentGateway' => 'paypal', 'total' => '25.50', 'paymentAmount' => '25.50', 'paymentcurrency' => 'EUR')))['Ticket'], '€7.00');
$noPay = entry(array()); unset($noPay[2]); $noPay = array_values($noPay);
t('with no payment row: the form\'s currency', mail_cells($noPay, 'en_US', 'EUR')['Ticket'], '€7.00');
t('… and the dollar as before when the caller gives none', mail_cells($noPay)['Ticket'], '$7.00');
t('an amount with markup in it is not printed', strpos(implode('', mail_cells(entry(array('paymentGateway' => 'x', 'paymentAmount' => '<b>1</b>', 'paymentcurrency' => '<i>')))), '<') === false, true);

// Persian: number and unit stand in the order the entry shows them (its <bdi>), not turned round by the page's direction.
$GLOBALS['efb_loc'] = 'fa_IR';
$html = $pub->email_get_content_efb(entry($old), 'T1');
$GLOBALS['efb_loc'] = 'en_US';
t('fa: the paid amount and every price beside it keep their own direction', array(substr_count($html, '<span dir="ltr">'), preg_match('/<span dir="ltr">[^<]*۱۲۵٬۰۰۰<\/span>/u', $html)), array(2, 1));
t('en: nothing is added', strpos($pub->email_get_content_efb(entry($old), 'T1'), 'dir=') === false, true);

// A payment reference is one long word (ZarinPal 36 characters, Stripe Checkout longer): at 375 it must break, or the
// whole mail scrolls sideways (seen on real mails: 441 to 504 px wide).
$long = array('paymentGateway' => 'zarinpalgate', 'paymentAmount' => '125000', 'paymentcurrency' => 'IRR', 'paymentIntent' => str_repeat('A1', 18));
$html = $pub->email_get_content_efb(entry($long), 'T1');
t('a long payment reference may break on a phone', (bool) preg_match('/overflow-wrap:\s*anywhere[^>]*>(?:<[^>]+>)*' . str_repeat('A1', 18) . '/', $html), true);

$src = file_get_contents(dirname(__DIR__) . '/includes/class-Emsfb-public.php');
t('no hard-coded rial in the mail', strpos($src, "' ریال</span>'") === false, true);
t('the status mail passes the form\'s currency', substr_count($src, "\$this->email_get_content_efb(\$valobj ,\$check, \$formObj[0]['currency'] ?? '')"), 2);
echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
