<?php
/**
 * F05 phase 2: shared stock pools on a real WordPress (the e2e site; tests/f11-http-lib.php), over HTTP.
 *
 *  1. The pools AJAX (efb_stock_pools_Emsfb): a visitor is refused; the admin adds a pool, a name and a number
 *     of places are required; the list answers used / left.
 *  2. Two forms with a choice linked to one pool of 1 place: 20 submissions of both forms at the same moment
 *     (20 sessions, curl_multi): exactly 1 entry, 19 answers efb_choice_full naming the field and the choice;
 *     the pool row says 1; both forms show 0 left.
 *  3. Moving the entry to the trash keeps the place; deleting it for good gives it back (inv_release), as the
 *     choice's own places do (F05, the F11 claims).
 *  3b. Review 2 S17: a new entry of form B takes the place again; the admin deletes form B (admin-ajax
 *     remove_id_Emsfb: the form row goes before its entries): the place goes back to the pool, and the pool
 *     ledger keeps no row of the deleted entry.
 *  3c. An answer sent faster than a person can (the site's minimum time, 3 s by default) waits in the spam box and holds
 *     no place: a real visitor still gets the last one. "Not spam" then takes a place only when one is free, so
 *     nothing is sold twice; once it holds one, deleting it gives it back.
 *  4. Deleting the pool removes its count; the choices stop counting against it.
 *
 * Run (under the e2e lock): source the e2e env; php tests/test-stock-pools-http.php
 */
$passed = 0;
$failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
	$failed++;
}
require __DIR__ . '/f11-http-lib.php';
$H = new EfbF11Http();
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
$H->fill = 4; // a person's time: a faster answer goes to the spam box, which holds no place (3c)
$H->ctl('plan', '3');
$H->ctl('f11-mu');
$H->ctl('f05-mu');
$H->ctl('f12-setting', 'spam_min_time=3'); // 3c counts on the minimum time; a site the e2e suite prepared has 0
$H->ctl('set-option', 'efb_e2e_f05_plan', 'open');
$wp = function (...$a) { $parts = array_merge(preg_split('/\s+/', trim(getenv('EFB_E2E_WPCLI') ?: 'wp')), $a, array('--path=' . getenv('EFB_E2E_SITE_DIR'), '--allow-root')); return trim((string) shell_exec(implode(' ', array_map('escapeshellarg', $parts)) . ' 2>/dev/null')); };
$pool_used = function ($id) use ($wp) { return $wp('eval', 'global $wpdb; echo (int) $wpdb->get_var($wpdb->prepare("SELECT used FROM {$wpdb->prefix}emsfb_stock_ WHERE form_id = 0 AND field_id = %s AND option_id = %s", "@pool", "' . $id . '"));'); };
$form_body = function ($pp) { return http_build_query($pp); };

/* 1 */
$H->fresh_jar();
$x = $H->http('POST', '/wp-admin/admin-ajax.php', $form_body(array('action' => 'efb_stock_pools_Emsfb', 'op' => 'save', 'name' => 'Visitor', 'cap' => '9')), array('Content-Type' => 'application/x-www-form-urlencoded'), false);
t('a visitor cannot add a pool', array(strpos($x['body'], '"success":true'), strpos($wp('option', 'get', 'emsfb_stock_pools', '--format=json'), 'Visitor')), array(false, false));
$admin = new EfbF11Http();
t('the admin logs in', $admin->login(getenv('EFB_E2E_USER') ?: 'admin', getenv('EFB_E2E_PASS') ?: 'admin-pass-123'), true);
$nonce = trim($admin->http('GET', '/wp-admin/admin-ajax.php?action=rest-nonce', null, array(), false)['body']);
$pools = function ($data) use ($admin, $nonce, $form_body) { $r = $admin->http('POST', '/wp-admin/admin-ajax.php', $form_body(array_merge(array('action' => 'efb_stock_pools_Emsfb', 'nonce' => $nonce), $data)), array('Content-Type' => 'application/x-www-form-urlencoded'), false); return json_decode($r['body'], true); };
$r = $pools(array('op' => 'save', 'name' => '', 'cap' => '1'));
t('a name is required (code name)', array($r['success'] ?? null, $r['data']['code'] ?? null), array(false, 'name'));
$r = $pools(array('op' => 'save', 'name' => 'Hall', 'cap' => 'many'));
t('the places must be a whole number (code cap)', array($r['success'] ?? null, $r['data']['code'] ?? null), array(false, 'cap'));
$r = $pools(array('op' => 'save', 'name' => 'Concert hall <b>', 'cap' => '۱'));
$pid = $r['data']['id'] ?? '';
$mine = array_values(array_filter((array) ($r['data']['pools'] ?? array()), function ($q) use ($pid) { return $q['id'] === $pid; }));
t('the admin adds a pool (Persian digits read); the list answers used and left', array($r['success'] ?? null, $mine[0] ?? null), array(true, array('id' => $pid, 'name' => 'Concert hall', 'cap' => 1, 'used' => 0, 'left' => 1)));

