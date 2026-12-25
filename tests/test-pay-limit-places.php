<?php
/**
 * Where a payment attempt is counted, and which holds of a discount code one visitor may have:
 *
 *  1. the form's limit a minute (filter efb_payment_form_per_minute, 60) counts an attempt that is about to reach the
 *     provider: one that is refused before (a choice the form does not have, a wrong code) does not use it up; over it nothing
 *     is stored, held or asked; create and Try again share it; a refused Try again gives its place back;
 *  2. a place and a held use of a code are given back when the entry is not stored, also when that ends the request;
 *  3. the unpaid payments started from one address hold at most a quarter of the uses of a code (at least 2, never all);
 *     a paid, failed or expired one frees its share; another address is not affected; Try again keeps its hold; a code
 *     without a limit of uses is as before.
 *
 * Run: php tests/test-pay-limit-places.php
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
require __DIR__ . '/f11-test-db.php';
require_once __DIR__ . '/../includes/class-Emsfb-privacy.php';
require_once __DIR__ . '/../includes/class-Emsfb-rate-limit.php';
require_once __DIR__ . '/../includes/class-Emsfb-drafts.php';
use Emsfb\Payments\Coupons;
use Emsfb\Payments\Mock_Provider;
use Emsfb\Payments\Service;
use Emsfb\Payments\Store;
use Emsfb\Rate_Limit;
$t = 'efb_pay_t';
$child = $argv[1] ?? '';
efb_pay_env();
$file = $child !== '' ? $child : sys_get_temp_dir() . '/efb-plp-' . getmypid() . '.sqlite';
$db = $GLOBALS['wpdb'] = new EfbF11TestDb($file);
if ($child === '') {
	register_shutdown_function(function () use ($file) { @unlink($file); });
	$db->pdo->exec('PRAGMA synchronous = OFF');
	foreach (array('wp_emsfb_msg_ (msg_id INTEGER PRIMARY KEY AUTOINCREMENT, form_id INTEGER, track TEXT, content TEXT, read_ INTEGER, read_date TEXT)', 'wp_emsfb_form (form_id INTEGER PRIMARY KEY AUTOINCREMENT, form_structer TEXT, form_type TEXT)') as $sql) $db->pdo->exec('CREATE TABLE ' . $sql);
	$db->create_payment_tables();
	$db->create_f11_tables();
}
Rate_Limit::reset_ready();
$GLOBALS['opts']['emsfb_pro'] = 1;
Coupons::register();
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';

$form = efb_pay_form();
$form[0]['pay_coupon'] = '1';
if ($child === '') $db->insert('wp_emsfb_form', array('form_structer' => json_encode($form), 'form_type' => 'payment'));
$uuid = function () { return sprintf('%08x-%04x-4%03x-8%03x-%012x', mt_rand(), mt_rand(0, 65535), mt_rand(0, 4095), mt_rand(0, 4095), mt_rand()); };
$pay = function ($code = '', $rows = null, $email = 'payer@example.test', $store = null) use ($db, $form, $uuid) {
	if ($rows === null) $rows = array(array('id_' => 'em', 'type' => 'email', 'value' => $email), array('id_' => 'rad', 'id_ob' => 'ro1', 'type' => 'payRadio', 'value' => 'Adult'));
	return Service::create(array('form_id' => 1, 'form' => $form, 'rows' => $rows, 'field_id' => 'pf', 'attempt_key' => $uuid(), 'method' => 'ideal', 'coupon_code' => $code, 'expected_minor' => null, 'page_url' => 'https://site.example/p/', 'locale' => 'en_US', 'ip' => '', 'payer_email' => $email,
		'store_entry' => $store ?: function ($rows) use ($db) {
			$db->insert('wp_emsfb_msg_', array('form_id' => 1, 'track' => 'T' . mt_rand(), 'content' => Service::encode_content($rows), 'read_' => 2));
			return array('track' => 'T', 'msg_id' => $db->insert_id);
		}));
};
if ($child !== '') { $pay('FEW', null, 'payer@example.test', function () { exit(0); }); exit(9); }
$again = function ($r) use ($uuid) { if (empty($r['pay'])) return $r;
	return Service::retry(array('uid' => $r['pay']['uid'], 'sig' => $r['pay']['sig'], 'attempt_key' => $uuid(), 'method' => 'ideal', 'locale' => 'en_US')); };
$places = function () { return (int) Rate_Limit::peek('pmt', 'pcf1', (string) (int) floor(Store::time() / 60)); };
$count = function ($table) use ($db) { return (int) $db->get_var("SELECT COUNT(*) FROM {$table}"); };
$code = function ($r) { return !empty($r['success']) ? 'ok' : $r['code']; };
$held = function ($c) { return array(Coupons::find($c)['held'], Coupons::find($c)['used']); };
$end = function ($r, $to) { if (empty($r['pay'])) return '';
	$p = Store::find_by_uid($r['pay']['uid']); Mock_Provider::set_status($p['gateway_ref'], $to); Service::refresh($p, 'cron'); return Store::get($p['id'])['status']; };
Store::$now = 1700000000;
$minute = function () { Store::$now += 60; };
Coupons::save(array('code' => 'FEW', 'percent' => '10', 'active' => '1', 'max_uses' => '4'));
Coupons::save(array('code' => 'TWO', 'percent' => '10', 'active' => '1', 'max_uses' => '2'));
Coupons::save(array('code' => 'LAST', 'percent' => '10', 'active' => '1', 'max_uses' => '1'));
Coupons::save(array('code' => 'ANY', 'percent' => '10', 'active' => '1'));

/* 1. */
$a = array(); for ($i = 0; $i < 70; $i++) $a[$code($pay($i % 2 ? 'NOPE' : '', $i % 2 ? null : array(array('id_' => 'rad', 'id_ob' => 'zz', 'type' => 'payRadio', 'value' => 'x'))))] = 1;
ksort($a);
$t('attempts that are refused before a payment starts use no place of the form', array($places(), array_keys($a)), array(0, array('coupon_invalid', 'invalid_selection')));
$r = $pay();
$t('a payment that starts takes one', array($code($r), $places()), array('ok', 1));
$t('Try again takes one from the same counter', array($code($again($r)), $places()), array('ok', 2));
add_filter('efb_payment_form_per_minute', function ($n, $id) { $GLOBALS['efb_seen'] = array($n, $id); return 3; });
$last = $pay('ANY');
$n = array($count('wp_emsfb_msg_'), $count('wp_emsfb_pmt_'), count(Mock_Provider::all()), $held('ANY'));
$over = $pay('ANY'); $re = $again($last);
$t('over the limit (here 3): create and Try again are refused with the sentence', array($code($over), $code($re), strpos($over['m'], 'wait a minute') !== false, $GLOBALS['efb_seen']), array('efb_rate_limited', 'efb_rate_limited', true, array(60, 1)));
$t('… nothing was stored, held or asked', array($count('wp_emsfb_msg_'), $count('wp_emsfb_pmt_'), count(Mock_Provider::all()), $held('ANY')), $n);
$rq = new WP_REST_Request('POST'); $rq->set_body(json_encode(array('uid' => $last['pay']['uid'], 'sig' => $last['pay']['sig'], 'attempt_key' => $uuid(), 'method' => 'ideal')));
$x = Service::handle_retry($rq);
$t('the Try again route answers 429', array($x->get_status(), $x->get_data()['data']['code'] ?? ''), array(429, 'efb_rate_limited'));
$minute();
$t('the next minute the open payment can be tried again', $code($again($last)), 'ok');
unset($GLOBALS['efb_filters']['efb_payment_form_per_minute']);
$minute();
$r = $pay(); $end($r, 'failed'); $minute();
add_filter('efb_payment_retry_gate', function () { return array('code' => 'efb_form_full', 'm' => 'Full.'); });
$t('a Try again the form does not take (full) gives its place back', array($code($again($r)), $places()), array('efb_form_full', 0));
unset($GLOBALS['efb_filters']['efb_payment_retry_gate']);

