<?php
/**
 * P2-PAY-B / P24: the access_id row on a locked payment form (F22 open question 5).
 *  - Service::create() (the framework's payment save path) stores the access_id / access_name rows the submit added
 *    (Form_Access::entry_rows() in class-Emsfb-public.php before the payment branch) in the entry saved before
 *    payment, beside the payment row; they stay once the payment is paid (one-time and subscription);
 *  - the older gateways' follow-up (Stripe / PayPal / Persia Pay forms not moved yet) skips the gate, so it adds the
 *    rows itself before the answers are merged with the saved payment (source check of class-Emsfb-public.php).
 * The browser path (unlock, pay, the stored entry) is tests/e2e-wp/scenario-pay-b.js (pay-b/e).
 *
 * Run: php tests/test-pay-access-id.php
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
require __DIR__ . '/pay-test-db.php';
$db = efb_pay_env();
use Emsfb\Payments\Mock_Provider;
use Emsfb\Payments\Service;
use Emsfb\Payments\Store;
$t = 'efb_pay_t';
$GLOBALS['opts']['emsfb_pro'] = 1;
if (!function_exists('get_efbFunction')) {
	class EfbAidFn { public function is_efb_pro($x) { return 1; } public function send_email_state_new() { return true; } }
	function get_efbFunction() { return new EfbAidFn(); }
}
if (!function_exists('wp_strip_all_tags')) { function wp_strip_all_tags($s) { return strip_tags((string) $s); } }
\Emsfb\Payments\Subscriptions::register();

function aid_create($db, array $extra0) {
	$form = efb_pay_form();
	$form[0] = array_merge($form[0], array('acc_lock' => 'acl'), $extra0);
	$fid = $db->add_form($form, 'payment');
	// What the submit hands the payment branch: the answers, then the rows Form_Access::entry_rows() added.
	$rows = array(array('id_' => 'em', 'type' => 'email', 'value' => 'payer@example.test'), array('id_' => 'rad', 'id_ob' => 'ro1', 'type' => 'payRadio', 'value' => 'Adult'),
		array('id_' => 'access_id', 'type' => 'text', 'name' => 'Access ID', 'value' => 'M-77', 'amount' => -1, 'session' => ''),
		array('id_' => 'access_name', 'type' => 'text', 'name' => 'Name', 'value' => 'Payer Seven', 'amount' => -1, 'session' => ''),
		array('type' => 'w_link', 'value' => 'https://site.example/p/', 'amount' => -1));
	$attempt = sprintf('%08x-%04x-4%03x-8%03x-%012x', mt_rand(), mt_rand(0, 65535), mt_rand(0, 4095), mt_rand(0, 4095), mt_rand());
	return Service::create(array('form_id' => $fid, 'form' => $form, 'rows' => $rows, 'field_id' => 'pf', 'attempt_key' => $attempt, 'method' => 'card',
		'expected_minor' => null, 'page_url' => 'https://site.example/p/', 'locale' => 'en_US', 'ip' => '203.0.113.9', 'payer_email' => 'payer@example.test',
		'store_entry' => function ($rows) use ($db, $fid) {
			$id = $db->add_entry($fid, $rows, gmdate('Y-m-d H:i:s'), array('read_' => 2, 'track' => 'TRK' . mt_rand(10000, 99999)));
			return array('track' => $db->get_var('SELECT track FROM wp_emsfb_msg_ WHERE msg_id = ' . (int) $id), 'msg_id' => $id);
		}));
}
function aid_rows($db, $p) {
	$rows = Service::decode_content($db->row('wp_emsfb_msg_', 'msg_id = ' . (int) $p['msg_id'])['content']);
	$out = array();
	foreach ((array) $rows as $r) if (is_array($r) && isset($r['id_']) && strpos((string) $r['id_'], 'access_') === 0) $out[$r['id_']] = $r['value'];
	$out['_pay'] = count(array_filter((array) $rows, function ($r) { return is_array($r) && ($r['type'] ?? '') === 'payment'; }));
	return $out;
}

foreach (array('one-time' => array('paymentmethod' => 'charge'), 'subscription' => array('paymentmethod' => 'month')) as $label => $x) {
	$r = aid_create($db, $x);
	$p = $r['success'] ? Store::find_by_uid($r['pay']['uid']) : null;
	$t("$label: the payment is created", (bool) $p, true);
	if (!$p) continue;
	$t("$label: the entry stored before payment holds access_id, access_name and one payment row", aid_rows($db, $p), array('access_id' => 'M-77', 'access_name' => 'Payer Seven', '_pay' => 1));
	Mock_Provider::set_status($p['gateway_ref'], 'paid');
	Service::refresh($p, 'return');
	$p = Store::get($p['id']);
	$t("$label: paid; the entry still holds them", array($p['status'], aid_rows($db, $p)), array('paid', array('access_id' => 'M-77', 'access_name' => 'Payer Seven', '_pay' => 1)));
}

$src = file_get_contents(dirname(__DIR__) . '/includes/class-Emsfb-public.php');
$a = strpos($src, '$validated_items = \Emsfb\Form_Access::entry_rows($validated_items, $this->gate_fid)');
$b = strpos($src, 'case "payment":');
$c = strpos($src, '$this->payment_framework_create_efb($form_fields_array, $validated_items');
$t('the submit adds the access rows before the payment branch hands $validated_items to payments/create', $a !== false && $b !== false && $c !== false && $a < $b && $b < $c, true);
$d = strpos($src, '$validated_items = \Emsfb\Form_Access::entry_rows($validated_items, (int) $form_id)');
$e = strpos($src, '$filtered = array_unique(array_merge($validated_items, $saved_payment_content), SORT_REGULAR);');
$f = strpos($src, '$gate_followup_efb = $submission_type === \'payment\' && !empty($request_data[\'payid\'])');
$t('the older gateways\' follow-up (no gate) adds them itself, before the answers are merged with the saved payment', $d !== false && $e !== false && $f !== false && $b < $d && $d < $e, true);

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
