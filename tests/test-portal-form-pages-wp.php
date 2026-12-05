<?php
/**
 * P2 close-ux (critic, portal links): Portal_Core::form_pages() (efb_portal_forms()' "pages", and the page a draft
 * without a saved page opens on, efb_portal_draft_link(…, '')) listed a form's pages oldest first (by post ID). A page
 * left from a deleted form whose id was used again (SQLite always can; MySQL before InnoDB 8.0 after a restart) came
 * first, so the portal's draft link opened the stale page. Now the most recently modified published page comes first
 * (then the newer ID), for shortcodes, blocks, WPBakery and Elementor alike; the list's shape is unchanged.
 *
 * Run (the e2e site): php tests/test-portal-form-pages-wp.php
 */
require __DIR__ . '/f12b-http-lib.php';
$H = new EfbF12bHttp();
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\n"; echo "\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
$c20 = function (...$a) use ($H) {
	$parts = array_merge(preg_split('/\s+/', trim($H->wpcli)), array('eval-file', $H->root . '/tests/e2e-wp/ctl-f20.php'), array_map('strval', $a), array('--path=' . $H->site, '--allow-root'));
	$lines = array_values(array_filter(explode("\n", (string) shell_exec(implode(' ', array_map('escapeshellarg', $parts)) . ' 2>/dev/null')), 'strlen'));
	return json_decode($lines ? end($lines) : '', true);
};
$eval = function ($php) use ($H) {
	$parts = array_merge(preg_split('/\s+/', trim($H->wpcli)), array('eval', $php), array('--path=' . $H->site, '--allow-root'));
	$lines = array_values(array_filter(explode("\n", (string) shell_exec(implode(' ', array_map('escapeshellarg', $parts)) . ' 2>/dev/null')), 'strlen'));
	return json_decode($lines ? end($lines) : '', true);
};
$pages = function ($fid) use ($eval) {
	return $eval('\Emsfb\Portal_Core::forget_pages(); $m = \Emsfb\Portal_Core::form_pages(); echo wp_json_encode(isset($m[' . (int) $fid . ']) ? $m[' . (int) $fid . '] : array());');
};
$age = function ($pid, $when) use ($eval) {
	$eval('global $wpdb; $wpdb->update($wpdb->posts, array("post_modified" => ' . var_export($when, true) . ', "post_modified_gmt" => ' . var_export($when, true) . ', "post_date" => ' . var_export($when, true) . ', "post_date_gmt" => ' . var_export($when, true) . '), array("ID" => ' . (int) $pid . ')); clean_post_cache(' . (int) $pid . '); echo "{}";');
};
$F = $H->ctl('f03-form', 'Portal pages order ' . substr(md5((string) microtime(true)), 0, 6), json_encode(array(array('key' => 'em', 'type' => 'email', 'name' => 'Email'))), '', '1');
$fid = (int) $F['form_id'];
$made = array();
try {
	// The stale page: the lower ID (made first), last changed long ago (the deleted form it was made for).
	$stale = $c20('place', $fid, 'shortcode'); $made[] = $stale['id'];
	$age($stale['id'], '2025-11-19 10:00:00');
	$fresh = $c20('place', $fid, 'block'); $made[] = $fresh['id'];
	$age($fresh['id'], '2026-12-01 10:00:00');
	$p = $pages($fid);
	t('two pages: the most recently modified first (not the lower ID), the stale page still listed after it', array(count($p), $p[0]['id'] ?? 0, $p[1]['id'] ?? 0), array(2, $fresh['id'], $stale['id']));
	t('… the shape is unchanged (id, url, title)', array_keys($p[0] ?? array()), array('id', 'url', 'title'));
	$el = $c20('place', $fid, 'elementor'); $made[] = $el['id'];
	$age($el['id'], '2026-12-03 10:00:00');
	$p = $pages($fid);
	t('an Elementor page changed later still comes first (the order covers every kind)', array_column($p, 'id'), array($el['id'], $fresh['id'], $stale['id']));
	$age($stale['id'], '2026-12-04 10:00:00'); // the owner edits the old page: now it is the newest
	$p = $pages($fid);
	t('the owner edits the old page: it becomes the first', $p[0]['id'] ?? 0, $stale['id']);
} finally {
	foreach ($made as $pid) $c20('unplace', $pid);
	try { $H->ctl('f12-delete-form', (string) $fid); } catch (Exception $e) { /* gone */ }
	$eval('\Emsfb\Portal_Core::forget_pages(); echo "{}";');
}
efb_done();
