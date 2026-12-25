<?php
/**
 * efb_legacy_open_order(): the order the final submit of an older Stripe / PayPal / Persia Pay field may complete. It is
 * the entry this form saved under that code and that still waits for its payment, with the gateway its own rows name (the
 * older Persia Pay field saves no payment row). A framework payment, a mixed or unknown gateway, another form's order, a
 * finished entry and unreadable rows are none. The submit handler asks that gateway and never reads one from the request.
 *
 * Run: php tests/test-pay-legacy-order.php
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
require __DIR__ . '/pay-test-db.php';
require_once __DIR__ . '/../includes/json-efb.php';
require_once __DIR__ . '/../includes/addon-contracts-functions-efb.php';
$t = 'efb_pay_t';
$db = $GLOBALS['wpdb'] = new EfbPayTestDb();
$n = 0;
$save = function ($rows, $form = 7, $read = 2, $slashed = true) use ($db, &$n) {
	$c = is_string($rows) ? $rows : json_encode($rows, JSON_UNESCAPED_UNICODE);
	$track = 'TRACK' . str_pad((string) ++$n, 5, '0', STR_PAD_LEFT);
	$db->insert('wp_emsfb_msg_', array('form_id' => $form, 'track' => $track, 'content' => $slashed ? str_replace('"', '\\"', $c) : $c, 'read_' => $read, 'ip' => '', 'date' => '2026-12-25 10:00:00', 'read_date' => '2026-12-25 10:00:00'));
	return $track;
};
$opt = array('id_' => 'o1', 'type' => 'option_payment', 'value' => 'Adult', 'price' => 25);
$pay = function ($gw) { return array('id_' => 'payment', 'type' => 'payment', 'paymentGateway' => $gw, 'paymentIntent' => 'x1'); };
$gw = function ($track, $form = 7) { $o = efb_legacy_open_order($track, $form); return $o ? $o['gateway'] : null; };

foreach (array('stripe', 'paypal', 'persiaPay') as $g) $t("a waiting {$g} order: its own gateway", $gw($save(array($opt, $pay($g)))), $g);
$k = $save(array($opt, $pay('stripe')), 7, 2, false);
$o = efb_legacy_open_order($k, 7);
$t('the saved rows and the form come back (plain JSON too)', array($o['form_id'], count($o['rows']), $o['rows'][0]['price']), array(7, 2, 25));
$t('a bill without a payment row is the older Persia Pay field\'s', $gw($save(array($opt))), 'persiaPay');
$t('… also with gaps in the stored list (an object)', $gw($save(array(1 => $opt, 3 => $opt))), 'persiaPay');
foreach (array('efbmock', 'stripecheckout', 'zarinpalgate', 'mollie', '', null, array('stripe')) as $g) $t('not an older field\'s order: ' . json_encode($g), $gw($save(array($opt, $pay($g)))), null);
$t('two payment rows that name different gateways: none', $gw($save(array($pay('stripe'), $pay('efbmock')))), null);
$t('another form\'s order: none', $gw($save(array($opt, $pay('stripe')), 8)), null);
$t('a finished entry (read_ 0 or 1): none', array($gw($save(array($opt, $pay('stripe')), 7, 0)), $gw($save(array($opt, $pay('stripe')), 7, 1))), array(null, null));
$t('an unknown code, an empty list, unreadable rows: none', array($gw('NOSUCHCODE'), $gw($save(array())), $gw($save('{broken'))), array(null, null, null));

// The submit handler: the gateway comes from the order; it is completed once, while it waits.
$src = file_get_contents(__DIR__ . '/../includes/class-Emsfb-public.php');
$a = strpos($src, '\\efb_legacy_open_order($id');
$body = substr($src, $a, strpos($src, '$db_update_result = $this->update_message_db(', $a) - $a);
$t('the submit reads the gateway from the order, never from the request', array($a !== false, strpos($body, "\$payment_gateway = \$order_efb['gateway'];") !== false, strpos($src, "\$request_data['payment']")), array(true, true, false));
$t('Persia Pay is verified for every order of it', (bool) preg_match('/if \(\$payment_gateway == "persiaPay"\) \{.{0,200}efb_legacy_payment_verify/s', $body), true);
preg_match('/\tpublic function update_message_db\([^)]*\) ?\{.*?\n\t}\n/s', $src, $m);
$t('only a waiting entry is written', (bool) preg_match("/'read_' => 2 \)/", $m[0]), true);

// Two entries may carry one code (codes stored before they were checked): the answers go to the order that was read.
if (!function_exists('wp_date')) { function wp_date($f) { return gmdate($f); } }
eval('class Efb_Order_Pub { public $db; public $id; public $value; public $ip = ""; public $upload_files_efb = array(); public $claimed = 0; private function claim_uploaded_files_efb($v) { $this->claimed++; } ' . $m[0] . '}');
$pub = new Efb_Order_Pub();
$pub->db = $db;
$pub->id = 'SAMECODE0001';
$pub->value = '[{"new":1}]';
$row = function ($form, $read, $c) use ($db, $pay, $opt) {
	$db->insert('wp_emsfb_msg_', array('form_id' => $form, 'track' => 'SAMECODE0001', 'content' => is_array($c) ? json_encode($c) : $c, 'read_' => $read, 'ip' => '', 'date' => '2026-12-25 10:00:00', 'read_date' => '2026-12-25 10:00:00'));
	return $db->insert_id;
};
$now = function () use ($db) { $o = array(); foreach ($db->get_results("SELECT msg_id, read_, content FROM wp_emsfb_msg_ WHERE track = 'SAMECODE0001' ORDER BY msg_id") as $r) $o[(int) $r->msg_id] = array((int) $r->read_, $r->content === '[{"new":1}]'); return $o; };
$a7 = $row(7, 2, array($opt, $pay('stripe')));
$b8 = $row(8, 2, array($opt, $pay('persiaPay')));
$c7 = $row(7, 0, array($opt));
$o = efb_legacy_open_order('SAMECODE0001', 7);
$t('the order says which entry it is', $o['msg_id'] ?? null, $a7);
$t('one entry is written: this form\'s order', array($pub->update_message_db($o['msg_id'] ?? 0), $now()), array(1, array($a7 => array(0, true), $b8 => array(2, false), $c7 => array(0, false))));
$t('... once', array($pub->update_message_db($a7), $pub->claimed), array(0, 1));
$t('a finished entry is never written', array($pub->update_message_db($c7), $now()[$c7]), array(0, array(0, false)));
$d8 = $row(8, 2, array($opt, $pay('persiaPay')));
$t('without a number (an older caller): one waiting entry of the code, the newest', array($pub->update_message_db(), $now()[$b8], $now()[$d8]), array(1, array(2, false), array(0, true)));
$t('the submit passes the order\'s entry on to everything that belongs to it', array(substr_count($src, "\$order_efb['msg_id']") >= 3, strpos($body, 'WHERE track')), array(true, false));

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
