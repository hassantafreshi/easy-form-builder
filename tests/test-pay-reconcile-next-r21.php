<?php
/**
 * QA r21 (decision 23): the reconcile job (emsfb_pmt_reconcile) plans its next run as long as a payment is open, at the
 * time that payment is due. Until r21 it did so only when a payment was due at that very moment: a visitor paid, the
 * provider's check failed while the page was open, the job ran before the back-off was over, and nothing ran again
 * (a paid order waited, without its mails, for the daily job or another visitor's payment).
 *  - what the open page asks does not lengthen the job's back-off;
 *  - many open payments that are not due yet, or whose add-on is off, never hide one that is due.
 *
 * Run: php tests/test-pay-reconcile-next-r21.php
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
// WP-Cron: one event per time, a second one within 10 minutes of another is refused (as WordPress does).
$GLOBALS['efb_ev'] = array();
function wp_schedule_single_event($t, $h, $a = array()) { foreach ($GLOBALS['efb_ev'] as $e) if (abs($e - $t) <= 600) return false; if ($h === 'emsfb_pmt_reconcile') $GLOBALS['efb_ev'][] = $t; return true; }
function wp_next_scheduled($h, $a = array()) { return $h === 'emsfb_pmt_reconcile' && $GLOBALS['efb_ev'] ? min($GLOBALS['efb_ev']) : false; }
require __DIR__ . '/pay-test-db.php';
$db = efb_pay_env();
use Emsfb\Payments\Service;
use Emsfb\Payments\Store;
use Emsfb\Payments\Mock_Provider;
$t = 'efb_pay_t';
$T0 = time();
$clock = function ($sec) use ($T0) { Store::$now = $T0 + $sec; };
$age = function ($id, $sec) use ($db) { $db->query("UPDATE wp_emsfb_pmt_ SET created_at = '" . gmdate('Y-m-d H:i:s', Store::time() - $sec) . "' WHERE id = " . (int) $id); };
$mk = function () use ($db) { $r = efb_pay_create($db); return Store::find_by_uid($r['pay']['uid']); };
// WP-Cron up to $until: every event that is due runs once; the times (minutes) it ran at.
$cron = function ($until) use ($clock, $T0) {
	$ran = array();
	for ($i = 0; $i < 200 && $GLOBALS['efb_ev']; $i++) {
		sort($GLOBALS['efb_ev']);
		if ($GLOBALS['efb_ev'][0] > $T0 + $until) break;
		$at = array_shift($GLOBALS['efb_ev']);
		$clock($at - $T0);
		Service::reconcile();
		$ran[] = (int) round(($at - $T0) / 60);
	}
	$clock($until);
	return $ran;
};
$down = function ($on) { if ($on) $GLOBALS['opts']['efb_mock_provider_down'] = 1; else unset($GLOBALS['opts']['efb_mock_provider_down']); };
$paid = array();
add_action('efb_payment_run_actions', function ($p) use (&$paid) { $paid[] = $p['uid']; });

// 1. the report's case: three checks fail while the page is open, the visitor leaves, the provider is back
$clock(0);
$a = $mk();
$t('a new payment plans the job in 10 minutes', $GLOBALS['efb_ev'], array($T0 + 600));
$down(true);
foreach (array(5, 15, 25) as $s) { $clock($s); Service::status_answer(Store::get($a['id']), 'poll'); }
$down(false);
Mock_Provider::set_status($a['gateway_ref'], 'paid');
$ran = $cron(3600);
$t('paid, its checks failed while the page was open, the visitor left: the job completes it within the hour', array(Store::get($a['id'])['status'], $paid), array('paid', array($a['uid'])));
$t('... at its first run', $ran[0] ?? null, 10);
$t('nothing open any more: no further run is planned', $GLOBALS['efb_ev'], array());

// 2. the provider stays down for two hours: the job goes on with its back-off and completes the payment
$clock(0); $paid = array();
$b = $mk();
$down(true);
$ran = $cron(7200);
$t('provider down for 2 hours: the job keeps running with its back-off', count($ran) >= 4 && count($ran) <= 6, true);
$t('... and a next run is planned', count($GLOBALS['efb_ev']) > 0, true);
$down(false);
Mock_Provider::set_status($b['gateway_ref'], 'paid');
$cron(7200 + 6 * 3600 + 900);
$t('... it is completed after the provider is back, once', array(Store::get($b['id'])['status'], $paid), array('paid', array($b['uid'])));

// 3. an open payment that nobody pays: runs stay few, and end when it expires
$clock(0); $GLOBALS['efb_ev'] = array();
$c = $mk();
$ran = $cron(3 * 86400);
$t('never paid: expired by the job itself', Store::get($c['id'])['status'], 'expired');
$t('... with a handful of runs, none after it', array(count($ran) <= 10, $GLOBALS['efb_ev']), array(true, array()));

// 4. a payment due soon is not kept waiting for a run that is planned much later
$clock(0); $GLOBALS['efb_ev'] = array($T0 + 5 * 3600);
$d = $mk(); $GLOBALS['efb_ev'] = array($T0 + 5 * 3600);
$age($d['id'], 3600);
Service::reconcile();
$t('a later run is planned already: an earlier one is added', min($GLOBALS['efb_ev']) <= $T0 + 900, true);

// 5. a run while another one holds the lock still leaves a next run behind
$GLOBALS['efb_ev'] = array();
set_transient('emsfb_pmt_reconcile_lock', 1);
$t('locked: nothing checked, a next run planned', array(Service::reconcile()['checked'], count($GLOBALS['efb_ev'])), array(0, 1));
delete_transient('emsfb_pmt_reconcile_lock');

// 6. many open payments that wait for their back-off do not hide one that is due
Mock_Provider::set_status($d['gateway_ref'], 'canceled');
$clock(7200); Service::reconcile();
$many = array();
for ($i = 0; $i < 12; $i++) { $x = $mk(); $age($x['id'], 7200); $many[] = (int) $x['id']; }
$db->query("UPDATE wp_emsfb_pmt_ SET check_count = 5, last_checked_at = '" . gmdate('Y-m-d H:i:s', Store::time() - 7200) . "' WHERE id IN (" . implode(',', $many) . ")");
$e = $mk(); $age($e['id'], 3600);
$db->query("UPDATE wp_emsfb_pmt_ SET check_count = 1, last_checked_at = '" . gmdate('Y-m-d H:i:s', Store::time() - 1200) . "' WHERE id = " . (int) $e['id']);
$t('12 payments checked 2 hours ago (next look after 6) and one that is due: the due one is found', array_column(Store::due_for_reconcile(2), 'id'), array($e['id']));

// 7. payments of an add-on that is off: they are not checked, and do not stand before the others
$db->query("UPDATE wp_emsfb_pmt_ SET gateway = 'goneaway', check_count = 0, last_checked_at = NULL WHERE id IN (" . implode(',', $many) . ")");
Mock_Provider::set_status($e['gateway_ref'], 'paid');
$paid = array();
Service::reconcile(5); $clock(7200 + 900); Service::reconcile(5); $clock(7200 + 1800); Service::reconcile(5);
$t('12 payments of an add-on that is off: the other one is completed', array(Store::get($e['id'])['status'], $paid), array('paid', array($e['uid'])));
$t('... theirs stay as they are, open', array_values(array_unique(array_map(function ($id) { return Store::get($id)['status']; }, $many))), array('pending'));
Store::$now = null;

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
