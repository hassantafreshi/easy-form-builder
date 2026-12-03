<?php
/**
 * F05 phase 2: the results of a ranking question on the test site (tests/f11-http-lib.php; the arithmetic is in
 * tests/test-choice-ranking-stats.php): three entries sent over HTTP, Choices::ranking_results reads them back (a
 * trashed entry left out); the entries-screen AJAX refuses a visitor; a survey with results shown publicly returns
 * the ranking stats in its answer (category ranking).
 *
 * Run: php tests/test-choice-ranking-results-http.php  (under the e2e lock: source the e2e env first)
 */
$passed = 0; $failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
	$failed++;
}
require __DIR__ . '/f11-http-lib.php';
$H = new EfbF11Http();
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
{
	$H->ctl('plan', '3');
	$H->ctl('f11-mu');
	$H->ctl('f05-mu');
	$H->ctl('set-option', 'efb_e2e_f05_plan', 'open');
	$wp = function (...$a) { $parts = array_merge(preg_split('/\s+/', trim(getenv('EFB_E2E_WPCLI') ?: 'wp')), $a, array('--path=' . getenv('EFB_E2E_SITE_DIR'), '--allow-root')); return trim((string) shell_exec(implode(' ', array_map('escapeshellarg', $parts)) . ' 2>/dev/null')); };
	$F = $H->ctl('f03-form', 'F05 ranking results', json_encode(array(
		array('key' => 'rk', 'type' => 'ranking', 'name' => 'Best fruit'),
		array('key' => 'a', 'type' => 'option', 'parent_key' => 'rk', 'value' => 'Apple'),
		array('key' => 'b', 'type' => 'option', 'parent_key' => 'rk', 'value' => 'Banana'),
		array('key' => 'c', 'type' => 'option', 'parent_key' => 'rk', 'value' => 'Cherry'),
	)), 'type=survey&survey_chart_type=bar', '1');
	$fid = $F['form_id']; $ids = $F['ids'];
	$wp('eval', 'global $wpdb; $wpdb->update($wpdb->prefix . "emsfb_form", array("form_type" => "survey"), array("form_id" => ' . (int) $fid . '));');
	$rk = function ($order) use ($ids) { return array('id_' => $ids['rk'], 'name' => 'Best fruit', 'id_ob' => $ids['rk'] . '_', 'type' => 'ranking', 'value' => 'x', 'ids' => implode(',', array_map(function ($k) use ($ids) { return $ids[$k]; }, $order))); };
	foreach (array(array('b', 'a', 'c'), array('b', 'c', 'a'), array('c', 'a', 'b')) as $o) { $H->fresh_jar(); $a = EfbF11Http::answer($H->submit($fid, array($rk($o)), array('type' => 'survey'))); }
	t('three entries sent', !empty($a['success']), true);
	$res = json_decode($wp('eval', 'echo wp_json_encode(\\Emsfb\\Choices::ranking_results(' . (int) $fid . '));'), true);
	$r = is_array($res) ? ($res[$ids['rk']] ?? array()) : array();
	t('ranking_results: name, total, order, points', array($r['field_name'] ?? null, $r['total'] ?? null, $r['labels'] ?? null, $r['borda'] ?? null), array('Best fruit', 3, array('Banana', 'Cherry', 'Apple'), array(4, 3, 2)));
	$e = (array) $H->ctl('entries', (string) $fid);
	usort($e, function ($x, $y) { return (int) $y['msg_id'] - (int) $x['msg_id']; });
	$wp('eval', 'global $wpdb; $wpdb->update($wpdb->prefix . "emsfb_msg_", array("entry_status" => 2), array("msg_id" => ' . (int) $e[0]['msg_id'] . '));');
	$res = json_decode($wp('eval', 'echo wp_json_encode(\\Emsfb\\Choices::ranking_results(' . (int) $fid . '));'), true);
	t('a trashed entry is left out', $res[$ids['rk']]['total'] ?? null, 2);
	$H->fresh_jar();
	$x = $H->http('POST', '/wp-admin/admin-ajax.php', http_build_query(array('action' => 'efb_ranking_results_Emsfb', 'form_id' => $fid)), array('Content-Type' => 'application/x-www-form-urlencoded'), false);
	t('the entries-screen AJAX refuses a visitor', array(strpos($x['body'], 'Banana'), strpos($x['body'], '"success":true')), array(false, false));
	$H->fresh_jar();
	$a = EfbF11Http::answer($H->submit($fid, array($rk(array('a', 'b', 'c'))), array('type' => 'survey')));
	$sr = null;
	foreach ((array) ($a['survey_results'] ?? array()) as $x) if (is_array($x) && ($x['category'] ?? '') === 'ranking') $sr = $x;
	t('public survey results: the ranking stats (the trashed entry left out)', array($sr['chart_type'] ?? null, $sr['total'] ?? null, $sr['labels'][0] ?? null), array('ranking', 3, 'Banana'));
}
echo "RESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
