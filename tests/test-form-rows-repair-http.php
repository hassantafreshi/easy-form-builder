<?php
/**
 * QA round 3 (C-1) on the real WordPress of tests/e2e-wp (skips without it): an older stored form that has a row
 * without a "type" (an empty row [], or {"name":…} with no type) is still drawn, but every builder Save was refused
 * with "Refresh the page and try again", which never helps, so the owner could not edit that form any more.
 *  - the Save (admin AJAX update_form_Emsfb, the builder's own request) drops the rows that have no usable "type"
 *    (they can never be drawn), saves the rest and says so in its answer (warning form_rows_removed, with the number);
 *  - the structure as it was before that Save is kept in the form's Versions (decision 23);
 *  - a structure with no usable row at all (row 0, the form's settings, unreadable) is still refused, and no refusal
 *    asks for a refresh.
 *
 * Run (under your site's e2e lock): source the e2e env; php tests/test-form-rows-repair-http.php
 */
$passed = 0; $failed = 0;
function t($name, $ok, $detail = null) { global $passed, $failed; if ($ok) { echo "[PASS] {$name}\n"; $passed++; } else { echo "[FAIL] {$name}" . ($detail !== null ? '  ' . substr(json_encode($detail, JSON_UNESCAPED_UNICODE), 0, 600) : '') . "\n"; $failed++; } }
require __DIR__ . '/f11-http-lib.php';
$H = new EfbF11Http();
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\nRESULTS: 0 passed, 0 failed\n"; exit(0); }

$H->login(getenv('EFB_E2E_USER') ?: 'admin', getenv('EFB_E2E_PASS') ?: 'admin-pass-123');
$nonce = $H->prepare(0)['json']['nonce'] ?? '';
$ajax = function ($data) use ($H, &$nonce) {
	$r = $H->http('POST', '/wp-admin/admin-ajax.php', http_build_query(array_merge(array('nonce' => $nonce), $data)), array('Content-Type' => 'application/x-www-form-urlencoded'), false);
	return is_array($r['json']) && isset($r['json']['data']) ? $r['json']['data'] : array('raw' => $r['body'], 'status' => $r['status']);
};
$F = $H->ctl('f03-form', 'C1 rows without a type', json_encode(array(
	array('key' => 'nm', 'type' => 'text', 'name' => 'Name'),
	array('key' => 'ml', 'type' => 'email', 'name' => 'Mail'),
)), '');
$fid = (int) $F['form_id'];
$good = $H->ctl('form', (string) $fid)['form_structer'];
// As an older version stored it: an empty row and a row that lost its type, between the real fields.
$old = $good;
array_splice($old, 3, 0, array(array(), array('id_' => 'lost1', 'name' => 'Lost row', 'amount' => 9)));
$H->ctl('f05-raw-form', (string) $fid, json_encode($old, JSON_UNESCAPED_UNICODE));
$stored = $H->ctl('form', (string) $fid)['form_structer'];
t('set-up: the stored form holds the 2 rows without a type', is_array($stored) && count($stored) === count($good) + 2, count((array) $stored));
$g = $H->http('GET', $H->page($fid), null, array(), false);
t('set-up: the form is still drawn on its page', $g['status'] === 200 && strpos($g['body'], $F['ids']['nm']) !== false, $g['status']);

// The builder sends back what it opened, with the owner's edit (a new label).
$edit = $old;
foreach ($edit as $i => $r) if (($r['id_'] ?? '') === $F['ids']['nm']) $edit[$i]['name'] = 'Full name';
$s = $ajax(array('action' => 'update_form_Emsfb', 'id' => $fid, 'name' => 'C1 rows without a type', 'value' => json_encode($edit, JSON_UNESCAPED_UNICODE)));
t('the Save of the edited form is accepted', ($s['success'] ?? false) === true, $s);
$w = array_values(array_filter((array) ($s['warnings'] ?? array()), function ($x) { return is_array($x) && ($x['code'] ?? '') === 'form_rows_removed'; }));
t('the answer says rows were removed (warning form_rows_removed, count 2)', count($w) === 1 && (int) ($w[0]['count'] ?? 0) === 2, $s['warnings'] ?? null);
t('the message names the number and Versions, and asks for no refresh', $w && strpos($w[0]['m'], '2') !== false && stripos($w[0]['m'], 'Versions') !== false && stripos($w[0]['m'], 'refresh') === false, $w[0]['m'] ?? null);

$after = $H->ctl('form', (string) $fid)['form_structer'];
$types = array_map(function ($r) { return is_array($r) ? ($r['type'] ?? null) : null; }, (array) $after);
t('the stored form has no row without a type now', is_array($after) && !in_array(null, $types, true), $types);
t('every real row is kept, with the edit', count((array) $after) === count($good) && in_array('Full name', array_column((array) $after, 'name'), true), array_column((array) $after, 'name'));

$L = $ajax(array('action' => 'efb_list_revisions', 'form_id' => $fid));
$found = false;
foreach ((array) ($L['revisions'] ?? array()) as $rv) {
	$G = $ajax(array('action' => 'efb_get_revision', 'rev_id' => $rv['rev_id']));
	$rr = $G['revision']['rows'] ?? array();
	if (count($rr) === count($old) && in_array('Lost row', array_column(array_filter($rr, 'is_array'), 'name'), true)) { $found = true; break; }
}
t('the form as it was before that Save is kept in its Versions', $found, $L['revisions'] ?? $L);

$s2 = $ajax(array('action' => 'update_form_Emsfb', 'id' => $fid, 'name' => 'C1 rows without a type', 'value' => json_encode($after, JSON_UNESCAPED_UNICODE)));
t('the next Save is a plain Save (nothing more removed)', ($s2['success'] ?? false) === true && !array_filter((array) ($s2['warnings'] ?? array()), function ($x) { return is_array($x) && ($x['code'] ?? '') === 'form_rows_removed'; }), $s2);

foreach (array('[{"name":"no type"},{"type":"step"}]' => '[{"name":"no type"},{"type":"step","id_":"1"}]', '[[]]' => '[[]]', '[]' => '[]') as $label => $bad) {
	$r = $ajax(array('action' => 'update_form_Emsfb', 'id' => $fid, 'name' => 'C1', 'value' => $bad));
	t("a structure with no usable form row ({$label}) is still refused", ($r['success'] ?? null) === false, $r);
	t("… and its message asks for no refresh ({$label})", isset($r['m']) && stripos($r['m'], 'refresh') === false, $r['m'] ?? $r);
}
$still = $H->ctl('form', (string) $fid)['form_structer'];
t('the refused Saves changed nothing', $still === $after);

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
