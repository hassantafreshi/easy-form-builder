<?php
/**
 * QA of every field type: amounts as a person types them (Money::typed()).
 *
 *  - a refund of "1,250" gave back 1.25: the amount is now repeated in the question as the server read it, and a sign that
 *    is not clear is asked again; nothing is refunded without the second, clear request;
 *  - a discount code whose smallest order was "50,00" or "1,000" was saved without it and worked for every order;
 *  - a donation of "12,50" was refused although the button said Pay 12.50.
 * tests/test-pay-typed-amounts.js holds the page's twin (typedAmount() in payment-core-efb.js) to the same table (--table).
 *
 * Run: php tests/test-pay-typed-amounts.php
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
function get_user_locale() { return isset($GLOBALS['efb_user_locale']) ? $GLOBALS['efb_user_locale'] : 'en_US'; }
require __DIR__ . '/pay-test-db.php';
$db = efb_pay_env();
use Emsfb\Payments\Coupons;
use Emsfb\Payments\Field;
use Emsfb\Payments\Money;
use Emsfb\Payments\Store;
use Emsfb\Payments\Mock_Provider;
$t = 'efb_pay_t';

$typed = array('12,50', '12.50', '12.5', '1,250', '1.250', '12.505', '1,250.50', '1.250,50', '۱۲٫۵', '۱۲٫۵۰۰', '۱٬۲۵۰', '۱٬۲۵۰٫۵', '۱۲/۵', '۱،۲۵۰', '١٬٢٥٠٫٥٠', '1 250,50', "1'250.50", '€ 12,50', '12,50 €', '1,250,000', '1.250.000', '1,25,000',
	'0,250', '0.250', '1250.125', '1250', '.5', '12,', '0', '', ' ', 'abc', '-5', '5 x 10', '1,2,3', '1,250,5', '1.250.5', '1e3', '12 50');
$locales = array('en' => 'en_US', 'de' => 'de_DE', 'fa' => 'fa_IR');
if (in_array('--table', $argv, true)) {
	$o = array();
	foreach (array('EUR', 'JPY', 'KWD', 'IRR') as $c) foreach ($typed as $v) foreach (array('ask' => '') + $locales as $k => $l) $o[] = array($c, $v, $k, Money::typed($v, $c, '', $l), Money::typed($v, $c, '', $l) === null ? Money::typed_error('X', $v, $c) : '');
	echo json_encode($o);
	exit(0);
}
$row = function ($v, $c) use ($locales) { return array_map(function ($l) use ($v, $c) { return Money::typed($v, $c, '', $l); }, array_merge(array(''), array_values($locales))); };
$same = function ($x) { return array($x, $x, $x, $x); };
foreach (array('12,50' => '12.50', '12.50' => '12.50', '12.5' => '12.50', '1,250.50' => '1250.50', '1.250,50' => '1250.50', '۱۲٫۵' => '12.50', '۱٬۲۵۰٫۵' => '1250.50', '۱۲/۵' => '12.50', '1 250,50' => '1250.50', '€ 12,50' => '12.50', '1,250,000' => '1250000.00', '0,250' => '0.25', '' => '') as $v => $w) $t("EUR \"$v\" is \"$w\" for everybody", $row((string) $v, 'EUR'), $same($w));
$t('EUR "1,250": 1250 where the language writes it so, asked again elsewhere and where nothing repeats the amount', $row('1,250', 'EUR'), array(null, '1250.00', null, '1250.00'));
$t('EUR "1.250": 1250 in German, never 1.25', $row('1.250', 'EUR'), array(null, null, '1250.00', null));
$t('JPY has no decimals: 1,250 and 1.250 are 1250, 12.50 is no amount', array($row('1,250', 'JPY'), $row('1.250', 'JPY'), $row('12.50', 'JPY')), array($same('1250'), $same('1250'), $same(null)));
$t('KWD has three: 1.250 as the box shows it, 1,250 is asked again', array($row('1.250', 'KWD'), $row('1,250', 'KWD'), $row('12,5', 'KWD')), array($same('1.250'), $same(null), $same('12.500')));
$t('IRR "450,000" is 450000, no sign is taken for a decimal one', $row('450,000', 'IRR'), $same('450000.00'));
foreach (array('abc', '-5', '5 x 10', '1,2,3', '1,250,5', '1e3', '12 50', '1250.125', '9999999999999', '12<b>', '0x1F', array('1')) as $v) $t('no amount: ' . json_encode($v), $row($v, 'EUR'), $same(null));
$t('the sentence shows both ways to write it', Money::typed_error('Amount', '1,250', 'EUR'), 'The Amount field is not in the correct format (example: 1250.00 / 1.25).');
$t('what typed() gives is read by itself again, in every language and currency', (function () use ($typed, $locales) {
	foreach (array('EUR', 'JPY', 'KWD', 'IRR') as $c) foreach ($typed as $v) foreach ($locales as $l) { $x = Money::typed($v, $c, '', $l); if ((string) $x !== '' && (Money::typed($x, $c) !== $x || Money::to_decimal_string(Money::from_decimal($x, $c), $c) !== $x)) return array($c, $v, $l, $x); }
	return 'ok';
})(), 'ok');

echo "\n=== refund\n";
if (!function_exists('wp_unslash')) { function wp_unslash($v) { return is_string($v) ? stripslashes($v) : $v; } }
if (!function_exists('current_user_can')) { function current_user_can($c) { return true; } }
if (!function_exists('check_ajax_referer')) { function check_ajax_referer($a, $b = false, $d = true) { return true; } }
if (!function_exists('get_current_user_id')) { function get_current_user_id() { return 1; } }
if (!function_exists('absint')) { function absint($n) { return abs((int) $n); } }
if (!function_exists('wp_send_json_error')) { function wp_send_json_error($d = null, $s = null) { throw new EfbTypedAnswer(false, $d); } }
if (!function_exists('wp_send_json_success')) { function wp_send_json_success($d = null, $s = null) { throw new EfbTypedAnswer(true, $d); } }
class EfbTypedAnswer extends Exception { public $ok; public $d; public function __construct($ok, $d) { parent::__construct('json'); $this->ok = $ok; $this->d = $d; } }
require_once __DIR__ . '/../includes/payments/class-Emsfb-payment-admin.php';
$r = efb_pay_create($db, null, array());
$p = Store::find_by_uid($r['pay']['uid']);
Mock_Provider::set_status($p['gateway_ref'], 'paid');
\Emsfb\Payments\Service::refresh($p, 'cron');
$db->update('wp_emsfb_pmt_', array('amount_minor' => 300000), array('id' => $p['id']));
$ask = function ($amount, $more = array(), $do = 'mark_refunded') use ($p) { $_POST = array('do' => $do, 'id' => (string) $p['id'], 'nonce' => 'n', 'amount' => $amount, 'reason' => 'by bank') + $more; try { \Emsfb\Payments\Admin::ajax(); } catch (EfbTypedAnswer $e) { return $e; } return null; };
$back = function () use ($p) { return (int) Store::get($p['id'])['refunded_minor']; };
$a = $ask('1,250');
$t('refund "1,250": the question repeats 1,250.00, nothing is given back yet', array($a->ok, strpos($a->d['ask'] ?? '', '1,250.00') !== false, $a->d['amount'] ?? '', $back()), array(true, true, '1250.00', 0));
$a = $ask('1.250');
$t('refund "1.250" in English: asked again with both ways to write it, nothing is given back', array($a->ok, $a->d['code'] ?? '', strpos($a->d['m'] ?? '', '1250.00 / 1.25') !== false, $back()), array(false, 'refund_amount', true, 0));
$a = $ask('1,250', array('sure' => '1'));
$t('"sure" without the clear amount is a question again, not a refund', array(isset($a->d['ask']), $back()), array(true, 0));
$a = $ask('1250.00', array('sure' => '1'));
$t('the confirmed 1250.00 is what is recorded', array($a->ok, $back()), array(true, 125000));
$GLOBALS['efb_user_locale'] = 'de_DE';
$a = $ask('1.000'); $b = $ask('12,50', array(), 'refund');
$t('a German screen: 1.000 is one thousand, 12,50 is 12.50', array($a->d['amount'] ?? '', $b->d['amount'] ?? '', $back()), array('1000.00', '12.50', 125000));
$GLOBALS['efb_user_locale'] = 'en_US';
foreach (array('0', '', 'abc', '-5') as $v) { $a = $ask($v, array('sure' => '1')); $t("refund \"$v\" is refused", array($a->ok, $a->d['code'] ?? '', $back()), array(false, 'refund_amount', 125000)); }

echo "\n=== discount codes\n";
$c = function ($in) { return Coupons::sanitize($in + array('code' => 'A1', 'kind' => 'percent', 'percent' => '10', 'active' => '1')); };
$min = function ($v, $cur = 'EUR') use ($c) { $r = $c(array('min_amounts' => array($cur => $v))); return isset($r['error']) ? $r['error'] . '|' . ($r['at'] ?? '') : json_decode($r['min_amounts'], true); };
$t('smallest order 50,00 / 50.00 / ۵۰ / 1,250.50 is kept', array($min('50,00'), $min('50.00'), $min('۵۰'), $min('1,250.50')), array(array('EUR' => 5000), array('EUR' => 5000), array('EUR' => 5000), array('EUR' => 125050)));
$t('smallest order 1,000: said at its box, the code is not saved without it', array($min('1,000'), $min('abc'), $min('-1')), array_fill(0, 3, 'amount|min_amounts:EUR'));
$t('1,000 JPY is one thousand; an amount without its currency is asked for', array($min('1,000', 'JPY'), $min('50', '')), array(array('JPY' => 1000), 'amount|min_amounts:'));
$t('no smallest order, or 0, is none', array($c(array('min_amounts' => array('EUR' => '')))['min_amounts'], $c(array('min_amounts' => array('EUR' => '0')))['min_amounts']), array('', ''));
$f = $c(array('kind' => 'fixed', 'amounts' => array('EUR' => '5,50', 'KWD' => '3,5')));
$t('a fixed amount 5,50 and a percentage 12,5 are kept', array(json_decode($f['amounts'], true), $c(array('percent' => '12,5'))['value'], $c(array('percent' => '۱۲٫۵٪'))['value']), array(array('EUR' => 550, 'KWD' => 3500), 1250, 1250));
$t('one unreadable amount of several stops the save', $c(array('kind' => 'fixed', 'amounts' => array('EUR' => '10', 'USD' => '1,000'))), array('error' => 'amount', 'at' => 'amounts:USD'));
$s = Coupons::save(array('code' => 'A2', 'percent' => '10', 'min_amounts' => array('EUR' => '1,000')));
$t('save(): the answer names the box, no code is made', array($s, Coupons::find('A2')), array(array('ok' => false, 'error' => 'amount', 'at' => 'min_amounts:EUR'), null));

echo "\n=== donation\n";
$d = function ($v) { $r = Field::submitted_row(array('value' => $v), array('id_' => 'pf', 'type' => 'efbmock')); return $r === null ? null : $r['value']; };
$t('the page\'s 12.50, and 12,50 of a page that was open before the update', array($d('12.50'), $d('12,50'), $d('۱۲٫۵'), $d('1,250.75')), array('12.50', '12.50', '12.5', '1250.75'));
$t('1,250, a mark of the page and no numbers are refused', array($d('1,250'), $d("1.250\u{200B}"), $d('abc'), $d('-5'), $d('')), array_fill(0, 5, null));

/* a price edited in an entry: "12,50" was refused, "1.250" was kept as 1.25 without a word */
require_once dirname(__DIR__) . '/includes/admin/class-Emsfb-entries.php';
$read = new ReflectionMethod('Emsfb\\Entries', 'typed_price');
if (PHP_VERSION_ID < 80100) $read->setAccessible(true);
$e = function ($v, $cur = 'EUR') use ($read) { return $read->invoke(null, $v, $cur); };
$t('a price edited in an entry, as it is typed', array($e('12,50'), $e('12.5'), $e('1.250,50'), $e('1,250.50'), $e('۱۲٫۵'), $e('-5'), $e('')), array('12.50', '12.50', '1250.50', '1250.50', '12.50', '-5.00', ''));
$t('what can be two amounts or is none is asked again', array($e('1,250'), $e('1.250'), $e('abc'), $e('12,50', 'JPY')), array(null, null, null, null));
$t('no decimals in the currency, or three', array($e('1.250', 'JPY'), $e('1,250', 'IRR'), $e('1.250', 'KWD')), array('1250', '1250.00', '1.250'));

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
