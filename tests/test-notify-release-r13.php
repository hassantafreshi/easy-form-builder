<?php
/**
 * QA r13 N3: "Not spam" on an answer held for being sent too fast sends what its held send skipped (QA r12 S2: the
 * same people a submit notifies). With a slow or hung mail server the owner's request waited on every e-mail (31-41 s
 * in the r12 critic's run; with PHPMailer's 300 s it could time out). Now the owner is answered first and the
 * notifications go out right after the answer (from the queue, QA r13 N1), still once, to the same recipients.
 *
 * On the e2e site, as the Entries list calls it (efb_entries_bulk_Emsfb, op unspam, logged in as the administrator),
 * with the test's mail server (mu-plugin efb-e2e-r13n.php) taking 3 s per e-mail and per webhook:
 *  - the answer comes within 2 s (4 sends would take 12 s) and says the entry is active;
 *  - then the form's address, the support address and the visitor each get one e-mail, the webhook one request;
 *  - the entry's history says "held:3" (the 3 addresses);
 *  - Spam, then Not spam again: nothing more is sent.
 * The other entries' jobs of a used site are set aside meanwhile (tests/e2e-wp/nq-park.php).
 *
 * Run (under the e2e lock): source the e2e env; php tests/test-notify-release-r13.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$passed = 0;
$failed = 0;
function t($name, $ok, $info = null) {
	global $passed, $failed;
	if ($ok) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}" . ($info !== null ? ': ' . json_encode($info, JSON_UNESCAPED_SLASHES) : '') . "\n";
	$failed++;
}
require __DIR__ . '/f11-http-lib.php';
$H = new EfbF11Http();
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
$H->ctl('nq-park');
$fid = 0;
register_shutdown_function(function () use ($H, &$fid) {
	$H->ctl('r13n-mu', 'off');
	if ($fid) $H->ctl('f14-clear', $fid);
	$H->ctl('nq-unpark');
});
$H->ctl('plan', '3');

$OWNER = 'owner-r13r@example.test';
$VISITOR = 'visitor-r13r@example.test';
$support = strtolower((string) $H->ctl('setting', 'emailSupporter'));
$H->ctl('r13n-mu');
$F = $H->ctl('f03-form', 'R13 N3 release', json_encode(array(array('key' => 'nm', 'type' => 'text', 'name' => 'Name'), array('key' => 'em', 'type' => 'email', 'name' => 'E-mail'))), 'sendEmail=1&email=' . rawurlencode($OWNER));
$fid = (int) $F['form_id'];
$H->ctl('f14-form-key', $fid, 'webhook_rules', json_encode(array(array('id' => 'wr1', 'name' => 'Hook', 'enabled' => true, 'priority' => 1, 'action' => 'trigger', 'webhook_id' => 'wh1', 'url' => 'http://127.0.0.1:9/r13n-hook', 'method' => 'POST', 'conditions' => array('type' => 'group', 'operator' => 'AND', 'items' => array(array('type' => 'condition', 'source' => 'field', 'field_id' => $F['ids']['nm'], 'compare' => 'is', 'value' => 'Held Visitor')))))));
$seed = $H->ctl('f14-seed', $fid, json_encode(array(
	array('id_' => $F['ids']['nm'], 'name' => 'Name', 'type' => 'text', 'value' => 'Held Visitor', 'amount' => 2),
	array('id_' => $F['ids']['em'], 'name' => 'E-mail', 'type' => 'email', 'value' => $VISITOR, 'amount' => 3),
)), 'entry_status=1');
$held = (int) $seed['msg_id'];
$H->ctl('spam-hold', $held);
$H->ctl('set-option', 'efb_r13n_log', 'del');
$H->ctl('set-option', 'efb_r13n', json_encode(array('slow' => 3)));

t('the administrator logs in', $H->login(getenv('EFB_E2E_USER') ?: 'admin', getenv('EFB_E2E_PASS') ?: 'admin-pass-123'), true);
$p = $H->http('GET', '/wp-admin/admin.php?page=Emsfb', null, array(), false);
$nonce = preg_match('/efb_var\s*=\s*\{[^;]*?"nonce":"([a-f0-9]+)"/', $p['body'], $m) ? $m[1] : '';
$bulk = function ($op) use ($H, $nonce, $fid, $held) {
	$t0 = microtime(true);
	$r = $H->http('POST', '/wp-admin/admin-ajax.php', http_build_query(array('action' => 'efb_entries_bulk_Emsfb', 'nonce' => $nonce, 'op' => $op, 'form_id' => $fid, 'ids' => json_encode(array($held)))), array('Content-Type' => 'application/x-www-form-urlencoded'), false);
	$j = json_decode($r['body'], true);
	return array((int) round((microtime(true) - $t0) * 1000), is_array($j) && isset($j['data']) ? $j['data'] : array('raw' => substr((string) $r['body'], 0, 300)));
};
$sends = function () use ($H) {
	$out = array();
	foreach ((array) $H->ctl('option', 'efb_r13n_log') as $l) $out[] = $l['ch'] . ':' . ($l['ch'] === 'webhook' ? 'hook' : $l['to']);
	sort($out);
	return $out;
};

list($ms, $d) = $bulk('unspam');
t('"Not spam" answers the owner at once (' . $ms . ' ms; 4 slow sends would take 12 s)', $ms < 2000 && !empty($d['success']) && (int) ($d['done'] ?? 0) === 1, array($ms, $d));
$want = array('email:' . $OWNER, 'email:' . $VISITOR, 'webhook:hook');
if ($support !== '' && strpos($support, '@') !== false) $want[] = 'email:' . $support;
sort($want);
$got = array();
for ($i = 0; $i < 120 && count($got) < count($want); $i++) { usleep(250000); $got = $sends(); }
t('then the same people as a submit are notified, each once (the webhook too)', $got === $want, array('got' => $got, 'want' => $want));
$log = array_values(array_filter((array) $H->ctl('f14-log', $held), function ($l) { return ($l['action'] ?? '') === 'resend'; }));
t('the history says held:' . (count($want) - 1) . ' (the addresses)', count($log) === 1 && $log[0]['meta'] === 'held:' . (count($want) - 1), $log);
$left = array_filter((array) $H->ctl('nq-jobs', (string) $seed['track']), function ($j) { return in_array($j['state'], array('queued', 'sending', 'failed'), true); });
t('nothing is left in the queue', !$left, array_values($left));
$bulk('spam');
list($ms2, $d2) = $bulk('unspam');
sleep(4);
t('Spam, then Not spam again: nothing more is sent', $sends() === $want && !empty($d2['success']), $sends());

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
