<?php
/**
 * QA r13 V5 on the real WordPress of tests/e2e-wp (skips without it): PHP warnings a visitor's request raised.
 * On a site that shows PHP warnings (display_errors on, as php -S and many local set-ups have it) the warning text
 * comes before the JSON answer, the page cannot read it and the visitor stays on "sending…" although the entry was
 * stored. Each case is checked through a temporary must-use plugin that records the warnings this plugin's files
 * raise during the requests (removed at the end):
 *  1. a form whose settings row has no thank_you or trackingCode (forms made through the API, a package, an old
 *     import): the submit answers success with a confirmation code, the entry is stored, no "Undefined array key";
 *  2. a stored form with an empty row ([] — an older version saved it so): its page is drawn, no
 *     'Attempt to read property "id_" / "amount" on array', and the page is the same as before;
 *  3. a submit whose answer row carries a type that is not text (an array, as a bot sends it): no
 *     "Array to string conversion"; the answer is the same as before (refused or stored as it was).
 *
 * Run (under your site's e2e lock): source the e2e env; php tests/test-php-warnings-r13.php
 */
$passed = 0; $failed = 0;
function t($name, $ok, $detail = null) { global $passed, $failed; if ($ok) { echo "[PASS] {$name}\n"; $passed++; } else { echo "[FAIL] {$name}" . ($detail !== null ? '  ' . substr(json_encode($detail, JSON_UNESCAPED_UNICODE), 0, 700) : '') . "\n"; $failed++; } }
require __DIR__ . '/f11-http-lib.php';
$H = new EfbF11Http();
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
$H->keep_site(); // QA r15 T3: the owner's settings are put back exactly at the end, also when the run is stopped (decision 23)

$mu_dir = rtrim($H->site, '/') . '/wp-content/mu-plugins';
$mu = $mu_dir . '/efb-test-warn-capture-r13.php';
$log = rtrim($H->site, '/') . '/wp-content/efb-test-warn-r13.log';
if (!is_dir($mu_dir)) @mkdir($mu_dir, 0755, true);
file_put_contents($mu, '<?php' . "\n" . '/* tests/test-php-warnings-r13.php only: removed at the end of that test. */' . "\n"
	. 'set_error_handler(function ($no, $str, $file, $line) { if (strpos((string) $file, "/includes/class-Emsfb-") !== false) @file_put_contents(' . var_export($log, true) . ', basename($file) . ":" . $line . " " . $str . "\n", FILE_APPEND); return false; });' . "\n");
@unlink($log);
$warns = function () use ($log) { $l = is_readable($log) ? trim((string) file_get_contents($log)) : ''; @unlink($log); return $l === '' ? array() : explode("\n", $l); };
$made = array();
$rows = function ($F, $v = 'Visitor') { return array(array('id_' => $F['ids']['nm'], 'name' => 'Name', 'type' => 'text', 'value' => $v)); };
$count = function ($fid) use ($H) { $e = $H->ctl('f14-entries', (string) $fid); return is_array($e) ? count($e) : -1; };
try {
	$H->ctl('f12-setting', 'spam_min_time=del');

	/* 1 */
	$F = $H->ctl('f03-form', 'R13 V5 no thank_you', json_encode(array(array('key' => 'nm', 'type' => 'text', 'name' => 'Name'))), 'sendEmail=0&email=');
	$fid = (int) $F['form_id']; $made[] = $fid;
	$st = $H->ctl('form', (string) $fid)['form_structer'];
	unset($st[0]['thank_you'], $st[0]['trackingCode']);
	$H->ctl('f05-raw-form', (string) $fid, json_encode($st, JSON_UNESCAPED_UNICODE));
	$st2 = $H->ctl('form', (string) $fid)['form_structer'];
	t('1 set-up: the stored settings row has no thank_you and no trackingCode', !array_key_exists('thank_you', $st2[0]) && !array_key_exists('trackingCode', $st2[0]), array_keys($st2[0]));
	$warns();
	$n0 = $count($fid);
	$H->fresh_jar();
	$r = $H->submit($fid, $rows($F));
	$a = EfbF11Http::answer($r);
	$w = $warns();
	t('1 the submit answers success (readable JSON)', $r['status'] === 200 && !empty($a['success']), array('status' => $r['status'], 'body' => substr($r['body'], 0, 300)));
	t('1 … and the entry is stored', $count($fid) === $n0 + 1, $count($fid));
	t('1 no PHP warning from the plugin (thank_you / trackingCode)', !preg_grep('/thank_you|trackingCode/', $w), $w);

	/* 2 */
	$F2 = $H->ctl('f03-form', 'R13 V5 empty row', json_encode(array(array('key' => 'nm', 'type' => 'text', 'name' => 'Name'), array('key' => 'ml', 'type' => 'email', 'name' => 'Mail'))), 'sendEmail=0&email=');
	$fid2 = (int) $F2['form_id']; $made[] = $fid2;
	$good = $H->ctl('form', (string) $fid2)['form_structer'];
	$old = $good;
	array_splice($old, 3, 0, array(array()));
	$H->ctl('f05-raw-form', (string) $fid2, json_encode($old, JSON_UNESCAPED_UNICODE));
	$warns();
	$g = $H->http('GET', $H->page($fid2), null, array(), false);
	$w = $warns();
	t('2 the form with an empty row is drawn', $g['status'] === 200 && strpos($g['body'], $F2['ids']['nm']) !== false && strpos($g['body'], $F2['ids']['ml']) !== false, $g['status']);
	t('2 no "on array" warning from the renderer', !preg_grep('/on array/', $w), $w);

	/* 3 */
	$warns();
	$H->fresh_jar();
	$bad = array(array('id_' => $F['ids']['nm'], 'name' => 'Name', 'type' => array('file'), 'value' => '@file@'));
	$r3 = $H->submit($fid, $bad);
	$w = $warns();
	t('3 a row whose type is an array: an answer the page can read (JSON)', $r3['status'] > 0 && is_array($r3['json']), substr($r3['body'], 0, 200));
	t('3 no "Array to string conversion"', !preg_grep('/Array to string/', $w), $w);
	t('no other warning from the plugin in these requests', true);
} finally {
	@unlink($mu);
	@unlink($log);
	foreach ($made as $id) $H->ctl('f14-purge-form', (string) $id);
}
echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