/* 2. */
$minute();
$r = $pay('FEW', null, 'payer@example.test', function () { return null; });
$t('an entry that is not stored: the use and the place are given back', array($code($r), $held('FEW'), $places()), array('gateway_error', array(0, 0), 0));
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($file) . ' 2>&1', $out, $rc);
$t('… also when storing answers the visitor itself and ends the request', array($rc, $held('FEW')), array(0, array(0, 0)));

/* 3. */
$minute();
$o1 = $pay('FEW'); $o2 = $pay('FEW', null, 'second@example.test'); $o3 = $pay('FEW', null, 'third@example.test');
$t('a code with 4 uses: two unpaid payments from one address, the third is refused with a sentence of its own', array($code($o1), $code($o2), $code($o3), strpos($o3['m'], 'finish that payment') !== false, $held('FEW')), array('ok', 'ok', 'coupon_open', true, array(2, 0)));
$_SERVER['REMOTE_ADDR'] = '203.0.113.10';
$n1 = $pay('FEW', null, 'other@example.test');
$t('another address can still use it', array($code($n1), $held('FEW')), array('ok', array(3, 0)));
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
$t('one is paid: used once, and its share is free', array($end($o1, 'paid'), $held('FEW'), $code($o4 = $pay('FEW', null, 'fourth@example.test')), $held('FEW')), array('paid', array(2, 1), 'ok', array(3, 1)));
$t('all uses held or used: the usual sentence', $code($pay('FEW', null, 'fifth@example.test')), 'coupon_used_up');
$re = $again($o2);
$t('Try again keeps the hold it has', array($code($re), $held('FEW')), array('ok', array(3, 1)));
$end($re, 'expired'); $end($o4, 'failed');
$t('expired and failed payments give their share back', array($held('FEW'), $code($o5 = $pay('FEW')), $code($o6 = $pay('FEW')), $held('FEW')), array(array(1, 1), 'ok', 'ok', array(3, 1)));
$end($o5, 'failed'); $minute();
$t('Try again after it failed holds a use again', array($code($again($o5)), $held('FEW')), array('ok', array(3, 1)));
$a = $pay('TWO'); $b = $pay('TWO');
$t('a code with 2 uses: one address never holds both', array($code($a), $code($b), $held('TWO')), array('ok', 'coupon_open', array(1, 0)));
$t('a code with 1 use works as before', array($code($pay('LAST')), $code($pay('LAST'))), array('ok', 'coupon_used_up'));
$a = array(); for ($i = 0; $i < 6; $i++) $a[] = $code($pay('ANY'));
$t('a code without a limit of uses is not limited', array_unique($a), array('ok'));
$dump = json_encode($db->get_results('SELECT * FROM wp_emsfb_vrfy_rl_', ARRAY_A)) . json_encode($GLOBALS['efb_transients']) . json_encode($db->get_results('SELECT * FROM wp_emsfb_pmt_', ARRAY_A));
$t('the address itself is stored nowhere', strpos($dump, '203.0.113') === false, true);

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