/* 2 */
$mk = function ($name) use ($H, $pid) {
	return $H->ctl('f03-form', $name, json_encode(array(
		array('key' => 'seat', 'type' => 'radio', 'name' => 'Seat', 'required' => 1, 'inv_on' => '1', 'inv_release' => '1'),
		array('key' => 'a', 'type' => 'option', 'parent_key' => 'seat', 'value' => 'Concert hall', 'inv_pool' => $pid),
		array('key' => 'b', 'type' => 'option', 'parent_key' => 'seat', 'value' => 'Lobby'),
	)), '', '1');
};
$A = $mk('F05 pool form A'); $B = $mk('F05 pool form B');
$stored = null;
foreach ($A['rows'] as $row) if (($row['id_'] ?? '') === $A['ids']['a']) $stored = $row['inv_pool'] ?? null;
t('inv_pool kept by the builder\'s save rules', $stored, $pid);
$preps = array();
for ($i = 0; $i < 20; $i++) { $F = $i % 2 ? $A : $B; $H->fresh_jar(); $preps[] = array($F, $H->prepare($F['form_id']), $H->jar); }
usleep((int) ($H->fill * 1000000));
$mh = curl_multi_init();
$hs = array();
foreach ($preps as $pp) {
	list($F, $prep, $jar) = $pp;
	$pj = $prep['json'];
	$fid = $F['form_id'];
	$rows = array(array('form_id' => $fid, 'amount' => 2, 'session' => 'reciveFromClient', 'id_' => $F['ids']['seat'], 'name' => 'Seat', 'id_ob' => $F['ids']['a'], 'type' => 'radio', 'value' => 'Concert hall'));
	$body = json_encode(array('id' => $fid, 'type' => 'form', 'sid' => $pj['sid'], 'runtime_token' => $pj['runtime_token'], 'request_id' => EfbF11Http::uuid(), 'name' => 'F05', 'url' => $H->base . '/', 'page_id' => 0, 'value' => json_encode($rows)));
	$ch = curl_init($H->base . '/wp-json/Emsfb/v1/forms/message/add');
	curl_setopt_array($ch, array(CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar, CURLOPT_TIMEOUT => 120,
		CURLOPT_HTTPHEADER => array(EfbF11Http::mark(), 'Content-Type: application/json', 'X-WP-Nonce: ' . $pj['nonce'], 'sid: ' . $pj['sid'], 'form-id: ' . $fid, 'Origin: ' . $H->base, 'Referer: ' . $H->base . '/')));
	curl_multi_add_handle($mh, $ch);
	$hs[] = array($ch, $F);
}
do { curl_multi_exec($mh, $run); curl_multi_select($mh, 1.0); } while ($run > 0);
$ok = 0; $full = 0; $odd = array();
foreach ($hs as $h) {
	$raw_body = (string) curl_multi_getcontent($h[0]);
	$j = json_decode($raw_body, true);
	$a = is_array($j) && isset($j['data']) ? $j['data'] : $j;
	if (!empty($a['success'])) $ok++;
	elseif (($a['code'] ?? '') === 'efb_choice_full' && ($a['field_id'] ?? '') === $h[1]['ids']['seat'] && ($a['option_id'] ?? '') === $h[1]['ids']['a'] && strpos((string) $a['m'], 'Concert hall') !== false) $full++;
	else $odd[] = curl_getinfo($h[0], CURLINFO_HTTP_CODE) . ' ' . substr($raw_body, 0, 300);
	curl_multi_remove_handle($mh, $h[0]);
}
curl_multi_close($mh);
$entries = count((array) $H->ctl('entries', (string) $A['form_id'])) + count((array) $H->ctl('entries', (string) $B['form_id']));
t('20 at once from two forms on the last place of the pool: exactly 1 entry', array($ok, $entries), array(1, 1));
t('the other 19 are told the choice is full (field and choice of their own form named)', $full, 19);
if ($odd && $ok + $full < 20) echo '       other answers: ' . implode(' | ', $odd) . "\n"; // diagnostics only
t('the pool row says 1', $pool_used($pid), '1');
$la = $H->ctl('f05-stock', (string) $A['form_id'])['left']; $lb = $H->ctl('f05-stock', (string) $B['form_id'])['left'];
t('both forms show 0 left for the linked choice; the other choice has no limit', array($la, $lb), array(array($A['ids']['a'] => 0), array($B['ids']['a'] => 0)));

/* 3 */
$e = array_merge((array) $H->ctl('entries', (string) $A['form_id']), (array) $H->ctl('entries', (string) $B['form_id']));
$mid = (int) $e[0]['msg_id'];
$wp('eval', 'global $wpdb; $wpdb->update($wpdb->prefix . "emsfb_msg_", array("entry_status" => 2), array("msg_id" => ' . $mid . '));');
t('the entry in the trash: the pool keeps its place', $pool_used($pid), '1');
$H->ctl('f11-delete-entry', (string) $mid);
t('deleted for good (inv_release): the place goes back to the pool', $pool_used($pid), '0');

