<?php
/**
 * Two stored entries may carry one confirmation code (codes made before each new one was checked). Then
 *  1. a lookup shows the entry of the form whose page asked, else the first one, as before (Track_Code::pick());
 *  2. a notification's history line is written on the entry of its own form (Notify_Queue::history());
 *  3. the older payment fields answer, mail and sign the code as it is stored, however the request spells it.
 * One entry under a code is found as before, from any page.
 *
 * Run: php tests/test-shared-code.php
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
require __DIR__ . '/pay-test-db.php';
$inc = __DIR__ . '/../includes/';
require_once $inc . 'json-efb.php';
require_once $inc . 'addon-contracts-functions-efb.php';
require_once $inc . 'class-Emsfb-track-code.php';
require_once $inc . 'class-Emsfb-notify-queue.php';
eval('namespace Emsfb; class Entries { public static $log = array(); public static function log($id, ...$x) { self::$log[] = $id; } }');
$t = 'efb_pay_t';
$db = $GLOBALS['wpdb'] = new EfbPayTestDb();
$add = function ($form, $track, $read = 0, $rows = '[]') use ($db) {
	$db->insert('wp_emsfb_msg_', array('form_id' => $form, 'track' => $track, 'content' => $rows, 'read_' => $read, 'ip' => '', 'date' => '2026-12-25 10:00:00', 'read_date' => '2026-12-25 10:00:00'));
	return $db->insert_id;
};
foreach (array('s5' => 5, 's6' => 6, 's0' => 0, 's9' => 9) as $s => $f) $db->insert('wp_emsfb_stts_', array('sid' => $s, 'fid' => $f));

/* 1. the lookup */
$a = $add(6, 'SAMECODE0001'); $b = $add(5, 'SAMECODE0001'); $c = $add(5, 'SAMECODE0001'); $one = $add(6, 'ONECODE00001');
$pick = function ($code, $sid) use ($db) {
	if (!method_exists('\\Emsfb\\Track_Code', 'pick')) return null;
	return (int) \Emsfb\Track_Code::pick($db->get_results($db->prepare('SELECT msg_id, form_id FROM wp_emsfb_msg_ WHERE track = %s', $code)), $sid)->msg_id;
};
$t('a shared code: each form\'s page reads its own entry', array($pick('SAMECODE0001', 's6'), $pick('SAMECODE0001', 's5')), array($a, $b));
$t('... another form\'s page, the code finder, an unknown or no session: the first one, as before', array($pick('SAMECODE0001', 's9'), $pick('SAMECODE0001', 's0'), $pick('SAMECODE0001', 'nope'), $pick('SAMECODE0001', ''), $pick('SAMECODE0001', array('s5'))), array($a, $a, $a, $a, $a));
$t('one entry under the code: found from any page', array($pick('ONECODE00001', 's5'), $pick('ONECODE00001', 's6'), $pick('ONECODE00001', '')), array($one, $one, $one));
$src = file_get_contents($inc . 'class-Emsfb-public.php');
$i = strpos($src, 'public function get_track_public_api(');
$get = substr($src, $i, strpos($src, 'function claim_uploaded_files_efb', $i) - $i);
$p = strpos($get, '\\Emsfb\\Track_Code::pick($value,');
$t('the lookup picks before it reads the entry, its number or its replies', array($p !== false, $p < strpos($get, 'smart_public_content_efb('), $p < strpos($get, '$value[0]->msg_id')), array(true, true, true));

/* 2. the history */
$h = new ReflectionMethod('\\Emsfb\\Notify_Queue', 'history');
if (PHP_VERSION_ID < 80100) $h->setAccessible(true);
$log = function ($row) use ($h) { \Emsfb\Entries::$log = array(); $h->invoke(null, $row, 'email:sent:1'); return \Emsfb\Entries::$log; };
$t('the history line goes to the entry of the notification\'s form', array($log(array('track' => 'SAMECODE0001', 'form_id' => 6)), $log(array('track' => 'SAMECODE0001', 'form_id' => 5))), array(array($a), array($c)));
$t('... without a known form: the newest entry of the code, as before; no code, no line', array($log(array('track' => 'SAMECODE0001', 'form_id' => 0)), $log(array('track' => 'SAMECODE0001')), $log(array('track' => 'ONECODE00001', 'form_id' => 5)), $log(array('track' => '', 'form_id' => 5)), $log(array('track' => 'NOCODE', 'form_id' => 5))), array(array($c), array($c), array($one), array(), array()));

/* 3. the older payment fields */
$rows = json_encode(array(array('id_' => 'payment', 'type' => 'payment', 'paymentGateway' => 'stripe')));
$add(7, '261225ABCDEFGH', 2, $rows);
$o = efb_legacy_open_order('261225ABCDEFGH', 7);
$t('the order brings its stored code', $o['track'] ?? null, '261225ABCDEFGH');
$db->pdo->exec('CREATE TABLE m2 AS SELECT * FROM wp_emsfb_msg_'); $db->pdo->exec('DROP TABLE wp_emsfb_msg_');
$db->pdo->exec('CREATE TABLE wp_emsfb_msg_ (msg_id INTEGER PRIMARY KEY, form_id INTEGER, track TEXT COLLATE NOCASE, content TEXT, read_ INTEGER)'); // as the database of a site compares
$db->pdo->exec('INSERT INTO wp_emsfb_msg_ SELECT msg_id, form_id, track, content, read_ FROM m2');
$o = efb_legacy_open_order('261225abcdefgh', 7);
$t('... also when the request spells it in small letters', $o['track'] ?? null, '261225ABCDEFGH');
$i = strpos($src, '$order_efb = \\efb_legacy_open_order(');
$pay = substr($src, $i, strpos($src, 'case "register":', $i) - $i);
$s = strpos($pay, "\$id = \$payment_track_id = \$order_efb['track'];");
$t('the submit uses the stored code from there on, never the request\'s', array($s !== false && $s < strpos($pay, "\$payment_gateway = \$order_efb['gateway'];"), strpos($pay, "\$request_data['payid']"), strpos($pay, '$this->id = $payment_track_id;') !== false), array(true, false, true));

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