/* 3b S17 */
$H->fresh_jar();
$rows = array(array('form_id' => $B['form_id'], 'amount' => 2, 'id_' => $B['ids']['seat'], 'name' => 'Seat', 'id_ob' => $B['ids']['a'], 'type' => 'radio', 'value' => 'Concert hall'));
$sub = $H->submit($B['form_id'], $rows);
$bm = (array) $H->ctl('entries', (string) $B['form_id']);
t('3b a new entry of form B takes the pool place again', array(count($bm), $pool_used($pid)), array(1, '1'));
$ledger = function ($mid) use ($wp) { return $wp('eval', 'global $wpdb; $t = $wpdb->prefix . "emsfb_stkpl_"; echo $wpdb->get_var("SHOW TABLES LIKE \'$t\'") === $t ? (int) $wpdb->get_var("SELECT COUNT(*) FROM $t WHERE msg_id = ' . (int) $mid . '") : -1;'); };
$bmid = isset($bm[0]['msg_id']) ? (int) $bm[0]['msg_id'] : 0;
t('3b the pool ledger names the place the entry took', $ledger($bmid), '1');
$x = $admin->http('POST', '/wp-admin/admin-ajax.php', $form_body(array('action' => 'remove_id_Emsfb', 'nonce' => $nonce, 'id' => $B['form_id'])), array('Content-Type' => 'application/x-www-form-urlencoded'), false);
if (strpos($x['body'], '"success":true') === false) echo '       remove_id_Emsfb answered ' . ($x['status'] ?? '?') . ': ' . substr((string) $x['body'], 0, 300) . "\n"; // diagnostics only
t('3b S17: the admin deletes form B; its entry\'s pool place goes back', array(strpos($x['body'], '"success":true') !== false, count((array) $H->ctl('entries', (string) $B['form_id'])), $pool_used($pid)), array(true, 0, '0'));
t('3b the ledger row of the deleted entry is gone', $ledger($bmid), '0');

/* 3c */
$C = $mk('F05 pool form C');
$status = function ($mid) use ($wp) { return $wp('eval', 'global $wpdb; echo (int) $wpdb->get_var("SELECT entry_status FROM {$wpdb->prefix}emsfb_msg_ WHERE msg_id = ' . (int) $mid . '");'); };
$send = function ($fill) use ($H, $C) {
	$H->fill = $fill; $H->fresh_jar(); $old = array_column((array) $H->ctl('entries', (string) $C['form_id']), 'msg_id');
	$a = EfbF11Http::answer($H->submit($C['form_id'], array(array('id_' => $C['ids']['seat'], 'name' => 'Seat', 'id_ob' => $C['ids']['a'], 'type' => 'radio', 'value' => 'Concert hall'))));
	$new = array_values(array_diff(array_column((array) $H->ctl('entries', (string) $C['form_id']), 'msg_id'), $old));
	return array((int) ($new[0] ?? 0), $a['code'] ?? '');
};
$release = function ($mid) use ($wp) { return $wp('eval', 'echo count(\\Emsfb\\Spam::take_places(' . (int) $mid . '));'); };
list($fast) = $send(0); list($fast2) = $send(0);
t('3c two answers sent at once are kept in the spam box and hold no place', array($fast > 0 && $fast2 > 0, $status($fast) !== '0', $status($fast2) !== '0', $pool_used($pid)), array(true, true, true, '0'));
list($real) = $send(4);
t('3c a real visitor gets the last place', array($status($real), $pool_used($pid), $ledger($real)), array('0', '1', '1'));
t('3c "Not spam" while the pool is full: said to be full, nothing taken', array($release($fast), $pool_used($pid), $ledger($fast)), array('1', '1', '0'));
$H->ctl('f11-delete-entry', (string) $real);
t('3c the visitor\'s entry is deleted: the place is free', $pool_used($pid), '0');
t('3c "Not spam" takes the free place, and only once', array($release($fast), $release($fast), $pool_used($pid), $ledger($fast)), array('0', '0', '1', '1'));
t('3c the other one finds it full', array($release($fast2), $pool_used($pid)), array('1', '1'));
$H->ctl('f11-delete-entry', (string) $fast2);
t('3c deleting one that holds no place gives none back', $pool_used($pid), '1');
$H->ctl('f11-delete-entry', (string) $fast);
t('3c deleting the one that holds it gives it back', $pool_used($pid), '0');

/* 4 */
$r = $pools(array('op' => 'delete', 'id' => $pid));
t('deleting the pool: gone from the list', in_array($pid, array_column((array) ($r['data']['pools'] ?? array()), 'id'), true), false);
t('the linked choice stops counting', $H->ctl('f05-stock', (string) $A['form_id'])['left'], array());

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
